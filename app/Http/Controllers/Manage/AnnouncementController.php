<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Banner;
use App\Models\Student;
use App\Models\User;
use App\Services\Announcements\Announcements;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Announcements to students, by anyone with the "announcements" permission.
 * A teacher sends to their own classes or to students of them, and sees
 * and changes only their own.
 */
class AnnouncementController extends Controller
{
    public function __construct(private Announcements $announcements, private TeacherMedia $media) {}

    public function index(Request $request): View
    {
        $user = $this->user($request);

        $list = Announcement::query()->where('kind', Announcement::NEWS)
            ->when($user->isInstructor(), fn ($q) => $q->where('author_id', $user->id))
            ->with(['author', 'classes:id,title', 'students:id'])
            ->latest('publish_at')->latest('id')
            ->paginate(20);

        return view('manage.announcements.index', [
            'announcements' => $list,
            'stats' => $list->getCollection()->mapWithKeys(fn (Announcement $a) => [$a->id => $this->announcements->stats($a)]),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $this->user($request);
        $announcement = new Announcement(['audience' => $this->announcements->canSendToEveryone($user) ? Announcement::ALL : Announcement::CLASSES, 'link_type' => 'none']);
        $picked = collect();

        // From a student's page ("Send a message") or a class.
        if ($request->filled('student') && ($s = $this->announcements->studentsFor($user)->with('user')->find((int) $request->query('student')))) {
            $announcement->audience = Announcement::STUDENTS;
            $picked = collect([$this->studentRow($s)]);
        }
        $classIds = $request->filled('class') ? [(int) $request->query('class')] : [];
        if ($classIds !== []) {
            $announcement->audience = Announcement::CLASSES;
        }

        return $this->form($user, $announcement, $classIds, $picked);
    }

    public function store(Request $request, CurrentTeacher $current): RedirectResponse
    {
        $user = $this->user($request);
        [$data, $classIds, $studentIds] = $this->validated($request, $user);

        if ($request->hasFile('image')) {
            $data['image_path'] = $this->media->storeAnnouncementImage($current->require(), $request->file('image'));
        }

        $announcement = Announcement::create($data + ['author_id' => $user->id]);
        $announcement->classes()->sync($classIds);
        $announcement->students()->sync($studentIds);
        AuditLogger::log('announcement.created', $announcement, ['audience' => $announcement->audience]);

        return redirect()->route('manage.announcements.show', $announcement)
            ->with('status', $announcement->isScheduled() ? __('Saved. Students see it from :time.', ['time' => $this->local($announcement->publish_at)->format('d M, g:i A')]) : __('Sent. Students see it now.'));
    }

    public function show(Request $request, Announcement $announcement): View
    {
        $this->ensureMine($request, $announcement);

        return view('manage.announcements.show', [
            'announcement' => $announcement->load(['author', 'classes:id,title', 'students.user', 'offering']),
            'stats' => $this->announcements->stats($announcement),
            'site' => app(CurrentTeacher::class)->require(),
        ]);
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        $user = $this->ensureMine($request, $announcement);

        return $this->form($user, $announcement, $announcement->classes()->pluck('offerings.id')->all(),
            $announcement->students()->with('user')->get()->map(fn (Student $s) => $this->studentRow($s)));
    }

    public function update(Request $request, Announcement $announcement, CurrentTeacher $current): RedirectResponse
    {
        $user = $this->ensureMine($request, $announcement);
        [$data, $classIds, $studentIds] = $this->validated($request, $user);

        $old = null;
        if ($request->hasFile('image')) {
            $old = $announcement->image_path;
            $data['image_path'] = $this->media->storeAnnouncementImage($current->require(), $request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $old = $announcement->image_path;
            $data['image_path'] = null;
        }

        $announcement->update($data);
        $announcement->classes()->sync($classIds);
        $announcement->students()->sync($studentIds);
        $this->media->deleteFile($old);
        AuditLogger::log('announcement.updated', $announcement, array_keys($announcement->getChanges()));

        return redirect()->route('manage.announcements.show', $announcement)->with('status', __('Saved.'));
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->ensureMine($request, $announcement);

        $announcement->delete();
        $this->media->deleteFile($announcement->image_path);
        AuditLogger::log('announcement.deleted', $announcement, ['title' => $announcement->title]);

        return redirect()->route('manage.announcements.index')->with('status', __('Deleted. Students no longer see it.'));
    }

    /**
     * Find students to pick: name or student number. No phone numbers.
     */
    public function students(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $q = trim((string) $request->query('q'));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $found = $this->announcements->studentsFor($user)
            ->where(fn ($w) => $w->where('student_code', 'like', '%'.$q.'%')->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$q.'%')))
            ->with('user')->limit(15)->get();

        return response()->json($found->map(fn (Student $s) => $this->studentRow($s))->values());
    }

    /**
     * @param  list<int>  $classIds
     * @param  Collection<int, array{id: int, name: string, code: string}>  $picked
     */
    private function form(User $user, Announcement $announcement, array $classIds, Collection $picked): View
    {
        return view('manage.announcements.form', [
            'announcement' => $announcement,
            'classes' => $this->announcements->classesFor($user)->get(['id', 'title', 'is_published']),
            'classIds' => $classIds,
            'picked' => $picked->values(),
            'canAll' => $this->announcements->canSendToEveryone($user),
            'pages' => Banner::pageLabels(),
            'site' => app(CurrentTeacher::class)->require(),
            'publishAt' => $announcement->exists ? $this->local($announcement->publish_at)->format('Y-m-d\TH:i') : null,
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<int>, 2: list<int>}
     */
    private function validated(Request $request, User $user): array
    {
        $audiences = $this->announcements->canSendToEveryone($user)
            ? [Announcement::ALL, Announcement::CLASSES, Announcement::STUDENTS]
            : [Announcement::CLASSES, Announcement::STUDENTS];
        $classIds = $this->announcements->classesFor($user)->pluck('id')->all();

        $data = $request->validate([
            'audience' => ['required', Rule::in($audiences)],
            'classes' => ['exclude_unless:audience,classes', 'required', 'array', 'min:1'],
            'classes.*' => ['integer', Rule::in($classIds)],
            'students' => ['exclude_unless:audience,students', 'required', 'array', 'min:1', 'max:'.Announcement::MAX_STUDENTS],
            'students.*' => ['integer'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'link_type' => ['required', Rule::in(Banner::LINK_TYPES)],
            'offering_id' => ['exclude_unless:link_type,class', 'required', 'integer', Rule::in($classIds)],
            'page' => ['exclude_unless:link_type,page', 'required', Rule::in(Banner::PAGES)],
            'url' => ['exclude_unless:link_type,url', 'required', 'url:https,http', 'max:255'],
            'button_text' => ['nullable', 'string', 'max:30'],
            'is_pinned' => ['nullable', 'boolean'],
            'publish_at' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
        ], [
            'audience.in' => __('Pick who gets it.'),
            'classes.required' => __('Pick at least one class.'),
            'classes.*.in' => __('You can send only to your own classes.'),
            'students.required' => __('Pick at least one student.'),
            'students.max' => __('Up to :max students. For more, send to a class.', ['max' => Announcement::MAX_STUDENTS]),
            'offering_id.required' => __('Pick the class.'),
            'offering_id.in' => __('You can link only to your own classes.'),
            'page.required' => __('Pick the page.'),
            'url.required' => __('Paste the link.'),
            'expires_on.after_or_equal' => __('The end date cannot be in the past.'),
        ]);

        $studentIds = [];
        if ($data['audience'] === Announcement::STUDENTS) {
            $studentIds = $this->announcements->studentsFor($user)->whereIn('id', $data['students'])->pluck('id')->all();
            if (count($studentIds) !== count(array_unique($data['students']))) {
                throw ValidationException::withMessages(['students' => __('One of these students is not in your classes.')]);
            }
        }

        $publishAt = filled($data['publish_at'] ?? null)
            ? CarbonImmutable::parse($data['publish_at'], config('nexora.display_timezone'))->utc()
            : now();

        return [[
            'audience' => $data['audience'],
            'title' => trim($data['title']),
            'body' => filled($data['body'] ?? null) ? trim($data['body']) : null,
            'link_type' => $data['link_type'],
            'offering_id' => $data['offering_id'] ?? null,
            'page' => $data['page'] ?? null,
            'url' => $data['url'] ?? null,
            'button_text' => $data['link_type'] === 'none' ? null : (trim((string) ($data['button_text'] ?? '')) ?: null),
            'is_pinned' => $request->boolean('is_pinned'),
            'publish_at' => $publishAt,
            'expires_on' => $data['expires_on'] ?? null,
        ], $data['audience'] === Announcement::CLASSES ? array_map('intval', $data['classes']) : [], $studentIds];
    }

    /**
     * @return array{id: int, name: string, code: string}
     */
    private function studentRow(Student $student): array
    {
        return ['id' => $student->id, 'name' => $student->user?->name ?? '—', 'code' => (string) $student->student_code];
    }

    private function ensureMine(Request $request, Announcement $announcement): User
    {
        $user = $this->user($request);
        abort_unless($this->announcements->canChange($user, $announcement), 404);

        return $user;
    }

    private function local(\DateTimeInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->timezone(config('nexora.display_timezone'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}

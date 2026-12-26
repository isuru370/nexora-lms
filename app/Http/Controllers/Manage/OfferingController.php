<?php

namespace App\Http\Controllers\Manage;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Manage\Concerns\ChecksOfferingAccess;
use App\Http\Requests\Manage\OfferingRequest;
use App\Models\Offering;
use App\Models\User;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use App\Tenancy\CurrentTeacher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OfferingController extends Controller
{
    use ChecksOfferingAccess;

    public function __construct(private TeacherMedia $media) {}

    public function index(): View
    {
        $offerings = Offering::query()
            ->manageableBy($this->user())
            ->with('instructor')
            ->withCount([
                'lessons',
                'enrolments as students_count' => fn ($q) => $q->where('status', EnrolmentStatus::Active->value),
            ])
            ->orderBy('subject')->orderBy('sort')->orderByDesc('id')
            ->get()
            ->groupBy('subject');

        return view('manage.classes.index', compact('offerings'));
    }

    public function create(): View
    {
        return view('manage.classes.form', [
            'offering' => new Offering([
                'type' => OfferingType::MonthlyClass,
                'old_lessons_access' => 'forever',
                'past_lessons_access' => false,
                'grace_days' => 0,
                'is_published' => true,
            ]),
            'subjects' => $this->subjects(),
            'instructors' => $this->instructors(),
        ]);
    }

    public function store(OfferingRequest $request): RedirectResponse
    {
        $data = $this->normalise($request->validated(), OfferingType::from($request->validated('type')));
        $data['slug'] = Offering::uniqueSlug($data['title']);
        if ($this->user()->isInstructor()) {
            $data['instructor_id'] = $this->user()->getKey();
        }
        $data['sort'] = (int) Offering::query()->max('sort') + 1;

        $offering = Offering::create($data);
        $this->saveExtras($request, $offering);

        AuditLogger::log('offering.created', $offering, ['title' => $offering->title]);

        return redirect()->route('manage.classes.show', $offering)
            ->with('status', __(':title is ready. Now add your first lessons.', ['title' => $offering->title]));
    }

    public function show(Offering $offering): View
    {
        $this->ensureManageable($offering);

        $lessons = $offering->lessons()->ordered()->get();

        return view('manage.classes.show', [
            'offering' => $offering,
            'lessonGroups' => $offering->isClass() ? $lessons->groupBy('month') : collect(['' => $lessons]),
            'lessonsCount' => $lessons->count(),
            'studentsCount' => $offering->enrolments()->where('status', EnrolmentStatus::Active->value)->count(),
        ]);
    }

    public function edit(Offering $offering): View
    {
        $this->ensureManageable($offering);

        return view('manage.classes.form', [
            'offering' => $offering,
            'subjects' => $this->subjects(),
            'instructors' => $this->instructors(),
        ]);
    }

    public function update(OfferingRequest $request, Offering $offering): RedirectResponse
    {
        $this->ensureManageable($offering);

        $data = $this->normalise($request->validated(), $offering->type);

        if ($data['title'] !== $offering->title) {
            $data['slug'] = Offering::uniqueSlug($data['title'], $offering->id);
        }

        $offering->update($data);
        $this->saveExtras($request, $offering);

        AuditLogger::log('offering.updated', $offering, array_keys($offering->getChanges()));

        return redirect()->route('manage.classes.show', $offering)->with('status', __('Saved.'));
    }

    public function destroy(Offering $offering): RedirectResponse
    {
        $this->ensureManageable($offering);

        if ($offering->enrolments()->exists()) {
            return back()->withErrors(['offering' => __('Students have joined this class, so it cannot be deleted. Unpublish it instead.')]);
        }

        $offering->delete();

        AuditLogger::log('offering.deleted', $offering, ['title' => $offering->title]);

        return redirect()->route('manage.classes.index')->with('status', __(':title was deleted.', ['title' => $offering->title]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalise(array $data, OfferingType $type): array
    {
        unset($data['type'], $data['cover'], $data['remove_cover'], $data['fees']);
        $data['type'] = $type;

        if ($type === OfferingType::Course) {
            // Month-based settings do not apply to courses.
            $data['past_lessons_access'] = false;
            $data['grace_days'] = 0;
        } else {
            $data['access_days'] = null;
        }

        return $data;
    }

    /**
     * Teachers the institute admin can give a class to (empty otherwise).
     *
     * @return Collection<int, User>
     */
    private function instructors(): Collection
    {
        $site = app(CurrentTeacher::class)->require();

        if (! $site->isInstitute() || $this->user()->isInstructor()) {
            return new Collection;
        }

        return $site->instructors()->where('status', 'active')->orderBy('name')->get();
    }

    /**
     * The class picture and (owner / assistants) the other fees.
     */
    private function saveExtras(OfferingRequest $request, Offering $offering): void
    {
        if ($request->hasFile('cover')) {
            $this->media->storeCover($offering, $request->file('cover'));
        } elseif ($request->boolean('remove_cover')) {
            $this->media->removeCover($offering);
        }

        if ($this->user()->isInstructor() || ! $request->has('fees_sent')) {
            return;
        }

        $rows = collect($request->validated('fees') ?? []);
        $keep = [];

        foreach ($rows->values() as $i => $row) {
            $fee = $row['id'] ? $offering->fees()->whereKey((int) $row['id'])->first() : null;
            $fee ??= $offering->fees()->make();
            $fee->fill(['name' => $row['name'], 'amount' => $row['amount'], 'sort' => $i])->save();
            $keep[] = $fee->id;
        }

        // Students on a removed fee go back to the class fee (nullOnDelete).
        $offering->fees()->whereNotIn('id', $keep)->get()->each->delete();
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /**
     * @return list<string>
     */
    private function subjects(): array
    {
        return Offering::query()->distinct()->orderBy('subject')->pluck('subject')->all();
    }
}

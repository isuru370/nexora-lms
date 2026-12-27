<?php

namespace App\Services\Nexora;

use App\Enums\Role;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Staff\AddStaffMember;
use App\Support\AuditLogger;
use App\Support\Phone;
use Illuminate\Support\Collection;

/**
 * Brings an institute's Nexora teachers online as its LMS teachers.
 *
 *   linked   already brought in (users.nexora_teacher_id)
 *   match    a teacher here with the same mobile / email: linked, not added again
 *   new      added as a teacher here, with a "set your password" link
 *   blocked  the mobile / email is someone else's here, or there is no valid mobile
 *
 * Only what a teacher's account and page need comes over. Physical classes,
 * payments and salaries stay in Nexora; online income stays here.
 */
class NexoraTeachers
{
    public const PERMISSIONS = ['lessons' => true, 'students' => true, 'payments' => false, 'announcements' => true];

    public function __construct(private NexoraClient $client, private AddStaffMember $add) {}

    /**
     * Nexora's teachers, each with what would happen to them here.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Teacher $site): Collection
    {
        $people = User::query()->where('teacher_id', $site->id)->get(['id', 'name', 'role', 'phone', 'email', 'nexora_teacher_id']);

        return collect($this->client->teachers($site))->map(function (array $t) use ($people) {
            $phone = Phone::normalize($t['mobile']);
            $linked = $people->firstWhere('nexora_teacher_id', $t['id']);
            $same = $linked ? null : $people->first(fn (User $u) => ($phone && $u->phone === $phone) || ($t['email'] && $u->email === $t['email']));

            [$state, $note, $user] = match (true) {
                $linked !== null => ['linked', __('Online as :name', ['name' => $linked->name]), $linked],
                $same !== null && $same->role === Role::Instructor && ! $same->nexora_teacher_id => ['match', __('Already a teacher here (:name): will be linked', ['name' => $same->name]), $same],
                $same !== null => ['blocked', __('This mobile or email is :name\'s here (:role).', ['name' => $same->name, 'role' => $same->role->label()]), null],
                $phone === null => ['blocked', __('No valid mobile number in Nexora.'), null],
                default => ['new', null, null],
            };

            return $t + ['phone' => $phone, 'state' => $state, 'note' => $note, 'user' => $user];
        })->sortBy(fn ($r) => [['new' => 0, 'match' => 1, 'linked' => 2, 'blocked' => 3][$r['state']], mb_strtolower($r['name'])])->values();
    }

    /**
     * @param  list<int>  $ids  Nexora teacher ids to bring online
     * @param  array<int, string>  $emails  typed email per Nexora id (for those without one)
     * @return array{added: list<array{name: string, link: string, emailed: bool}>, linked: list<string>, skipped: list<string>}
     */
    public function import(Teacher $site, array $ids, array $emails): array
    {
        $out = ['added' => [], 'linked' => [], 'skipped' => []];
        $rows = $this->rows($site)->keyBy('id');

        foreach (array_unique($ids) as $id) {
            $row = $rows->get($id);
            if (! $row || in_array($row['state'], ['linked', 'blocked'], true)) {
                $out['skipped'][] = $row ? $row['name'].': '.($row['note'] ?? __('already online')) : '#'.$id;

                continue;
            }

            if ($row['state'] === 'match') {
                $this->fill($row['user'], $row, keepName: true);
                $out['linked'][] = $row['user']->name;

                continue;
            }

            $email = strtolower(trim((string) ($emails[$id] ?? $row['email'] ?? '')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out['skipped'][] = $row['name'].': '.__('needs an email for the login link');

                continue;
            }
            if (User::query()->where('teacher_id', $site->id)->where('email', $email)->exists()) {
                $out['skipped'][] = $row['name'].': '.__('the email :email is used by someone here', ['email' => $email]);

                continue;
            }

            $result = $this->add->handle($site, [
                'role' => Role::Instructor->value, 'name' => $row['name'], 'phone' => $row['phone'], 'email' => $email,
                'subject_line' => $this->subjectLine($row), 'permissions' => self::PERMISSIONS,
            ]);
            $this->fill($result->user, $row, keepName: true);
            $result->user->update(['show_on_site' => true]);
            $out['added'][] = ['name' => $result->user->name, 'link' => $result->link, 'emailed' => $result->emailed];
        }

        AuditLogger::log('nexora.import', $site, ['added' => count($out['added']), 'linked' => count($out['linked']), 'skipped' => count($out['skipped'])]);

        return $out;
    }

    /**
     * Teachers brought in before: name, subjects, qualifications, experience
     * and active / inactive from Nexora again. Mobile and email are not
     * changed (they are the login).
     *
     * @return array{updated: int, missing: list<string>}
     */
    public function update(Teacher $site): array
    {
        $rows = collect($this->client->teachers($site))->keyBy('id');
        $updated = 0;
        $missing = [];

        User::query()->where('teacher_id', $site->id)->whereNotNull('nexora_teacher_id')->get()->each(function (User $u) use ($rows, &$updated, &$missing) {
            $row = $rows->get($u->nexora_teacher_id);
            if (! $row) {
                $u->update(['nexora_active' => false, 'nexora_synced_at' => now()]);
                $missing[] = $u->name;

                return;
            }
            $this->fill($u, $row, keepName: false);
            $updated++;
        });

        AuditLogger::log('nexora.update', $site, ['updated' => $updated, 'missing' => count($missing)]);

        return ['updated' => $updated, 'missing' => $missing];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function fill(User $user, array $row, bool $keepName): void
    {
        $user->forceFill(array_filter([
            'nexora_teacher_id' => $row['id'],
            'nexora_active' => $row['is_active'],
            'nexora_synced_at' => now(),
            'name' => $keepName ? null : $row['name'],
            'subject_line' => $this->subjectLine($row),
            'qualifications' => $row['qualifications'] ? mb_substr(trim($row['qualifications']), 0, 200) : null,
            'about' => $row['experience'] ? mb_substr(trim($row['experience']), 0, 1500) : null,
        ], fn ($v) => $v !== null && $v !== ''))->save();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function subjectLine(array $row): ?string
    {
        return $row['subjects'] ? mb_substr(implode(' · ', $row['subjects']), 0, 120) : null;
    }
}

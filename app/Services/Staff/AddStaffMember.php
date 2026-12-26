<?php

namespace App\Services\Staff;

use App\Enums\Role;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Services\Auth\PasswordLinks;
use App\Services\Teachers\TeacherMedia;
use App\Support\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Adds a teacher (institute sites) or an assistant to the current site.
 *
 * The account gets a random password nobody knows; it can only be used once
 * the person opens the emailed link and sets a password. So nobody is added
 * without accepting.
 *
 * If the person already teaches on NexoraLMS (their own site, or another
 * institute), their name stays as typed but an empty subject line, bio and
 * photo are copied from there. Their classes, students and payments on that
 * other site are never touched or shown here.
 */
class AddStaffMember
{
    public function __construct(private PasswordLinks $links, private TeacherMedia $media) {}

    /**
     * @param  array{role: string, name: string, phone: string, email: string, subject_line?: ?string, bio?: ?string, permissions?: array<string, bool>, photo?: ?UploadedFile}  $data
     */
    public function handle(Teacher $site, array $data): StaffResult
    {
        $existing = $this->existingProfile($site, $data['email'], $data['phone']);

        $user = DB::transaction(function () use ($site, $data, $existing): User {
            $user = User::create([
                'teacher_id' => $site->getKey(),
                'role' => Role::from($data['role']),
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'password' => Str::random(40),
                'subject_line' => ($data['subject_line'] ?? null) ?: $existing?->subjectLine,
                'bio' => ($data['bio'] ?? null) ?: $existing?->bio,
                'zoom_email' => $data['zoom_email'] ?? null,
                'permissions' => $data['permissions'] ?? [],
            ]);

            AuditLogger::log('staff.added', $user, [
                'role' => $user->role->value,
                'known_from' => $existing?->siteSlug,
            ]);

            return $user;
        });

        if (($data['photo'] ?? null) instanceof UploadedFile) {
            $this->media->storeStaffPhoto($user, $data['photo']);
        } elseif ($existing?->photoPath) {
            $this->media->copyStaffPhoto($user, $existing->photoPath);
        }

        $link = $this->links->invite($user);

        return new StaffResult($user, $link, $this->send($site, $user, $link), $existing);
    }

    /**
     * A new link (the old one stops working only when a password is set).
     */
    public function resend(Teacher $site, User $user): StaffResult
    {
        $link = $this->links->invite($user);

        AuditLogger::log('staff.invite_sent', $user);

        return new StaffResult($user, $link, $this->send($site, $user, $link), null);
    }

    /**
     * The same person teaching elsewhere on NexoraLMS, found by email or mobile.
     */
    public function existingProfile(Teacher $site, string $email, string $phone): ?ExistingProfile
    {
        $match = User::query()
            ->with('teacher')
            ->where('teacher_id', '!=', $site->getKey())
            ->whereIn('role', [Role::Teacher->value, Role::Instructor->value])
            ->where('status', 'active')
            ->where(fn ($query) => $query->where('email', $email)->orWhere('phone', $phone))
            ->orderByRaw('role = ? desc', [Role::Teacher->value]) // their own site first
            ->first();

        if ($match === null || $match->teacher === null) {
            return null;
        }

        // A site owner's profile lives on the site; an institute teacher's on the user.
        $own = $match->isOwner();

        return new ExistingProfile(
            siteSlug: $match->teacher->slug,
            siteName: $match->teacher->display_name,
            ownSite: $own,
            subjectLine: $own ? $match->teacher->subject_line : $match->subject_line,
            bio: $own ? $match->teacher->bio : $match->bio,
            photoPath: $own ? $match->teacher->photo_path : $match->photo_path,
        );
    }

    private function send(Teacher $site, User $user, string $link): bool
    {
        try {
            $user->notify(new StaffInvitation($site, $link));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}

<?php

namespace Database\Seeders;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingType;
use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\PaymentPeriod;
use App\Models\PlatformSetting;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Live\LiveSchedule;
use App\Services\Students\RegisterStudent;
use App\Services\Teachers\CreateTeacher;
use App\Support\Month;
use App\Tenancy\CurrentTeacher;
use Illuminate\Database\Seeder;

/**
 * Local demo data. Every password is "password".
 *
 *   Super Admin  app.<base>/admin          admin@nexoralms.test
 *   Teacher      kasun.<base>/manage       kasun@nexoralms.test or 077 000 0001
 *   Teacher      nimal.<base>/manage       nimal@nexoralms.test or 077 000 0002
 *   Student      kasun.<base>/login        071 000 0001
 *   Student      nimal.<base>/login        071 000 0001  (same number, separate account)
 *   Institute    apex.<base>/manage        apex@nexoralms.test or 077 000 0010 (admin)
 *   Inst. teacher apex.<base>/manage       ruwan@nexoralms.test or 077 000 0011
 *   Inst. teacher apex.<base>/manage       dilini@nexoralms.test or 077 000 0012
 *   Assistant    apex.<base>/manage        kamal@nexoralms.test or 077 000 0013
 *   Students     apex.<base>/login         071 000 0001, 071 000 0002 (brother and sister), 071 000 0003
 */
class DatabaseSeeder extends Seeder
{
    public function run(CreateTeacher $createTeacher, RegisterStudent $registerStudent, CurrentTeacher $current): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Demo seeder skipped in production.');

            return;
        }

        // Local demo: the draft terms are published, so owners agree at their next login.
        if ((int) PlatformSetting::terms()['version'] === 0) {
            PlatformSetting::write('terms', [
                'version' => 1,
                'text' => file_get_contents(resource_path('terms/draft.txt')),
                'published_at' => now()->toIso8601String(),
            ]);
        }

        $this->call(PlatformSeeder::class);

        User::query()->firstOrCreate(
            ['email' => 'admin@nexoralms.test', 'teacher_id' => null],
            ['name' => 'Nexora Admin', 'role' => Role::SuperAdmin, 'password' => 'password'],
        );

        $demo = [
            ['slug' => 'kasun', 'display_name' => 'Kasun Perera', 'subject_line' => 'A/L Physics · Sinhala medium', 'owner_name' => 'Kasun Perera', 'phone' => '+94770000001', 'email' => 'kasun@nexoralms.test'],
            ['slug' => 'nimal', 'display_name' => 'Nimal Silva', 'subject_line' => 'O/L Maths · English medium', 'owner_name' => 'Nimal Silva', 'phone' => '+94770000002', 'email' => 'nimal@nexoralms.test'],
        ];

        $this->institute($createTeacher, $registerStudent, $current);

        foreach ($demo as $data) {
            $teacher = Teacher::query()->where('slug', $data['slug'])->first()
                ?? $createTeacher->handle($data + ['password' => 'password'], sendInvite: false);

            $current->runAs($teacher, function () use ($teacher, $registerStudent, $data) {
                Offering::query()->firstOrCreate(['slug' => 'demo-class'], [
                    'type' => OfferingType::MonthlyClass,
                    'title' => $data['subject_line'].' – Theory',
                    'subject' => explode(' · ', $data['subject_line'])[0],
                    'grade' => '2027',
                    'fee' => 2000,
                    'is_published' => true,
                    'description' => 'Demo class. Add lessons from the teacher panel.',
                ]);

                $exists = User::query()
                    ->where('teacher_id', $teacher->id)
                    ->where('phone', '+94710000001')
                    ->exists();

                if (! $exists) {
                    $registerStudent->handle([
                        'name' => 'Demo Student',
                        'phone' => '+94710000001',
                        'password' => 'password',
                        'school' => 'Royal College',
                        'grade' => '2027 A/L',
                    ]);
                }
            });
        }
    }

    /**
     * An institute with two teachers, each with a class.
     */
    private function institute(CreateTeacher $createTeacher, RegisterStudent $registerStudent, CurrentTeacher $current): void
    {
        $site = Teacher::query()->where('slug', 'apex')->first()
            ?? $createTeacher->handle([
                'slug' => 'apex',
                'kind' => SiteKind::Institute->value,
                'display_name' => 'Apex Institute',
                'subject_line' => 'A/L Science · Online classes',
                'owner_name' => 'Apex Admin',
                'phone' => '+94770000010',
                'email' => 'apex@nexoralms.test',
                'password' => 'password',
            ], sendInvite: false);

        $teachers = [
            ['name' => 'Ruwan Jayasinghe', 'phone' => '+94770000011', 'email' => 'ruwan@nexoralms.test', 'subject' => 'Chemistry'],
            ['name' => 'Dilini Fernando', 'phone' => '+94770000012', 'email' => 'dilini@nexoralms.test', 'subject' => 'Biology'],
        ];

        $current->runAs($site, function () use ($site, $teachers, $registerStudent) {
            foreach ($teachers as $i => $data) {
                $user = User::query()->firstOrCreate(
                    ['teacher_id' => $site->id, 'email' => $data['email']],
                    [
                        'role' => Role::Instructor,
                        'name' => $data['name'],
                        'phone' => $data['phone'],
                        'subject_line' => 'A/L '.$data['subject'],
                        'password' => 'password',
                        'permissions' => ['lessons' => true, 'students' => true, 'payments' => $i === 0, 'announcements' => true],
                    ],
                );

                Offering::query()->firstOrCreate(['slug' => 'demo-'.strtolower($data['subject'])], [
                    'instructor_id' => $user->id,
                    'type' => OfferingType::MonthlyClass,
                    'title' => '2027 A/L '.$data['subject'].' – Theory',
                    'subject' => $data['subject'],
                    'grade' => '2027',
                    'fee' => 2500,
                    'is_published' => true,
                ]);
            }

            // Other fees on the first class: a discount and a free card.
            $first = Offering::query()->orderBy('id')->first();
            $first?->fees()->firstOrCreate(['name' => 'Sibling discount'], ['amount' => 2000, 'sort' => 0]);
            $first?->fees()->firstOrCreate(['name' => 'Free card'], ['amount' => 0, 'sort' => 1]);

            // The first class is live: every Friday (and today's weekday, so
            // "Today" has a class) 8.00 - 12.00, from two weeks ago for two months.
            if ($first && ! $first->liveSeries()->exists()) {
                $first->update(['delivery' => 'live']);
                app(LiveSchedule::class)->createSeries($first, [
                    'starts_on' => now()->subWeeks(2)->toDateString(),
                    'ends_on' => now()->addMonths(2)->toDateString(),
                    'weekdays' => array_values(array_unique([5, now(config('nexora.display_timezone'))->isoWeekday()])),
                    'start_time' => '08:00',
                    'end_time' => '12:00',
                    'zoom_join_url' => 'https://zoom.us/j/0000000000', // demo link
                ], User::query()->where('teacher_id', $site->id)->where('role', Role::Instructor->value)->orderBy('id')->firstOrFail());
            }

            // An assistant who can see all students (but not settings).
            User::query()->firstOrCreate(
                ['teacher_id' => $site->id, 'email' => 'kamal@nexoralms.test'],
                ['role' => Role::Assistant, 'name' => 'Kamal Assistant', 'phone' => '+94770000013', 'password' => 'password',
                    'permissions' => ['lessons' => true, 'students' => true, 'payments' => true, 'announcements' => true]],
            );

            // A few students in the two classes; one paid this month, one with a free month.
            $classes = Offering::query()->orderBy('id')->get();
            $students = [
                ['Demo Student', '+94710000001', [0, 1], 'paid'],
                ['Amaya Silva', '+94710000002', [0], 'free'],
                ['Kavindu Silva', '+94710000002', [1], null],   // same mobile as his sister
                ['Nethmi Perera', '+94710000003', [0], null],
            ];

            foreach ($students as [$name, $phone, $in, $month]) {
                $user = User::query()->where('teacher_id', $site->id)->where('name', $name)->first()
                    ?? $registerStudent->handle(['name' => $name, 'phone' => $phone, 'password' => 'password', 'grade' => '2027 A/L', 'phone_verified' => true]);

                foreach ($in as $i) {
                    $enrolment = Enrolment::query()->firstOrCreate(
                        ['student_id' => $user->student->id, 'offering_id' => $classes[$i]->id],
                        ['status' => EnrolmentStatus::Active, 'enrolled_at' => now()],
                    );

                    if ($month && $i === $in[0]) {
                        PaymentPeriod::query()->firstOrCreate(
                            ['enrolment_id' => $enrolment->id, 'month' => Month::current()],
                            ['source' => $month === 'free' ? PaymentPeriod::SOURCE_FREE : PaymentPeriod::SOURCE_MANUAL],
                        );
                    }
                }
            }
        });
    }
}

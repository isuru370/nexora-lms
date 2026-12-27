<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\SiteKind;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\LiveAttendance;
use App\Models\LiveSession;
use App\Models\Offering;
use App\Models\PaymentPeriod;
use App\Models\Teacher;
use App\Models\User;
use App\Tenancy\CurrentTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

/**
 * Class → Students for a month: payment status, live joins, recordings,
 * Excel and print, and what teachers may see.
 */
class ClassStudentsReportTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Teacher $site;

    private User $owner;

    private User $ruwan;

    private User $amaya;

    private User $nethmi;

    private User $kavindu;

    private Offering $chemistry;

    private Enrolment $amayaIn;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));

        $this->site = $this->makeTeacher('apex');
        $this->site->forceFill(['kind' => SiteKind::Institute])->save();
        $this->owner = $this->ownerOf($this->site);
        $this->ruwan = User::create([
            'teacher_id' => $this->site->id, 'role' => Role::Instructor, 'name' => 'Ruwan', 'phone' => '+94771110001',
            'password' => 'password', 'status' => 'active', 'permissions' => ['lessons' => true, 'students' => true],
        ]);
        $this->chemistry = $this->makeOffering($this->site, ['title' => 'Chemistry', 'fee' => 2500, 'instructor_id' => $this->ruwan->id, 'delivery' => 'live']);
        $this->amaya = $this->makeStudent($this->site, '+94712223333', 'Amaya');
        $this->nethmi = $this->makeStudent($this->site, '+94714445555', 'Nethmi');
        $this->kavindu = $this->makeStudent($this->site, '+94716667777', 'Kavindu');
        $this->amayaIn = $this->enrol($this->amaya, $this->chemistry);
        $nethmiIn = $this->enrol($this->nethmi, $this->chemistry);
        $this->enrol($this->kavindu, $this->chemistry);

        $this->travelTo(CarbonImmutable::parse('2027-02-20 10:00', 'Asia/Colombo'));
        $this->in(function () use ($nethmiIn) {
            // Amaya paid February (receipt), Nethmi had a free month, Kavindu nothing.
            PaymentPeriod::create(['enrolment_id' => $this->amayaIn->id, 'month' => '2027-02', 'source' => PaymentPeriod::SOURCE_MANUAL]);
            PaymentPeriod::create(['enrolment_id' => $nethmiIn->id, 'month' => '2027-02', 'source' => PaymentPeriod::SOURCE_FREE]);

            // Two live days held in February, one cancelled, one still to come.
            $make = fn (string $at, ?string $cancelled = null) => LiveSession::create([
                'offering_id' => $this->chemistry->id, 'starts_at' => CarbonImmutable::parse($at, 'Asia/Colombo'),
                'ends_at' => CarbonImmutable::parse($at, 'Asia/Colombo')->addHours(2), 'cancelled_at' => $cancelled,
            ]);
            $one = $make('2027-02-05 16:00');
            $make('2027-02-12 16:00');
            $make('2027-02-15 16:00', now());
            $make('2027-02-26 16:00');
            LiveAttendance::create(['live_session_id' => $one->id, 'student_id' => $this->amayaIn->student_id, 'first_joined_at' => now(), 'last_joined_at' => now(), 'joins' => 1]);

            $lesson = Lesson::create(['offering_id' => $this->chemistry->id, 'title' => 'Feb 5', 'month' => '2027-02', 'video_provider' => 'youtube', 'video_ref' => 'abc12345678', 'is_published' => true]);
            LessonView::create(['lesson_id' => $lesson->id, 'student_id' => $this->amayaIn->student_id, 'first_viewed_at' => now(), 'last_viewed_at' => now()]);
        });
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentTeacher::class)->runAs($this->site, $fn);
    }

    private function url(string $path): string
    {
        return $this->tenantUrl('apex', $path);
    }

    public function test_the_owner_sees_each_students_month_with_phones_payments_and_attendance(): void
    {
        $res = $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02"))->assertOk();
        $res->assertSee('Amaya')->assertSee('Nethmi')->assertSee('Kavindu')
            ->assertSee('071 222 3333', false)
            ->assertSee('Paid (marked)')->assertSee('Free month')->assertSee('Not paid')
            ->assertSee('/ 2', false)   // two live days held so far (cancelled and future ones don't count)
            ->assertSee('/ 1', false);  // one recording

        $this->assertSame([3, 1, 1, 1], [
            $res->viewData('summary')['students'], $res->viewData('summary')['paid'],
            $res->viewData('summary')['free'], $res->viewData('summary')['unpaid'],
        ]);
        $amaya = $res->viewData('rows')->firstWhere('name', 'Amaya');
        $this->assertSame([1, 1], [$amaya['live'], $amaya['watched']]);

        // Filter: only not paid.
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02&status=unpaid"))
            ->assertSee('Kavindu')->assertDontSee('Amaya');
        // Search.
        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02&q=neth"))
            ->assertSee('Nethmi')->assertDontSee('Kavindu');
    }

    public function test_a_waiting_slip_shows_as_checking(): void
    {
        $this->actingAs($this->kavindu)->post($this->url('pay'), [
            'lines' => [$this->in(fn () => Enrolment::query()->where('student_id', $this->kavindu->student()->first()->id)->value('id')) => ['2027-02']],
            'slip' => UploadedFile::fake()->image('slip.jpg', 600, 900),
        ])->assertSessionHasNoErrors();

        $res = $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02"));
        $res->assertSee('Checking slip');
        $this->assertSame(1, $res->viewData('summary')['waiting']);
    }

    public function test_excel_has_the_rows_and_the_print_page_works(): void
    {
        $res = $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students/excel?month=2027-02"))->assertOk();
        $this->assertStringContainsString('chemistry-2027-02.xlsx', $res->headers->get('content-disposition'));

        $file = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($file, $res->streamedContent());
        $reader = new Reader;
        $reader->open($file);
        $cells = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells[] = array_map(fn ($v) => (string) $v, $row->toArray());
            }
        }
        $reader->close();
        unlink($file);

        $flat = collect($cells)->flatten()->all();
        $this->assertContains('Amaya', $flat);
        $this->assertContains('+94712223333', $flat);
        $this->assertContains('Paid (marked)', $flat);
        $this->assertContains('Not paid', $flat);

        $this->actingAs($this->owner)->get($this->url("manage/classes/{$this->chemistry->id}/students/print?month=2027-02"))->assertOk()
            ->assertSee('Print / save as PDF')->assertSee('February 2027')->assertSee('Kavindu');
    }

    public function test_a_teacher_sees_own_class_without_phones_and_payments_only_when_allowed(): void
    {
        $page = $this->url("manage/classes/{$this->chemistry->id}/students?month=2027-02");
        $this->actingAs($this->ruwan)->get($page)->assertOk()
            ->assertSee('Amaya')->assertDontSee('071 222 3333')->assertDontSee('+94712223333')
            ->assertDontSee('Paid (marked)')->assertDontSee('Not paid');

        $excel = $this->actingAs($this->ruwan)->get($this->url("manage/classes/{$this->chemistry->id}/students/excel?month=2027-02"))->streamedContent();
        $this->assertStringNotContainsString('94712223333', $excel);

        $this->site->forceFill(['teacher_settings' => ['see_payments' => true]])->save();
        $this->actingAs($this->ruwan)->get($page)->assertSee('Paid (marked)')->assertSee('Not paid')->assertDontSee('071 222 3333');

        // Not someone else's class.
        $physics = $this->makeOffering($this->site, ['title' => 'Physics']);
        $this->actingAs($this->ruwan)->get($this->url("manage/classes/{$physics->id}/students"))->assertNotFound();
        $this->actingAs($this->ruwan)->get($this->url("manage/classes/{$physics->id}/students/excel"))->assertNotFound();
    }
}

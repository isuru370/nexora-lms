<?php

use App\Enums\Role;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Central;
use App\Http\Controllers\Manage;
use App\Http\Controllers\Student;
use App\Http\Controllers\Tenant;
use App\Models\User;
use App\Support\Domains;
use App\Tenancy\CurrentTeacher;
use Illuminate\Support\Facades\Route;

// {staff}: a teacher or assistant of the current site only. Users are not
// tenant-scoped, so implicit binding would find any user by id.
Route::bind('staff', fn (string $value) => User::query()
    ->whereKey((int) $value)
    ->where('teacher_id', app(CurrentTeacher::class)->id() ?? 0)
    ->whereIn('role', [Role::Instructor->value, Role::Assistant->value])
    ->firstOrFail());

/*
|--------------------------------------------------------------------------
| Central site: app.<base>
|--------------------------------------------------------------------------
*/

Route::domain(Domains::central())->middleware('central')->group(function () {
    Route::get('/', Central\HomeController::class)->name('central.home');
    Route::get('terms', Central\TermsController::class)->name('central.terms');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('guest')->group(function () {
            Route::get('login', [Admin\AuthController::class, 'create'])->name('login');
            Route::post('login', [Admin\AuthController::class, 'store'])->name('login.store');
        });

        Route::middleware(['auth', 'role:super_admin'])->group(function () {
            Route::post('logout', [Admin\AuthController::class, 'destroy'])->name('logout');
            Route::get('/', Admin\DashboardController::class)->name('dashboard');
            Route::get('teachers', [Admin\TeacherController::class, 'index'])->name('teachers.index');
            Route::get('teachers/create', [Admin\TeacherController::class, 'create'])->name('teachers.create');
            Route::post('teachers', [Admin\TeacherController::class, 'store'])->name('teachers.store');
            Route::post('teachers/{teacher}/invite', [Admin\TeacherController::class, 'invite'])->name('teachers.invite');
            Route::put('teachers/{teacher}/powered-by', [Admin\TeacherController::class, 'poweredBy'])->name('teachers.powered-by');
            Route::get('teachers/{teacher}', [Admin\SiteBillingController::class, 'show'])->name('teachers.show');
            Route::put('teachers/{teacher}/trial', [Admin\SiteBillingController::class, 'extendTrial'])->name('teachers.trial');
            Route::post('teachers/{teacher}/paid', [Admin\SiteBillingController::class, 'paid'])->name('teachers.paid');
            Route::put('teachers/{teacher}/block', [Admin\SiteBillingController::class, 'block'])->name('teachers.block');
            Route::put('teachers/{teacher}/unblock', [Admin\SiteBillingController::class, 'unblock'])->name('teachers.unblock');
            Route::put('teachers/{teacher}/plan', [Admin\SiteBillingController::class, 'plan'])->name('teachers.plan');
            Route::get('settings', [Admin\PlatformSettingsController::class, 'edit'])->name('settings');
            Route::put('settings/pricing', [Admin\PlatformSettingsController::class, 'pricing'])->name('settings.pricing');
            Route::put('settings/terms', [Admin\PlatformSettingsController::class, 'terms'])->name('settings.terms');
        });
    });
});

// Bare base domain -> central site.
Route::domain(Domains::base())->get('/', fn () => redirect()->away(Domains::centralUrl()));

/*
|--------------------------------------------------------------------------
| Teacher sites: <slug>.<base>
|--------------------------------------------------------------------------
|
| No domain constraint here: ResolveTenant has already found the teacher
| from the host, and the "tenant" middleware returns 404 everywhere else.
|
*/

Route::middleware('tenant')->group(function () {
    // Teacher panel
    Route::prefix('manage')->name('manage.')->middleware('site.open')->group(function () {
        Route::middleware('guest')->group(function () {
            Route::get('login', [Manage\AuthController::class, 'create'])->name('login');
            Route::post('login', [Manage\AuthController::class, 'store'])->name('login.store');
            Route::get('forgot-password', [Manage\PasswordController::class, 'request'])->name('password.request');
            Route::post('forgot-password', [Manage\PasswordController::class, 'email'])->name('password.email');
        });

        // Invite / reset links (signed, single use)
        Route::middleware('signed')->group(function () {
            Route::get('set-password/{user}/{fingerprint}', [Manage\PasswordController::class, 'edit'])->name('password.edit');
            Route::post('set-password/{user}/{fingerprint}', [Manage\PasswordController::class, 'update'])->name('password.update');
        });

        Route::middleware(['auth', 'role:teacher,assistant,instructor'])->group(function () {
            Route::post('logout', [Manage\AuthController::class, 'destroy'])->name('logout');
            Route::get('/', Manage\DashboardController::class)->name('dashboard');
        });

        // An institute teacher's own Zoom account ("own" mode), and their page
        Route::middleware(['auth', 'role:instructor'])->group(function () {
            Route::get('my-profile', [Manage\MyProfileController::class, 'edit'])->name('my-profile');
            Route::put('my-profile', [Manage\MyProfileController::class, 'update'])->name('my-profile.update');
            Route::get('my-zoom', [Manage\MyZoomController::class, 'show'])->name('my-zoom');
            Route::put('my-zoom', [Manage\MyZoomController::class, 'update'])->name('my-zoom.update');
            Route::post('my-zoom/test', [Manage\MyZoomController::class, 'test'])->middleware('throttle:10,1')->name('my-zoom.test');
        });

        // Classes, courses and lessons (owner, or assistants with "lessons" permission)
        Route::middleware(['auth', 'role:teacher,assistant,instructor', 'permission:lessons'])->group(function () {
            Route::get('youtube/lookup', [Manage\LessonController::class, 'lookup'])->name('youtube.lookup');
            Route::resource('classes', Manage\OfferingController::class)->parameters(['classes' => 'offering']);

            Route::scopeBindings()->group(function () {
                Route::get('classes/{offering}/lessons/create', [Manage\LessonController::class, 'create'])->name('lessons.create');
                Route::post('classes/{offering}/lessons', [Manage\LessonController::class, 'store'])->name('lessons.store');
                Route::get('classes/{offering}/lessons/{lesson}/edit', [Manage\LessonController::class, 'edit'])->name('lessons.edit');
                Route::put('classes/{offering}/lessons/{lesson}', [Manage\LessonController::class, 'update'])->name('lessons.update');
                Route::delete('classes/{offering}/lessons/{lesson}', [Manage\LessonController::class, 'destroy'])->name('lessons.destroy');
            });

            // Live (Zoom) classes
            Route::get('live', [Manage\LiveController::class, 'index'])->name('live.index');
            Route::get('classes/{offering}/live', [Manage\LiveController::class, 'forClass'])->name('live.class');
            Route::get('classes/{offering}/live/schedule', [Manage\LiveController::class, 'createSeries'])->name('live.series.create');
            Route::post('classes/{offering}/live/schedule', [Manage\LiveController::class, 'storeSeries'])->name('live.series.store');
            Route::get('classes/{offering}/live/day', [Manage\LiveController::class, 'createDay'])->name('live.day.create');
            Route::post('classes/{offering}/live/day', [Manage\LiveController::class, 'storeDay'])->name('live.day.store');
            Route::get('live-schedules/{series}/edit', [Manage\LiveController::class, 'editSeries'])->name('live.series.edit');
            Route::put('live-schedules/{series}', [Manage\LiveController::class, 'updateSeries'])->name('live.series.update');
            Route::delete('live-schedules/{series}', [Manage\LiveController::class, 'endSeries'])->name('live.series.end');
            Route::get('live/{session}', [Manage\LiveController::class, 'show'])->name('live.show');
            Route::get('live/{session}/edit', [Manage\LiveController::class, 'editDay'])->name('live.day.edit');
            Route::put('live/{session}', [Manage\LiveController::class, 'updateDay'])->name('live.day.update');
            Route::put('live/{session}/cancel', [Manage\LiveController::class, 'cancel'])->name('live.cancel');
            Route::get('live/{session}/start', [Manage\LiveController::class, 'start'])->middleware('throttle:20,1')->name('live.start');
            Route::put('live/{session}/recording', [Manage\LiveController::class, 'recording'])->name('live.recording');
            Route::post('live/{session}/zoom', [Manage\LiveController::class, 'zoom'])->middleware('throttle:20,1')->name('live.zoom');
        });

        // Students (owner, or staff with the "students" permission; an
        // institute teacher sees only students of their own classes)
        // Announcements to students (a teacher: their own classes).
        Route::middleware(['auth', 'role:teacher,assistant,instructor', 'permission:announcements'])->group(function () {
            Route::get('announcements/students', [Manage\AnnouncementController::class, 'students'])->middleware('throttle:60,1')->name('announcements.students');
            Route::resource('announcements', Manage\AnnouncementController::class);
        });

        // An institute teacher: their classes' payments, read only (Settings → Teachers).
        Route::get('class-payments', [Manage\ClassPaymentController::class, 'index'])->middleware(['auth', 'role:instructor'])->name('class-payments');
        Route::get('earnings', Manage\EarningsController::class)->middleware(['auth', 'role:instructor'])->name('earnings');

        // Slips, approve / reject, cash, receipts: the owner and assistants only.
        Route::middleware(['auth', 'role:teacher,assistant', 'permission:payments'])->group(function () {
            Route::get('payments', [Manage\PaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [Manage\PaymentController::class, 'show'])->name('payments.show');
            Route::get('payments/{payment}/slip', [Manage\PaymentController::class, 'slip'])->name('payments.slip');
            Route::get('payments/{payment}/receipt', [Manage\PaymentController::class, 'receipt'])->name('payments.receipt');
            Route::put('payments/{payment}/approve', [Manage\PaymentController::class, 'approve'])->name('payments.approve');
            Route::put('payments/{payment}/reject', [Manage\PaymentController::class, 'reject'])->name('payments.reject');
            Route::get('students/{student}/take-payment', [Manage\OfficePaymentController::class, 'create'])->name('payments.office');
            Route::post('students/{student}/take-payment', [Manage\OfficePaymentController::class, 'store'])->name('payments.office.store');
            Route::put('students/{student}/admission', [Manage\OfficePaymentController::class, 'admission'])->name('students.admission');
            Route::get('income/create', [Manage\IncomeController::class, 'create'])->name('income.create');
            Route::get('income/students', [Manage\IncomeController::class, 'students'])->middleware('throttle:60,1')->name('income.students');
            Route::post('income', [Manage\IncomeController::class, 'store'])->name('income.store');
            Route::get('receipts', [Manage\ReceiptController::class, 'index'])->name('receipts.index');
            Route::get('receipts/excel', [Manage\ReceiptController::class, 'export'])->middleware('throttle:20,1')->name('receipts.excel');
            Route::get('receipts/print', [Manage\ReceiptController::class, 'print'])->name('receipts.print');
            Route::put('receipts/{receipt}/void', [Manage\ReceiptController::class, 'void'])->name('receipts.void');
            Route::post('classes/{offering}/students/remind', [Manage\FeeReminderController::class, 'store'])->middleware('throttle:20,1')->name('classes.students.remind');
        });

        // Money out and profit: the owner and assistants with "reports".
        Route::middleware(['auth', 'role:teacher,assistant', 'permission:reports'])->group(function () {
            Route::get('expenses', [Manage\ExpenseController::class, 'index'])->name('expenses.index');
            Route::post('expenses', [Manage\ExpenseController::class, 'store'])->name('expenses.store');
            Route::put('expenses/{expense}/void', [Manage\ExpenseController::class, 'void'])->name('expenses.void');
            Route::get('expenses/{expense}/bill', [Manage\ExpenseController::class, 'bill'])->name('expenses.bill');
            Route::get('reports', [Manage\ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/print', [Manage\ReportController::class, 'print'])->name('reports.print');
            Route::get('reports/excel', [Manage\ReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.excel');
            Route::post('reports/payouts/{instructor}', [Manage\ReportController::class, 'payout'])->name('reports.payout');
            Route::delete('reports/payouts/{instructor}', [Manage\ReportController::class, 'unpayout'])->name('reports.unpayout');
        });

        // Class extras (seminar, tute, paper): like fee options, by anyone with "payments" (a teacher: own classes).
        Route::middleware(['auth', 'role:teacher,assistant,instructor', 'permission:payments'])->scopeBindings()->group(function () {
            Route::post('classes/{offering}/items', [Manage\OfferingItemController::class, 'store'])->name('classes.items.store');
            Route::put('classes/{offering}/items/{item}', [Manage\OfferingItemController::class, 'update'])->name('classes.items.update');
            Route::delete('classes/{offering}/items/{item}', [Manage\OfferingItemController::class, 'destroy'])->name('classes.items.destroy');
        });

        Route::middleware(['auth', 'role:teacher,assistant,instructor', 'permission:students'])->group(function () {
            Route::get('students', [Manage\StudentController::class, 'index'])->name('students.index');
            Route::get('classes/{offering}/students', [Manage\ClassStudentsController::class, 'index'])->name('classes.students');
            Route::get('classes/{offering}/students/print', [Manage\ClassStudentsController::class, 'print'])->name('classes.students.print');
            Route::get('classes/{offering}/students/excel', [Manage\ClassStudentsController::class, 'export'])->middleware('throttle:20,1')->name('classes.students.excel');
            Route::get('students/{student}', [Manage\StudentController::class, 'show'])->name('students.show');
            Route::put('students/{student}', [Manage\StudentController::class, 'update'])->name('students.update');
            Route::post('students/{student}/enrol', [Manage\StudentAccessController::class, 'enrol'])->name('students.enrol');
            Route::put('enrolments/{enrolment}/fee', [Manage\StudentAccessController::class, 'fee'])->name('enrolments.fee');
            Route::put('enrolments/{enrolment}/status', [Manage\StudentAccessController::class, 'status'])->name('enrolments.status');
            Route::post('enrolments/{enrolment}/free', [Manage\StudentAccessController::class, 'free'])->name('enrolments.free');
            Route::delete('enrolments/{enrolment}/free/{period}', [Manage\StudentAccessController::class, 'removeFree'])->name('enrolments.free.remove');
            Route::post('enrolments/{enrolment}/override', [Manage\StudentAccessController::class, 'override'])->name('enrolments.override');
            Route::delete('enrolments/{enrolment}/override/{override}', [Manage\StudentAccessController::class, 'revoke'])->name('enrolments.override.revoke');
        });

        // Owner only
        Route::middleware(['auth', 'role:teacher'])->group(function () {
            Route::put('students/{student}/status', [Manage\StudentController::class, 'status'])->name('students.status');
            Route::post('students/{student}/reset-link', [Manage\StudentController::class, 'resetLink'])->name('students.reset-link');

            Route::get('settings', [Manage\SettingsController::class, 'edit'])->name('settings');
            Route::get('settings/look', [Manage\SettingsController::class, 'look'])->name('settings.look');
            Route::get('settings/banners/create', [Manage\BannerController::class, 'create'])->name('banners.create');
            Route::post('settings/banners', [Manage\BannerController::class, 'store'])->name('banners.store');
            Route::get('settings/banners/{banner}/edit', [Manage\BannerController::class, 'edit'])->name('banners.edit');
            Route::put('settings/banners/{banner}', [Manage\BannerController::class, 'update'])->name('banners.update');
            Route::delete('settings/banners/{banner}', [Manage\BannerController::class, 'destroy'])->name('banners.destroy');
            Route::put('settings/banners/{banner}/move', [Manage\BannerController::class, 'move'])->name('banners.move');
            Route::put('settings/banners/{banner}/toggle', [Manage\BannerController::class, 'toggle'])->name('banners.toggle');
            Route::get('settings/zoom', [Manage\SettingsController::class, 'zoom'])->name('settings.zoom.edit');
            Route::put('settings', [Manage\SettingsController::class, 'update'])->name('settings.update');
            Route::put('settings/zoom', [Manage\ZoomSettingsController::class, 'update'])->name('settings.zoom');
            Route::get('settings/teachers', [Manage\TeacherSettingsController::class, 'edit'])->name('settings.teachers');
            Route::put('settings/teachers', [Manage\TeacherSettingsController::class, 'update'])->name('settings.teachers.update');
            Route::get('settings/payments', [Manage\PaymentSettingsController::class, 'edit'])->name('settings.payments');
            Route::put('settings/payments', [Manage\PaymentSettingsController::class, 'update'])->name('settings.payments.update');
            Route::get('settings/billing', [Manage\BillingController::class, 'show'])->name('billing');
            Route::put('settings/billing/cycle', [Manage\BillingController::class, 'cycle'])->name('billing.cycle');
            Route::get('terms', [Manage\TermsController::class, 'show'])->name('terms');
            Route::post('terms', [Manage\TermsController::class, 'accept'])->name('terms.accept');
            Route::post('settings/zoom/test', [Manage\ZoomSettingsController::class, 'test'])->middleware('throttle:10,1')->name('settings.zoom.test');

            // Teachers (institutes) and assistants
            Route::get('staff/lookup', [Manage\StaffController::class, 'lookup'])->middleware('throttle:30,1')->name('staff.lookup');
            // Nexora (physical classes): connect, and bring its teachers online
            Route::put('settings/teachers/nexora', [Manage\NexoraController::class, 'save'])->name('nexora.save');
            Route::post('settings/teachers/nexora/test', [Manage\NexoraController::class, 'test'])->middleware('throttle:10,1')->name('nexora.test');
            Route::delete('settings/teachers/nexora', [Manage\NexoraController::class, 'disconnect'])->name('nexora.disconnect');
            Route::get('staff/nexora', [Manage\NexoraController::class, 'index'])->middleware('throttle:20,1')->name('nexora.index');
            Route::post('staff/nexora', [Manage\NexoraController::class, 'import'])->middleware('throttle:10,1')->name('nexora.import');
            Route::post('staff/nexora/update', [Manage\NexoraController::class, 'update'])->middleware('throttle:10,1')->name('nexora.update');
            Route::resource('staff', Manage\StaffController::class)->except(['show', 'destroy']);
            Route::post('staff/{staff}/invite', [Manage\StaffController::class, 'invite'])->name('staff.invite');
            Route::put('staff/{staff}/status', [Manage\StaffController::class, 'status'])->name('staff.status');
        });
    });

    // Public + student portal
    Route::get('/', Tenant\LandingController::class)->name('tenant.home');

    // Zoom event notifications (checked with the site's Zoom secret token)
    Route::post('zoom/webhook', Tenant\ZoomWebhookController::class)->middleware('throttle:120,1')->name('tenant.zoom.webhook');
    Route::get('classes/{offering:slug}', [Tenant\OfferingController::class, 'show'])->name('tenant.offerings.show');
    Route::get('teachers/{slug}', [Tenant\InstructorController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('tenant.teachers.show');
    Route::get('lessons/{lesson}', [Tenant\LessonController::class, 'show'])->name('tenant.lessons.show');

    Route::middleware('guest')->group(function () {
        Route::get('login', [Student\AuthController::class, 'create'])->name('student.login');
        Route::post('login', [Student\AuthController::class, 'store'])->name('student.login.store');
        Route::get('login/choose', [Student\AuthController::class, 'chooseForm'])->name('student.login.choose');
        Route::post('login/choose', [Student\AuthController::class, 'choose'])->name('student.login.choose.store');

        // Register: details -> code(s) -> account
        Route::get('register', [Student\RegisterController::class, 'create'])->name('student.register');
        Route::post('register', [Student\RegisterController::class, 'store'])->middleware('throttle:10,1')->name('student.register.store');
        Route::get('register/verify', [Student\RegisterController::class, 'verifyForm'])->name('student.register.verify');
        Route::post('register/verify', [Student\RegisterController::class, 'verify'])->middleware('throttle:20,1')->name('student.register.verify.store');
        Route::post('register/resend', [Student\RegisterController::class, 'resend'])->middleware('throttle:10,1')->name('student.register.resend');

        // A "set a new password" link made by the site owner
        Route::middleware('signed')->group(function () {
            Route::get('set-password/{user}/{fingerprint}', [Student\PasswordController::class, 'linkForm'])->name('student.password.link');
            Route::post('set-password/{user}/{fingerprint}', [Student\PasswordController::class, 'linkUpdate'])->name('student.password.link.update');
        });

        // Forgot password: mobile / email -> code -> new password
        Route::get('forgot-password', [Student\PasswordController::class, 'request'])->name('student.password.request');
        Route::post('forgot-password', [Student\PasswordController::class, 'send'])->middleware('throttle:10,1')->name('student.password.send');
        Route::get('reset-password', [Student\PasswordController::class, 'resetForm'])->name('student.password.reset');
        Route::post('reset-password', [Student\PasswordController::class, 'update'])->middleware('throttle:20,1')->name('student.password.update');
    });

    Route::middleware(['auth', 'role:student'])->group(function () {
        Route::post('logout', [Student\AuthController::class, 'destroy'])->name('student.logout');
        Route::get('dashboard', Student\DashboardController::class)->name('student.dashboard');
        Route::get('profile', [Student\ProfileController::class, 'show'])->name('student.profile');
        Route::put('profile', [Student\ProfileController::class, 'update'])->name('student.profile.update');
        Route::post('profile/contact', [Student\ProfileController::class, 'startChange'])->middleware('throttle:10,1')->name('student.profile.contact');
        Route::post('profile/contact/confirm', [Student\ProfileController::class, 'confirmChange'])->middleware('throttle:20,1')->name('student.profile.contact.confirm');
        Route::delete('profile/contact', [Student\ProfileController::class, 'cancelChange'])->name('student.profile.contact.cancel');
        Route::delete('profile/email', [Student\ProfileController::class, 'removeEmail'])->middleware('throttle:10,1')->name('student.profile.email.remove');
        Route::get('my-classes', [Student\ClassesController::class, 'index'])->name('student.classes');
        Route::get('live', [Student\LiveController::class, 'index'])->name('student.live');
        Route::get('live/{session}/join', [Student\LiveController::class, 'join'])->middleware('throttle:20,1')->name('student.live.join');
        Route::post('classes/{offering:slug}/enrol', [Student\EnrolmentController::class, 'store'])->name('student.enrol');
        Route::get('pay', [Student\PaymentController::class, 'create'])->name('student.pay');
        Route::post('pay', [Student\PaymentController::class, 'store'])->middleware('throttle:10,1')->name('student.pay.store');
        Route::get('payments', [Student\PaymentController::class, 'index'])->name('student.payments');
        Route::get('announcements', [Student\AnnouncementController::class, 'index'])->name('student.announcements');
        Route::get('announcements/{announcement}', [Student\AnnouncementController::class, 'show'])->name('student.announcements.show');
        Route::get('payments/{payment}/slip', [Student\PaymentController::class, 'slip'])->name('student.payments.slip');
        Route::get('payments/{payment}/receipt', [Student\PaymentController::class, 'receipt'])->name('student.payments.receipt');
    });
});

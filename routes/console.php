<?php

use App\Enums\Role;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('nexora:create-super-admin', function () {
    $name = text('Name', required: true);
    $email = text('Email', required: true, validate: fn (string $value) => Validator::make(
        ['email' => $value],
        ['email' => ['email']],
    )->fails() ? 'Enter a valid email.' : null);
    $secret = password('Password (min 8 characters)', required: true, validate: fn (string $value) => strlen($value) < 8 ? 'At least 8 characters.' : null);

    $exists = User::query()->whereNull('teacher_id')->where('email', $email)->exists();

    if ($exists) {
        $this->error('A platform user with this email already exists.');

        return 1;
    }

    User::create([
        'teacher_id' => null,
        'role' => Role::SuperAdmin,
        'name' => $name,
        'email' => $email,
        'password' => $secret,
    ]);

    $this->info("Super Admin {$email} created. Log in at ".route('admin.login'));

    return 0;
})->purpose('Create a NexoraLMS Super Admin');

// Old one-time codes (SMS / email) are deleted every night.
Schedule::command('model:prune', ['--model' => [VerificationCode::class]])->dailyAt('03:10');

// Trial / paid time -> grace -> locked, and reminders (Sri Lanka midnight + 10 min).
Schedule::command('billing:daily')->dailyAt('00:10')->timezone('Asia/Colombo')->withoutOverlapping();

// Class fee reminders on each site's reminder day (Settings -> Payments), in the morning.
Schedule::command('payments:remind-due')->dailyAt('09:00')->timezone('Asia/Colombo')->withoutOverlapping();

// Zoom meetings for class days in the next 14 days (sites with Zoom keys).
Schedule::command('zoom:prepare')->hourly()->withoutOverlapping();

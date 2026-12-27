<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class fee reminders: to students who have not paid a month, in the app
 * (bell) and by SMS. Sent by the office from a class's list, or by itself
 * on a day of the month (Settings -> Payments).
 *
 * Phone numbers are never stored here: the SMS goes to the student's
 * login mobile at the time of sending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);
            $table->boolean('in_app')->default(true);
            $table->boolean('sms')->default(false);
            $table->foreignId('announcement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete(); // null: sent by itself
            $table->timestamp('sent_at');

            $table->index(['offering_id', 'month', 'student_id']);
        });

        // Reminders reach students as announcements of their own, hidden from the staff list.
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('kind', 10)->default('news')->after('audience'); // news | reminder
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->string('remind_text', 300)->nullable()->after('admission_note');
            $table->boolean('auto_remind')->default(false)->after('remind_text');
            $table->unsignedTinyInteger('auto_remind_day')->nullable()->after('auto_remind');
            $table->boolean('auto_remind_sms')->default(false)->after('auto_remind_day');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['remind_text', 'auto_remind', 'auto_remind_day', 'auto_remind_sms']);
        });
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('fee_reminders');
    }
};

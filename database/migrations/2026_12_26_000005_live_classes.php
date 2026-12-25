<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live (Zoom) classes.
 *
 *  live_series      a repeating schedule: from / to date, weekdays, time
 *  live_sessions    one class day (from a series, or added on its own)
 *  live_attendances who joined, from the Join button
 *  lesson_students  who may watch a recording (lessons.visibility = selected)
 *
 * Zoom links and passcodes are stored encrypted. Times are stored in UTC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('weekdays');                 // 1 = Monday ... 7 = Sunday
            $table->time('start_time');               // Sri Lanka time
            $table->time('end_time');
            $table->string('title', 150)->nullable();
            $table->text('zoom_join_url')->nullable();
            $table->string('zoom_meeting_id', 30)->nullable();
            $table->text('zoom_passcode')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('live_series_id')->nullable()->constrained('live_series')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('title', 150)->nullable();
            $table->text('zoom_join_url')->nullable();
            $table->string('zoom_meeting_id', 30)->nullable();
            $table->text('zoom_passcode')->nullable();
            $table->boolean('edited_alone')->default(false); // changed one by one: a series edit leaves it
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamp('ended_at')->nullable();          // from Zoom, later
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->nullOnDelete(); // the recording
            $table->timestamps();

            $table->index(['teacher_id', 'starts_at']);
            $table->index(['offering_id', 'starts_at']);
        });

        Schema::create('live_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamp('first_joined_at');
            $table->timestamp('last_joined_at');
            $table->unsignedSmallInteger('joins')->default(1);
            $table->timestamps();

            $table->unique(['live_session_id', 'student_id']);
        });

        Schema::create('lesson_students', function (Blueprint $table) {
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->primary(['lesson_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_students');
        Schema::dropIfExists('live_attendances');
        Schema::dropIfExists('live_sessions');
        Schema::dropIfExists('live_series');
    }
};

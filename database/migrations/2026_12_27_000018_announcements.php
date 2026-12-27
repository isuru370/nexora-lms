<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Announcements to students: everyone on the site, some classes, or chosen
 * students. In the app only (bell, home, class page); SMS comes later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('audience', 10); // all | classes | students
            $table->string('title', 120);
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            // A button, like a banner's: none | class | page | url
            $table->string('link_type', 10)->default('none');
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->string('page', 20)->nullable();
            $table->string('url')->nullable();
            $table->string('button_text', 30)->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('publish_at');
            $table->date('expires_on')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'publish_at']);
        });

        Schema::create('announcement_offering', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'offering_id']);
        });

        Schema::create('announcement_student', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->primary(['announcement_id', 'student_id']);
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['announcement_id', 'student_id']);
            $table->index('student_id');
        });

        // Institute teachers may post to their classes from the start.
        DB::table('users')->where('role', Role::Instructor->value)->orderBy('id')->each(function ($user) {
            $permissions = json_decode($user->permissions ?? '[]', true) ?: [];
            $permissions['announcements'] = true;
            DB::table('users')->where('id', $user->id)->update(['permissions' => json_encode($permissions)]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcement_student');
        Schema::dropIfExists('announcement_offering');
        Schema::dropIfExists('announcements');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: institute sites.
 *
 *  teachers.kind         teacher (one teacher, as before) | institute (many teachers)
 *  users.*               profile of an institute teacher (photo, subjects, bio)
 *  offerings.instructor_id  which teacher of the institute runs the class
 *
 * The nexora_* columns stay empty until the Nexora connector is built; they
 * hold the matching id in the institute's Nexora system.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('kind', 20)->default('teacher')->after('slug')->index();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('photo_path')->nullable()->after('email');
            $table->string('subject_line', 150)->nullable()->after('photo_path');
            $table->string('bio', 300)->nullable()->after('subject_line');
            $table->unsignedBigInteger('nexora_teacher_id')->nullable()->after('permissions');
        });

        Schema::table('offerings', function (Blueprint $table) {
            $table->foreignId('instructor_id')->nullable()->after('teacher_id')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('nexora_class_id')->nullable()->after('sort');
            $table->index(['teacher_id', 'instructor_id']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('nexora_student_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('nexora_student_id');
        });

        Schema::table('offerings', function (Blueprint $table) {
            $table->dropIndex(['teacher_id', 'instructor_id']);
            $table->dropConstrainedForeignId('instructor_id');
            $table->dropColumn('nexora_class_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'subject_line', 'bio', 'nexora_teacher_id']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};

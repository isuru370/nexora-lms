<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 *  teachers.banner_*      a wide banner on every student's dashboard
 *  offering_fees          other fees of a class (e.g. Sibling discount);
 *                         amount 0 is a free card
 *  enrolments.offering_fee_id  the fee this student pays (null = the class fee)
 *
 * offerings.cover_path (the class picture) already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('banner_path')->nullable()->after('logo_path');
            $table->string('banner_link', 255)->nullable()->after('banner_path');
        });

        Schema::create('offering_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['offering_id', 'sort']);
        });

        Schema::table('enrolments', function (Blueprint $table) {
            $table->foreignId('offering_fee_id')->nullable()->after('offering_id')->constrained('offering_fees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enrolments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offering_fee_id');
        });

        Schema::dropIfExists('offering_fees');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['banner_path', 'banner_link']);
        });
    }
};

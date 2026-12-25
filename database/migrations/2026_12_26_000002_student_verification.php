<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student registration with verified mobile (OTP) and optional verified email.
 *
 * Brothers and sisters often register with one parent's mobile, so a mobile
 * (or email) may now belong to more than one student on a site. Panel users
 * (owner, teachers, assistants) are still kept unique per site by the forms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->index(['teacher_id', 'phone']);
            $table->index(['teacher_id', 'email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['teacher_id', 'phone']);
            $table->dropUnique(['teacher_id', 'email']);
        });

        // One-time codes sent by SMS or email. Only a hash of the code is kept.
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('channel', 10);       // sms | email
            $table->string('destination', 150);  // +9477... or email
            $table->string('purpose', 20);       // register | reset
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'channel', 'destination', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_codes');

        Schema::table('users', function (Blueprint $table) {
            $table->unique(['teacher_id', 'phone']);
            $table->unique(['teacher_id', 'email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['teacher_id', 'phone']);
            $table->dropIndex(['teacher_id', 'email']);
            $table->dropColumn('phone_verified_at');
        });
    }
};

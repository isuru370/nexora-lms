<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An institute's link to its Nexora (physical classes) system, to bring its
 * teachers online. The key is the same secret as NEXORA_LMS_KEY there,
 * kept encrypted. Physical classes and salaries stay in Nexora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('nexora_url')->nullable()->after('teacher_settings');
            $table->text('nexora_key')->nullable()->after('nexora_url');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('nexora_active')->nullable()->after('nexora_teacher_id'); // as Nexora said last time
            $table->timestamp('nexora_synced_at')->nullable()->after('nexora_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['nexora_active', 'nexora_synced_at']);
        });
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['nexora_url', 'nexora_key']);
        });
    }
};

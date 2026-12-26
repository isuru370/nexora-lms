<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How an institute's teachers use Zoom (teachers.zoom_mode):
 *  shared  one Zoom account, every meeting on it
 *  users   one Zoom account, a Zoom user for each teacher (users.zoom_email)
 *  own     each teacher's own Zoom account (users.zoom_* keys, encrypted)
 *
 * live_sessions.zoom_user_id: whose keys made the meeting (null = the
 * site's), so it is changed and deleted on the same account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('zoom_mode', 10)->default('users')->after('zoom_checked_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('zoom_account_id')->nullable()->after('zoom_email');
            $table->text('zoom_client_id')->nullable()->after('zoom_account_id');
            $table->text('zoom_client_secret')->nullable()->after('zoom_client_id');
            $table->text('zoom_webhook_secret')->nullable()->after('zoom_client_secret');
            $table->timestamp('zoom_checked_at')->nullable()->after('zoom_webhook_secret');
        });

        Schema::table('live_sessions', function (Blueprint $table) {
            $table->foreignId('zoom_user_id')->nullable()->after('zoom_managed')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zoom_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret', 'zoom_checked_at']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('zoom_mode');
        });
    }
};

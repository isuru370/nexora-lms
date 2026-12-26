<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zoom meetings made through the Zoom API.
 *
 *  teachers.zoom_*        the site's Server-to-Server OAuth keys (encrypted)
 *  users.zoom_email       the Zoom user a teacher's meetings are made for
 *  live_sessions.zoom_*   whether NexoraLMS made the meeting, and how the
 *                         last change to Zoom went
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->text('zoom_account_id')->nullable();
            $table->text('zoom_client_id')->nullable();
            $table->text('zoom_client_secret')->nullable();
            $table->text('zoom_webhook_secret')->nullable();
            $table->timestamp('zoom_checked_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('zoom_email', 150)->nullable()->after('email');
        });

        Schema::table('live_sessions', function (Blueprint $table) {
            $table->boolean('zoom_managed')->default(false)->after('zoom_passcode');
            $table->string('zoom_sync', 10)->nullable()->after('zoom_managed'); // ok | failed
            $table->string('zoom_error', 255)->nullable()->after('zoom_sync');
            $table->index('zoom_meeting_id');
        });
    }

    public function down(): void
    {
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->dropIndex(['zoom_meeting_id']);
            $table->dropColumn(['zoom_managed', 'zoom_sync', 'zoom_error']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('zoom_email');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['zoom_account_id', 'zoom_client_id', 'zoom_client_secret', 'zoom_webhook_secret', 'zoom_checked_at']);
        });
    }
};

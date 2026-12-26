<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * An institute teacher's public page (/teachers/<profile_slug>): a banner,
 * qualifications, a longer "About", YouTube / Facebook links, and whether
 * the page shows on the site at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('profile_slug', 80)->nullable()->after('bio');
            $table->string('cover_path')->nullable()->after('profile_slug');
            $table->string('qualifications', 200)->nullable()->after('cover_path');
            $table->text('about')->nullable()->after('qualifications');
            $table->string('youtube_url', 255)->nullable()->after('about');
            $table->string('facebook_url', 255)->nullable()->after('youtube_url');
            $table->boolean('show_on_site')->default(true)->after('facebook_url');

            $table->unique(['teacher_id', 'profile_slug']);
        });

        // Existing institute teachers get their page address.
        DB::table('users')->where('role', 'instructor')->orderBy('id')->get(['id', 'teacher_id', 'name'])
            ->each(function ($user) {
                $base = Str::slug($user->name) ?: 'teacher';
                $slug = $base;
                $n = 2;
                while (DB::table('users')->where('teacher_id', $user->teacher_id)->where('profile_slug', $slug)->exists()) {
                    $slug = $base.'-'.$n++;
                }
                DB::table('users')->where('id', $user->id)->update(['profile_slug' => $slug]);
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['teacher_id', 'profile_slug']);
            $table->dropColumn(['profile_slug', 'cover_path', 'qualifications', 'about', 'youtube_url', 'facebook_url', 'show_on_site']);
        });
    }
};

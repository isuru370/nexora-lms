<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Up to 5 banners per site, shown as a slider on every student's home page.
 * Each can go somewhere when tapped (link_type):
 *   none | class (offering_id) | page (live, my-classes, all-classes, whatsapp) | url
 * and can carry a button (button_text), and show only between two dates.
 *
 * The one banner a site had (teachers.banner_path / banner_link) becomes its first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->string('image_path');
            $table->string('link_type', 10)->default('none');
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->string('page', 20)->nullable();
            $table->string('url', 255)->nullable();
            $table->string('button_text', 30)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['teacher_id', 'is_active', 'sort']);
        });

        DB::table('teachers')->whereNotNull('banner_path')->orderBy('id')->each(function ($site) {
            DB::table('banners')->insert([
                'teacher_id' => $site->id,
                'image_path' => $site->banner_path,
                'link_type' => $site->banner_link ? 'url' : 'none',
                'url' => $site->banner_link,
                'is_active' => true,
                'sort' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['banner_path', 'banner_link']);
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('banner_path')->nullable();
            $table->string('banner_link', 255)->nullable();
        });

        DB::table('banners')->orderBy('sort')->get()->groupBy('teacher_id')->each(function ($banners, $siteId) {
            $first = $banners->first();
            DB::table('teachers')->where('id', $siteId)->update(['banner_path' => $first->image_path, 'banner_link' => $first->link_type === 'url' ? $first->url : null]);
        });

        Schema::dropIfExists('banners');
    }
};

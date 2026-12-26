<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * teachers.sidebar_color: the second theme colour (menu, login panel,
 * hero); brand_color stays the main colour. "Powered by NexoraLMS" is
 * hidden unless teachers.features.powered_by is on (Super Admin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('sidebar_color', 7)->nullable()->after('brand_color');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('sidebar_color');
        });
    }
};

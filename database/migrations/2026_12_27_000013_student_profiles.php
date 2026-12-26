<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's profile. NIC and address are stored encrypted. The photo is
 * users.photo_path. Who sees what: see Student / User::seesStudentContacts().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable()->after('grade');
            $table->text('nic')->nullable()->after('date_of_birth');
            $table->text('address')->nullable()->after('nic');
            $table->string('whatsapp', 20)->nullable()->after('district');
            $table->string('guardian_name', 100)->nullable()->after('whatsapp');
            $table->string('guardian_relation', 20)->nullable()->after('guardian_name');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['date_of_birth', 'nic', 'address', 'whatsapp', 'guardian_name', 'guardian_relation']);
        });
    }
};

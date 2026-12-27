<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student pays a class fee: a bank slip they upload (checked by staff)
 * or cash staff take. Approving it marks its months paid (payment_periods
 * with source "payment"). Slips live on the private disk, never public.
 *
 * teachers.bank_accounts: up to 2 accounts students pay into.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10); // slip | cash
            $table->json('months'); // ["2027-01", "2027-02"]
            $table->decimal('amount', 10, 2);
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->string('slip_path')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('bank_ref', 60)->nullable();
            $table->string('reject_reason', 200)->nullable();
            $table->string('receipt_no', 20)->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'status', 'created_at']);
            $table->index(['enrolment_id', 'status']);
            $table->unique(['teacher_id', 'receipt_no']);
        });

        Schema::table('payment_periods', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->nullOnDelete();
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->json('bank_accounts')->nullable()->after('whatsapp');
            $table->string('payment_note', 300)->nullable()->after('bank_accounts');
        });
    }

    public function down(): void
    {
        Schema::table('payment_periods', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
        });
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['bank_accounts', 'payment_note']);
        });
        Schema::dropIfExists('payments');
    }
};

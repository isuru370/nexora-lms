<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One slip can pay several classes: payments is the slip (student, total,
 * file, status, receipt), payment_lines its classes (months, amount).
 * Existing payments become one line each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrolment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->json('months');
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->index(['enrolment_id', 'payment_id']);
            $table->index(['offering_id', 'payment_id']);
        });

        DB::table('payments')->orderBy('id')->each(function ($p) {
            DB::table('payment_lines')->insert([
                'teacher_id' => $p->teacher_id, 'payment_id' => $p->id, 'enrolment_id' => $p->enrolment_id,
                'offering_id' => $p->offering_id, 'months' => $p->months, 'amount' => $p->amount,
                'created_at' => $p->created_at, 'updated_at' => $p->updated_at,
            ]);
        });

        Schema::table('payments', function (Blueprint $table) {
            // MariaDB: the foreign keys go first, then the index they used.
            $table->index(['student_id', 'status']);
            $table->dropForeign(['enrolment_id']);
            $table->dropForeign(['offering_id']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['enrolment_id', 'status']);
            $table->dropColumn(['enrolment_id', 'offering_id', 'months']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('enrolment_id')->nullable()->after('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->nullable()->after('student_id')->constrained()->cascadeOnDelete();
            $table->json('months')->nullable()->after('method');
            $table->index(['enrolment_id', 'status']);
        });
        if (! Schema::hasIndex('payments', 'payments_student_id_index')) {
            Schema::table('payments', function (Blueprint $table) {
                // MariaDB: the student foreign key needs an index of its own first.
                $table->index('student_id');
            });
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['student_id', 'status']);
        });

        // Back to one class per payment: the first line.
        DB::table('payment_lines')->orderBy('id')->get()->groupBy('payment_id')->each(function ($lines, $paymentId) {
            $first = $lines->first();
            DB::table('payments')->where('id', $paymentId)->update([
                'enrolment_id' => $first->enrolment_id, 'offering_id' => $first->offering_id, 'months' => $first->months,
            ]);
        });

        Schema::dropIfExists('payment_lines');
    }
};

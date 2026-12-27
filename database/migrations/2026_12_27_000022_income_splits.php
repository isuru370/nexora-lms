<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every receipt line split between the institute and the class's teacher,
 * written when the receipt is made, with the % of that moment (a later
 * change of the class's % does not change past money).
 *
 *   class fees and class extras: teacher % / institute %
 *   admission and other income: all to the institute
 *
 * Teacher payouts become one per teacher and month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_line_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('month', 7); // the month the money came in
            $table->decimal('amount', 10, 2);
            $table->decimal('teacher_pct', 5, 2)->default(0);
            $table->decimal('teacher_amount', 10, 2)->default(0);
            $table->decimal('institute_amount', 10, 2);
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'month']);
            $table->index(['instructor_id', 'month']);
        });

        // Payouts: one per teacher and month (marks made per class before are dropped).
        Schema::dropIfExists('teacher_payouts');
        Schema::create('teacher_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7);
            $table->decimal('amount', 10, 2);
            $table->string('note', 200)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['instructor_id', 'month']);
        });

        // Splits for receipts made before, with each class's % now.
        $classes = DB::table('offerings')->get(['id', 'instructor_id', 'teacher_share'])->keyBy('id');
        DB::table('receipts')->orderBy('id')->get()->each(function ($r) use ($classes) {
            $month = CarbonImmutable::parse($r->issued_at, 'UTC')->setTimezone(config('nexora.display_timezone'))->format('Y-m');
            DB::table('payment_lines')->where('payment_id', $r->payment_id)->get()->each(function ($l) use ($r, $month, $classes) {
                $class = $l->offering_id ? $classes->get($l->offering_id) : null;
                $pct = in_array($l->kind, ['class_fee', 'item'], true) && $class?->instructor_id ? (float) ($class->teacher_share ?? 0) : 0.0;
                $teacher = round((float) $l->amount * $pct / 100, 2);
                DB::table('income_splits')->insert([
                    'teacher_id' => $r->teacher_id, 'receipt_id' => $r->id, 'payment_line_id' => $l->id, 'kind' => $l->kind,
                    'offering_id' => $l->offering_id, 'instructor_id' => $pct > 0 ? $class->instructor_id : null, 'month' => $month,
                    'amount' => $l->amount, 'teacher_pct' => $pct, 'teacher_amount' => $teacher, 'institute_amount' => round((float) $l->amount - $teacher, 2),
                    'voided_at' => $r->voided_at, 'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_payouts');
        Schema::create('teacher_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('month', 7);
            $table->decimal('amount', 10, 2);
            $table->string('note', 200)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['offering_id', 'month']);
        });
        Schema::dropIfExists('income_splits');
    }
};

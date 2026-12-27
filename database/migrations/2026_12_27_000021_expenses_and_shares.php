<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money out and profit.
 *
 * expenses: a month's spending; together they cannot be more than that
 * month's income less the teachers' shares. Voided, never deleted.
 * offerings.teacher_share: an institute teacher's % of the class fees.
 * teacher_payouts: "the teacher's share for this class and month was paid".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('offering_id')->nullable()->constrained()->nullOnDelete();
            $table->date('spent_on');
            $table->char('month', 7); // the month it counts in
            $table->decimal('amount', 10, 2);
            $table->string('method', 10); // cash | bank
            $table->string('note', 200)->nullable();
            $table->string('bill_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'month']);
        });

        Schema::table('offerings', function (Blueprint $table) {
            $table->decimal('teacher_share', 5, 2)->nullable()->after('fee'); // % of class fees
        });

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

        // A few categories for every site.
        DB::table('teachers')->pluck('id')->each(fn ($siteId) => DB::table('expense_categories')->insert(collect(['Zoom', 'Ads', 'Rent', 'Electricity', 'Printing', 'Other'])
            ->values()->map(fn ($name, $i) => ['teacher_id' => $siteId, 'name' => $name, 'sort' => $i, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()])->all()));
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_payouts');
        Schema::table('offerings', function (Blueprint $table) {
            $table->dropColumn('teacher_share');
        });
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
    }
};

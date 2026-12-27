<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every payment gets a receipt (REC-00001, per site), one numbering for
 * class fees, admission, class extras (seminar, tute, paper) and other
 * income. A receipt is voided, never deleted.
 *
 * payment_lines.kind: class_fee | admission | item | income
 */
return new class extends Migration
{
    public function up(): void
    {
        // Admission: once per student (Settings -> Payments).
        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('admission_on')->default(false)->after('payment_note');
            $table->decimal('admission_fee', 10, 2)->nullable()->after('admission_on');
            $table->string('admission_note', 200)->nullable()->after('admission_fee');
        });
        Schema::table('students', function (Blueprint $table) {
            $table->string('admission', 10)->nullable(); // null: not asked | due | paid | waived
            $table->string('admission_note', 200)->nullable();
        });

        // Class extras: each is paid once per student.
        Schema::create('offering_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offering_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->decimal('amount', 10, 2);
            $table->boolean('online')->default(true);
            $table->date('show_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['offering_id', 'is_active']);
        });

        // Other income, taken at the office.
        Schema::create('income_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->decimal('default_amount', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('payment_lines', function (Blueprint $table) {
            $table->string('kind', 10)->default('class_fee')->after('payment_id');
            $table->foreignId('offering_item_id')->nullable()->after('offering_id')->constrained()->nullOnDelete();
            $table->foreignId('income_type_id')->nullable()->after('offering_item_id')->constrained()->nullOnDelete();
            $table->string('label', 120)->nullable()->after('income_type_id');
        });
        Schema::table('payment_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('enrolment_id')->nullable()->change();
            $table->unsignedBigInteger('offering_id')->nullable()->change();
            $table->json('months')->nullable()->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')->nullable()->change();
            $table->string('payer_name', 100)->nullable()->after('student_id');
            $table->string('note', 200)->nullable()->after('bank_ref');
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('receipt_no', 20);
            $table->foreignId('payment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('method', 10);
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['teacher_id', 'number']);
            $table->index(['teacher_id', 'issued_at']);
        });

        // Receipts for payments already approved, numbered again as REC-00001…
        DB::table('payments')->where('status', 'approved')->orderBy('teacher_id')->orderBy('reviewed_at')->orderBy('id')->get()
            ->groupBy('teacher_id')->each(function ($payments, $siteId) {
                foreach ($payments->values() as $i => $p) {
                    $no = sprintf('REC-%05d', $i + 1);
                    DB::table('receipts')->insert([
                        'teacher_id' => $siteId, 'number' => $i + 1, 'receipt_no' => $no, 'payment_id' => $p->id,
                        'student_id' => $p->student_id, 'amount' => $p->amount, 'method' => $p->method,
                        'issued_at' => $p->reviewed_at ?? $p->created_at, 'issued_by' => $p->reviewed_by,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    DB::table('payments')->where('id', $p->id)->update(['receipt_no' => $no]);
                }
            });

        // Default kinds of other income for every site.
        DB::table('teachers')->pluck('id')->each(fn ($siteId) => DB::table('income_types')->insert(collect([
            'ID card', 'Certificate', 'Donation', 'Other',
        ])->values()->map(fn ($name, $i) => ['teacher_id' => $siteId, 'name' => $name, 'sort' => $i, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()])->all()));
    }

    public function down(): void
    {
        // Old numbers back, from the receipts.
        DB::table('receipts')->orderBy('id')->get()->each(fn ($r) => DB::table('payments')->where('id', $r->payment_id)
            ->update(['receipt_no' => sprintf('R-%06d', $r->number)]));
        Schema::dropIfExists('receipts');

        // Lines that are not class fees go, with payments left without lines.
        DB::table('payment_lines')->where('kind', '!=', 'class_fee')->delete();
        DB::table('payments')->whereNotIn('id', DB::table('payment_lines')->select('payment_id'))->delete();

        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['payer_name', 'note']);
        });
        Schema::table('payment_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offering_item_id');
            $table->dropConstrainedForeignId('income_type_id');
            $table->dropColumn(['kind', 'label']);
        });
        Schema::dropIfExists('income_types');
        Schema::dropIfExists('offering_items');
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['admission', 'admission_note']);
        });
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['admission_on', 'admission_fee', 'admission_note']);
        });
    }
};

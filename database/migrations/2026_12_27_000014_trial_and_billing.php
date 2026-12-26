<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trial -> Grace -> Locked, paying, invoices and agreeing to the terms.
 *
 *  platform_settings  key / JSON value: pricing tiers, yearly discount,
 *                     trial and grace days, bank details, terms (text + version)
 *  teachers.*         paid_until, grace_ends_on, billing cycle, a site's own
 *                     price or discount, a manual block, the terms it agreed to
 *  invoices           one bill per period (not tenant-scoped: the platform's)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->date('paid_until')->nullable()->after('trial_ends_on');
            $table->date('grace_ends_on')->nullable()->after('paid_until');
            $table->string('billing_cycle', 10)->default('monthly')->after('grace_ends_on');
            $table->decimal('price_override', 10, 2)->nullable()->after('billing_cycle');
            $table->unsignedTinyInteger('discount_percent')->nullable()->after('price_override');
            $table->date('discount_until')->nullable()->after('discount_percent');
            $table->string('blocked_reason', 200)->nullable()->after('discount_until');
            $table->timestamp('locked_at')->nullable()->after('blocked_reason');
            $table->string('billing_notice', 40)->nullable()->after('locked_at'); // last reminder sent
            $table->unsignedInteger('terms_version')->nullable()->after('billing_notice');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_version');
            $table->foreignId('terms_accepted_by')->nullable()->after('terms_accepted_at')->constrained('users')->nullOnDelete();
            $table->string('terms_accepted_ip', 45)->nullable()->after('terms_accepted_by');
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('cycle', 10);
            $table->unsignedInteger('students_count');
            $table->string('tier_label', 40);
            $table->decimal('base_amount', 10, 2);
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->decimal('amount', 10, 2);
            $table->string('status', 10)->default('unpaid'); // unpaid | paid | void
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_ref', 100)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['teacher_id', 'status']);
        });

        DB::table('platform_settings')->insert([
            ['key' => 'pricing', 'value' => json_encode([
                'tiers' => [
                    ['from' => 1, 'price' => 2900],
                    ['from' => 100, 'price' => 4900],
                    ['from' => 500, 'price' => 6900],
                    ['from' => 1000, 'price' => 9900],
                ],
                'yearly_discount' => 10,
                'trial_days' => 14,
                'grace_days' => 7,
                'bank_details' => '',
            ]), 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terms_accepted_by');
            $table->dropColumn(['paid_until', 'grace_ends_on', 'billing_cycle', 'price_override', 'discount_percent', 'discount_until',
                'blocked_reason', 'locked_at', 'billing_notice', 'terms_version', 'terms_accepted_at', 'terms_accepted_ip']);
        });

        Schema::dropIfExists('platform_settings');
    }
};

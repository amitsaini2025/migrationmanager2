<?php

namespace Tests\Unit;

use App\Support\MonthlyBranchEarningsReport;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MonthlyBranchEarningsReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-23 10:00:00', 'Australia/Melbourne'));
        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
        ]);
        DB::table('admins')->insert([
            ['id' => 1, 'first_name' => 'Mel', 'last_name' => 'Client'],
            ['id' => 2, 'first_name' => 'No', 'last_name' => 'Office'],
        ]);
        DB::table('client_matters')->insert([
            ['id' => 10, 'client_id' => 1, 'office_id' => 6, 'client_unique_matter_no' => 'MEL_1'],
            ['id' => 11, 'client_id' => 2, 'office_id' => null, 'client_unique_matter_no' => 'NONE_1'],
        ]);
        $receipt = function (array $overrides): array {
            return array_merge([
                'id' => 0,
                'client_id' => 1,
                'client_matter_id' => 10,
                'receipt_id' => null,
                'receipt_type' => 1,
                'trans_date' => '15/11/2026',
                'withdraw_amount' => 0,
                'deposit_amount' => 0,
                'gst_included' => null,
                'save_type' => 'final',
                'void_invoice' => 0,
                'void_fee_transfer' => 0,
                'client_fund_ledger_type' => null,
            ], $overrides);
        };

        DB::table('account_client_receipts')->insert([
            $receipt(['id' => 1, 'receipt_type' => 3, 'trans_date' => '15/11/2026', 'withdraw_amount' => 110, 'gst_included' => 'Yes']),
            $receipt(['id' => 2, 'receipt_type' => 1, 'trans_date' => '16/11/2026', 'withdraw_amount' => 50, 'gst_included' => 'No', 'client_fund_ledger_type' => 'Fee Transfer']),
            $receipt(['id' => 3, 'client_id' => 2, 'client_matter_id' => 11, 'receipt_type' => 1, 'trans_date' => '17/11/2026', 'deposit_amount' => 80, 'client_fund_ledger_type' => 'Deposit']),
            $receipt(['id' => 4, 'receipt_type' => 3, 'trans_date' => '15/10/2026', 'withdraw_amount' => 999, 'gst_included' => 'Yes']),
            $receipt(['id' => 5, 'receipt_id' => 50, 'receipt_type' => 3, 'trans_date' => '18/11/2026', 'withdraw_amount' => 220, 'gst_included' => 'Yes']),
            $receipt(['id' => 6, 'receipt_id' => 60, 'receipt_type' => 3, 'trans_date' => '19/11/2026', 'withdraw_amount' => 500, 'gst_included' => 'Yes', 'save_type' => 'draft']),
            $receipt(['id' => 7, 'receipt_id' => 70, 'receipt_type' => 2, 'trans_date' => '20/11/2026', 'deposit_amount' => 75]),
            $receipt(['id' => 8, 'receipt_id' => 80, 'receipt_type' => 1, 'trans_date' => '16/05/25', 'deposit_amount' => 25, 'client_fund_ledger_type' => 'Deposit']),
            $receipt(['id' => 9, 'receipt_id' => 90, 'receipt_type' => 1, 'trans_date' => '26.08.2026', 'deposit_amount' => 15, 'client_fund_ledger_type' => 'Deposit']),
        ]);

        DB::table('account_all_invoice_receipts')->insert([
            ['receipt_id' => 50, 'receipt_type' => 3, 'withdraw_amount' => 110, 'gst_included' => 'Yes', 'payment_type' => 'Professional Fee'],
            ['receipt_id' => 50, 'receipt_type' => 3, 'withdraw_amount' => 110, 'gst_included' => 'No', 'payment_type' => 'Department Charges'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function default_period_is_the_previous_melbourne_month(): void
    {
        $period = (new MonthlyBranchEarningsReport)->resolvePeriod(null);

        $this->assertSame('2026-11', $period['month']);
        $this->assertSame('November 2026', $period['label']);
    }

    #[Test]
    public function money_follows_the_matter_office_and_keeps_a_no_office_row(): void
    {
        $summary = (new MonthlyBranchEarningsReport)->summary('2026-11');
        $melbourne = $summary['rows']->firstWhere('key', '6');
        $adelaide = $summary['rows']->firstWhere('key', '7');
        $none = $summary['rows']->firstWhere('key', 'none');

        $this->assertSame(330.0, $melbourne['invoiced']);
        $this->assertSame(50.0, $melbourne['fees_collected']);
        $this->assertSame(75.0, $melbourne['office_receipts']);
        $this->assertSame(20.0, $melbourne['gst']);
        $this->assertSame(0.0, $adelaide['invoiced']);
        $this->assertSame(80.0, $none['deposits']);
        $this->assertSame('26.08.2026', $summary['dates_to_correct']->first()['date']);
    }

    #[Test]
    public function two_digit_years_are_read_as_full_years(): void
    {
        $summary = (new MonthlyBranchEarningsReport)->summary('2025-05');
        $melbourne = $summary['rows']->firstWhere('key', '6');

        $this->assertSame(25.0, $melbourne['deposits']);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->string('client_unique_matter_no')->nullable();
        });
        Schema::create('account_client_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('client_matter_id')->nullable();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedInteger('receipt_type')->nullable();
            $table->string('save_type')->nullable();
            $table->string('client_fund_ledger_type')->nullable();
            $table->string('trans_date')->nullable();
            $table->string('trans_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('deposit_amount', 10, 2)->nullable();
            $table->decimal('withdraw_amount', 10, 2)->nullable();
            $table->string('gst_included')->nullable();
            $table->unsignedInteger('void_invoice')->nullable();
            $table->unsignedInteger('void_fee_transfer')->nullable();
            $table->timestamps();
        });
        Schema::create('account_all_invoice_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id')->nullable();
            $table->unsignedInteger('receipt_type')->nullable();
            $table->decimal('withdraw_amount', 10, 2)->nullable();
            $table->string('gst_included')->nullable();
            $table->string('payment_type')->nullable();
        });
    }
}

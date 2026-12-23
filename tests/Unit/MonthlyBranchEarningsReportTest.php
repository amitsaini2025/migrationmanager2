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
        DB::table('account_client_receipts')->insert([
            [
                'id' => 1,
                'client_id' => 1,
                'client_matter_id' => 10,
                'receipt_type' => 3,
                'trans_date' => '15/11/2026',
                'withdraw_amount' => 110,
                'deposit_amount' => 0,
                'gst_included' => 'Yes',
                'void_invoice' => 0,
                'void_fee_transfer' => 0,
                'client_fund_ledger_type' => null,
            ],
            [
                'id' => 2,
                'client_id' => 1,
                'client_matter_id' => 10,
                'receipt_type' => 1,
                'trans_date' => '16/11/2026',
                'withdraw_amount' => 50,
                'deposit_amount' => 0,
                'gst_included' => 'No',
                'void_invoice' => 0,
                'void_fee_transfer' => 0,
                'client_fund_ledger_type' => 'Fee Transfer',
            ],
            [
                'id' => 3,
                'client_id' => 2,
                'client_matter_id' => 11,
                'receipt_type' => 1,
                'trans_date' => '17/11/2026',
                'withdraw_amount' => 0,
                'deposit_amount' => 80,
                'gst_included' => null,
                'void_invoice' => 0,
                'void_fee_transfer' => 0,
                'client_fund_ledger_type' => 'Deposit',
            ],
            [
                'id' => 4,
                'client_id' => 1,
                'client_matter_id' => 10,
                'receipt_type' => 3,
                'trans_date' => '15/10/2026',
                'withdraw_amount' => 999,
                'deposit_amount' => 0,
                'gst_included' => 'Yes',
                'void_invoice' => 0,
                'void_fee_transfer' => 0,
                'client_fund_ledger_type' => null,
            ],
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

        $this->assertSame(110.0, $melbourne['invoiced']);
        $this->assertSame(50.0, $melbourne['fees_collected']);
        $this->assertSame(10.0, $melbourne['gst']);
        $this->assertSame(0.0, $adelaide['invoiced']);
        $this->assertSame(80.0, $none['deposits']);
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
            $table->unsignedInteger('receipt_type')->nullable();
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
    }
}

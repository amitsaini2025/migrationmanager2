<?php

namespace Tests\Unit;

use App\Models\AccountClientReceipt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientReceiptListVoidFilterTest extends TestCase
{
    #[Test]
    public function client_receipt_list_hides_voided_fee_transfers_and_keeps_other_rows(): void
    {
        $this->createReceiptSchema();

        DB::table('account_client_receipts')->insert([
            [
                'client_id' => 1,
                'receipt_type' => 1,
                'trans_no' => 'DEP-1',
                'client_fund_ledger_type' => 'Deposit',
                'void_fee_transfer' => 0,
            ],
            [
                'client_id' => 1,
                'receipt_type' => 1,
                'trans_no' => 'FEE-11173',
                'client_fund_ledger_type' => 'Fee Transfer',
                'void_fee_transfer' => null,
            ],
            [
                'client_id' => 1,
                'receipt_type' => 1,
                'trans_no' => 'FEE-11166',
                'client_fund_ledger_type' => 'Fee Transfer',
                'void_fee_transfer' => 1,
            ],
            [
                'client_id' => 1,
                'receipt_type' => 2,
                'trans_no' => 'OFF-1',
                'client_fund_ledger_type' => 'Receipt',
                'void_fee_transfer' => 0,
            ],
        ]);

        $listed = AccountClientReceipt::query()
            ->where('receipt_type', 1)
            ->excludingVoidedFeeTransfers()
            ->orderBy('id')
            ->pluck('trans_no')
            ->all();

        Assert::assertSame(['DEP-1', 'FEE-11173'], $listed);

        $officeListed = AccountClientReceipt::query()
            ->where('receipt_type', 2)
            ->pluck('trans_no')
            ->all();

        Assert::assertSame(['OFF-1'], $officeListed);
    }

    #[Test]
    public function only_the_client_receipt_list_uses_the_void_exclusion(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/CRM/ClientAccountsController.php'));
        $accountTab = file_get_contents(app_path('Support/ClientDetailAccountTab.php'));

        Assert::assertNotFalse($controller);
        Assert::assertNotFalse($accountTab);
        Assert::assertMatchesRegularExpression(
            '/function clientreceiptlist\(Request \$request\).*?excludingVoidedFeeTransfers\(\)/s',
            $controller
        );
        Assert::assertDoesNotMatchRegularExpression(
            '/function officereceiptlist\(Request \$request\).*?excludingVoidedFeeTransfers\(\)/s',
            $controller
        );
        Assert::assertDoesNotMatchRegularExpression(
            '/function journalreceiptlist\(Request \$request\).*?excludingVoidedFeeTransfers\(\)/s',
            $controller
        );
        Assert::assertStringNotContainsString('excludingVoidedFeeTransfers', $accountTab);
    }

    private function createReceiptSchema(): void
    {
        $schema = $this->app->make('db')->connection()->getSchemaBuilder();

        if ($schema->hasTable('account_client_receipts')) {
            return;
        }

        $schema->create('account_client_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('receipt_type')->nullable();
            $table->string('trans_no')->nullable();
            $table->string('client_fund_ledger_type')->nullable();
            $table->unsignedInteger('void_fee_transfer')->nullable();
        });
    }
}

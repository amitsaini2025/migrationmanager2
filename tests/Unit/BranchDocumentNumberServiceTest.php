<?php

namespace Tests\Unit;

use App\Services\BranchDocumentNumberService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchDocumentNumberServiceTest extends TestCase
{
    private BranchDocumentNumberService $numbers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        $this->numbers = new BranchDocumentNumberService;

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 1, 'office_id' => 6],
            ['id' => 2, 'office_id' => 7],
            ['id' => 3, 'office_id' => 10],
            ['id' => 4, 'office_id' => null],
        ]);
    }

    #[Test]
    public function each_branch_gets_its_own_invoice_sequence(): void
    {
        $this->assertSame('MEL-INV-0001', $this->numbers->nextInvoiceNumber(1));
        $this->assertSame('MEL-INV-0002', $this->numbers->nextInvoiceNumber(1));
        $this->assertSame('ADL-INV-0001', $this->numbers->nextInvoiceNumber(2));
        $this->assertSame('SYD-INV-0001', $this->numbers->nextInvoiceNumber(3));
        $this->assertSame('ADL-INV-0002', $this->numbers->nextInvoiceNumber(2));
    }

    #[Test]
    public function receipts_and_client_fund_numbers_are_also_per_branch(): void
    {
        $this->assertSame('MEL-REC-0001', $this->numbers->nextOfficeReceiptNumber(1));
        $this->assertSame('ADL-REC-0001', $this->numbers->nextOfficeReceiptNumber(2));
        $this->assertSame('SYD-FEE-0001', $this->numbers->nextClientFundNumber('Fee Transfer', 3));
        $this->assertSame('MEL-CFL-0001', $this->numbers->nextClientFundNumber('Deposit', 1));
        $this->assertSame('ADL-REF-0001', $this->numbers->nextClientFundNumber('Refund', 2));
        $this->assertSame('SYD-DIS-0001', $this->numbers->nextClientFundNumber('Disbursement', 3));
    }

    #[Test]
    public function peek_does_not_consume_the_next_invoice_number(): void
    {
        $this->assertSame('MEL-INV-0001', $this->numbers->peekInvoiceNumber(1));
        $this->assertSame('MEL-INV-0001', $this->numbers->peekInvoiceNumber(1));
        $this->assertSame('MEL-INV-0001', $this->numbers->nextInvoiceNumber(1));
        $this->assertSame('MEL-INV-0002', $this->numbers->peekInvoiceNumber(1));
    }

    #[Test]
    public function undefined_matter_office_defaults_to_melbourne(): void
    {
        $this->assertSame('MEL-INV-0001', $this->numbers->nextInvoiceNumber(4));
        $this->assertSame('MEL-INV-0002', $this->numbers->nextInvoiceNumber(null));
    }

    #[Test]
    public function existing_prefixed_numbers_raise_the_branch_counter(): void
    {
        DB::table('account_client_receipts')->insert([
            'receipt_type' => 3,
            'invoice_no' => 'MEL-INV-0005',
            'trans_no' => 'MEL-INV-0005',
        ]);

        $this->assertSame('MEL-INV-0006', $this->numbers->nextInvoiceNumber(1));
        $this->assertSame('ADL-INV-0001', $this->numbers->nextInvoiceNumber(2));
    }

    #[Test]
    public function old_and_new_invoice_number_formats_are_accepted(): void
    {
        $this->assertTrue($this->numbers->isValidInvoiceNumber('INV-13609'));
        $this->assertTrue($this->numbers->isValidInvoiceNumber('MEL-INV-0001'));
        $this->assertTrue($this->numbers->isValidInvoiceNumber('ADL-INV-12'));
        $this->assertFalse($this->numbers->isValidInvoiceNumber('INV-ABC'));
        $this->assertFalse($this->numbers->isValidInvoiceNumber('MEL-REC-0001'));
    }

    #[Test]
    public function missing_sequence_table_keeps_the_legacy_shared_invoice_numbers(): void
    {
        Schema::drop('branch_document_sequences');

        DB::table('account_client_receipts')->insert([
            'receipt_type' => 3,
            'invoice_no' => 'INV-13609',
            'trans_no' => 'INV-13609',
        ]);

        $this->assertSame('INV-13610', $this->numbers->nextInvoiceNumber(2));
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('branch_document_sequences');
        Schema::dropIfExists('account_all_invoice_receipts');
        Schema::dropIfExists('account_client_receipts');
        Schema::dropIfExists('client_matters');
        Schema::dropIfExists('branches');

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('account_client_receipts', function (Blueprint $table) {
            $table->id();
            $table->integer('receipt_type')->nullable();
            $table->string('invoice_no')->nullable();
            $table->string('trans_no')->nullable();
            $table->string('client_fund_ledger_type')->nullable();
        });
        Schema::create('account_all_invoice_receipts', function (Blueprint $table) {
            $table->id();
            $table->integer('receipt_type')->nullable();
            $table->string('invoice_no')->nullable();
            $table->string('trans_no')->nullable();
        });
        Schema::create('branch_document_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id');
            $table->string('document_kind', 16);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['office_id', 'document_kind']);
        });
    }
}

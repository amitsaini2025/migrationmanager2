<?php

namespace Tests\Unit;

use App\Support\IncompleteFilesQuery;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IncompleteFilesQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        $this->seedBranches();
    }

    #[Test]
    public function it_lists_each_incomplete_file_type(): void
    {
        DB::table('admins')->insert([
            ['id' => 1, 'type' => 'lead', 'first_name' => 'No', 'last_name' => 'Branch', 'client_id' => 'L1', 'office_id' => null, 'is_deleted' => null],
            ['id' => 2, 'type' => 'lead', 'first_name' => 'Has', 'last_name' => 'Branch', 'client_id' => 'L2', 'office_id' => 6, 'is_deleted' => null],
            ['id' => 6, 'type' => 'lead', 'first_name' => 'India', 'last_name' => 'Lead', 'client_id' => 'L3', 'office_id' => 8, 'is_deleted' => null],
            ['id' => 3, 'type' => 'client', 'first_name' => 'Dual', 'last_name' => 'Client', 'client_id' => 'C1', 'office_id' => null, 'is_deleted' => null],
            ['id' => 4, 'type' => 'client', 'first_name' => 'No', 'last_name' => 'Matter', 'client_id' => 'C2', 'office_id' => null, 'is_deleted' => null],
            ['id' => 5, 'type' => 'client', 'first_name' => 'Blank', 'last_name' => 'Matter', 'client_id' => 'C3', 'office_id' => null, 'is_deleted' => null],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 10, 'client_id' => 3, 'office_id' => 6, 'client_unique_matter_no' => 'MEL_1'],
            ['id' => 11, 'client_id' => 3, 'office_id' => 7, 'client_unique_matter_no' => 'ADL_1'],
            ['id' => 12, 'client_id' => 5, 'office_id' => null, 'client_unique_matter_no' => 'NONE_1'],
            ['id' => 13, 'client_id' => 5, 'office_id' => 4, 'client_unique_matter_no' => 'OLD_1'],
            ['id' => 14, 'client_id' => 5, 'office_id' => 8, 'client_unique_matter_no' => 'IND_1'],
        ]);

        DB::table('staff')->insert([
            ['id' => 20, 'first_name' => 'No', 'last_name' => 'Office', 'email' => 'no-office@test.com', 'office_id' => null, 'status' => 1],
            ['id' => 21, 'first_name' => 'Has', 'last_name' => 'Office', 'email' => 'has-office@test.com', 'office_id' => 6, 'status' => 1],
        ]);

        DB::table('account_client_receipts')->insert([
            ['id' => 30, 'client_id' => 5, 'client_matter_id' => 12, 'receipt_type' => 3, 'invoice_no' => 'INV-1', 'trans_no' => null, 'client_fund_ledger_type' => null],
            ['id' => 31, 'client_id' => 3, 'client_matter_id' => 10, 'receipt_type' => 3, 'invoice_no' => 'INV-2', 'trans_no' => null, 'client_fund_ledger_type' => null],
            ['id' => 32, 'client_id' => 5, 'client_matter_id' => 12, 'receipt_type' => 1, 'invoice_no' => null, 'trans_no' => 'FEE-1', 'client_fund_ledger_type' => 'Fee Transfer'],
        ]);

        $rows = (new IncompleteFilesQuery)->rows();
        $types = $rows->pluck('type')->all();

        $this->assertContains(IncompleteFilesQuery::TYPE_LEAD, $types);
        $this->assertContains(IncompleteFilesQuery::TYPE_MATTER, $types);
        $this->assertContains(IncompleteFilesQuery::TYPE_DUAL_BRANCH, $types);
        $this->assertContains(IncompleteFilesQuery::TYPE_CLIENT_NO_MATTER, $types);
        $this->assertContains(IncompleteFilesQuery::TYPE_STAFF, $types);
        $this->assertContains(IncompleteFilesQuery::TYPE_MONEY, $types);

        $this->assertSame(2, $rows->where('type', IncompleteFilesQuery::TYPE_LEAD)->count());
        $this->assertSame(3, $rows->where('type', IncompleteFilesQuery::TYPE_MATTER)->count());
        $this->assertSame(1, $rows->where('type', IncompleteFilesQuery::TYPE_DUAL_BRANCH)->count());
        $this->assertEqualsCanonicalizing([6, 7], (new IncompleteFilesQuery)->assignableOffices()->pluck('id')->all());
        $this->assertSame(1, $rows->where('type', IncompleteFilesQuery::TYPE_CLIENT_NO_MATTER)->count());
        $this->assertSame(1, $rows->where('type', IncompleteFilesQuery::TYPE_STAFF)->count());
        $this->assertSame(2, $rows->where('type', IncompleteFilesQuery::TYPE_MONEY)->count());
        $this->assertFalse($rows->firstWhere('type', IncompleteFilesQuery::TYPE_DUAL_BRANCH)['can_assign']);
    }

    private function seedBranches(): void
    {
        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 8, 'office_name' => 'INDIA'],
            ['id' => 9, 'office_name' => 'REMOTE'],
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedInteger('is_deleted')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->string('client_unique_matter_no')->nullable();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedInteger('status')->nullable();
        });
        Schema::create('account_client_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('client_matter_id')->nullable();
            $table->unsignedInteger('receipt_type')->nullable();
            $table->string('client_fund_ledger_type')->nullable();
            $table->string('trans_no')->nullable();
            $table->string('invoice_no')->nullable();
        });
    }
}

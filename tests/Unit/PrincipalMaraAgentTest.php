<?php

namespace Tests\Unit;

use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrincipalMaraAgentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('is_migration_agent')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });

        DB::table('staff')->insert([
            ['id' => 1, 'first_name' => 'Mel', 'last_name' => 'Mara', 'email' => 'mel@test.com', 'status' => 1, 'is_migration_agent' => 1, 'office_id' => 6],
            ['id' => 2, 'first_name' => 'Adl', 'last_name' => 'Mara', 'email' => 'adl@test.com', 'status' => 1, 'is_migration_agent' => 1, 'office_id' => 7],
            ['id' => 3, 'first_name' => 'Inactive', 'last_name' => 'Mara', 'email' => 'off@test.com', 'status' => 0, 'is_migration_agent' => 1, 'office_id' => 6],
            ['id' => 4, 'first_name' => 'Not', 'last_name' => 'Mara', 'email' => 'staff@test.com', 'status' => 1, 'is_migration_agent' => 0, 'office_id' => 6],
        ]);
    }

    #[Test]
    public function principal_must_be_an_active_mara_agent_in_that_branch(): void
    {
        $this->assertTrue(BranchOffice::isValidPrincipal(1, 6));
        $this->assertFalse(BranchOffice::isValidPrincipal(2, 6));
        $this->assertFalse(BranchOffice::isValidPrincipal(3, 6));
        $this->assertFalse(BranchOffice::isValidPrincipal(4, 6));
        $this->assertTrue(BranchOffice::isValidPrincipal(null, 6));
    }

    #[Test]
    public function dropdown_lists_only_active_mara_agents_in_the_branch(): void
    {
        $ids = BranchOffice::principalCandidates(6)->pluck('id')->all();

        $this->assertSame([1], $ids);
    }

    #[Test]
    public function outdated_principal_stays_visible_until_replaced(): void
    {
        $ids = BranchOffice::principalCandidates(6, 3)->pluck('id')->all();

        $this->assertContains(3, $ids);
        $this->assertTrue(BranchOffice::principalNeedsReplacement(3, 6));
        $this->assertFalse(BranchOffice::principalNeedsReplacement(1, 6));
    }
}

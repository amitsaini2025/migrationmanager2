<?php

namespace Tests\Unit;

use App\Http\Controllers\CRM\EoiRoiSheetController;
use App\Support\EoiRoiWorkflowStages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiRoiSheetStageFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('client_matters');

        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('workflow_stages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workflow_id');
            $table->string('name');
            $table->unsignedInteger('sort_order')->nullable();
        });

        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workflow_stage_id')->nullable();
        });

        DB::table('workflows')->insert([
            ['id' => 10, 'name' => 'EOI /ROI'],
            ['id' => 11, 'name' => 'General'],
        ]);

        DB::table('workflow_stages')->insert([
            ['id' => 72, 'workflow_id' => 10, 'name' => 'Agreement Signed & Payment Requested', 'sort_order' => 2],
            ['id' => 71, 'workflow_id' => 10, 'name' => 'Checklist & Initial Email Sent', 'sort_order' => 1],
            ['id' => 76, 'workflow_id' => 10, 'name' => 'EOI Submitted', 'sort_order' => 6],
            ['id' => 90, 'workflow_id' => 11, 'name' => 'General Stage', 'sort_order' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('client_matters');

        parent::tearDown();
    }

    #[Test]
    public function sheet_filter_stages_come_from_the_eoi_workflow_in_sort_order(): void
    {
        $this->assertSame([
            71 => 'Checklist & Initial Email Sent',
            72 => 'Agreement Signed & Payment Requested',
            76 => 'EOI Submitted',
        ], EoiRoiWorkflowStages::sheetFilterStages());
    }

    #[Test]
    public function stage_filter_matches_the_latest_eoi_matter_workflow_stage(): void
    {
        $sql = $this->sqlForFilters(['stage' => '76']);

        $this->assertStringContainsString('"latest_eoi_matter"."workflow_stage_id" = ?', $sql['sql']);
        $this->assertContains(76, $sql['bindings']);
        $this->assertStringNotContainsString('staff_verified', $sql['sql']);
        $this->assertStringNotContainsString('pending_verification', $sql['sql']);
    }

    #[Test]
    public function legacy_confirmation_stage_values_are_ignored(): void
    {
        $sql = $this->sqlForFilters(['stage' => 'pending_verification']);

        $this->assertStringNotContainsString('workflow_stage_id', $sql['sql']);
        $this->assertStringNotContainsString('staff_verified', $sql['sql']);
    }

    #[Test]
    public function unknown_stage_ids_are_ignored(): void
    {
        $sql = $this->sqlForFilters(['stage' => '90']);

        $this->assertStringNotContainsString('workflow_stage_id', $sql['sql']);
    }

    /**
     * @param  array<string, string>  $filters
     * @return array{sql: string, bindings: list<mixed>}
     */
    private function sqlForFilters(array $filters): array
    {
        $query = DB::table('client_eoi_references as eoi');
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'applyFilters');
        $method->invoke($controller, $query, Request::create('/clients/sheets/eoi-roi', 'GET', $filters));

        return [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
        ];
    }
}

<?php

namespace Tests\Unit;

use App\Http\Controllers\CRM\EoiRoiSheetController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiRoiSheetAssigneeFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('client_matters');
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('office_id')->nullable();
            $table->unsignedBigInteger('sel_migration_agent')->nullable();
            $table->unsignedBigInteger('sel_person_responsible')->nullable();
            $table->unsignedBigInteger('sel_person_assisting')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('client_matters');

        parent::tearDown();
    }

    #[Test]
    public function assignee_filters_constrain_the_latest_eoi_matter_columns(): void
    {
        $sql = $this->sqlForFilters([
            'handling_office' => '3',
            'migration_agent' => '11',
            'person_responsible' => '12',
            'person_assisting' => '13',
        ]);

        $this->assertStringContainsString('"latest_eoi_matter"."office_id" = ?', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_migration_agent" = ?', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_person_responsible" = ?', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_person_assisting" = ?', $sql['sql']);
        $this->assertSame([3, 11, 12, 13], array_slice($sql['bindings'], 0, 4));
    }

    #[Test]
    public function not_set_assignee_filters_match_empty_matter_fields(): void
    {
        $sql = $this->sqlForFilters([
            'handling_office' => 'unassigned',
            'migration_agent' => 'unassigned',
            'person_responsible' => 'unassigned',
            'person_assisting' => 'unassigned',
        ]);

        $this->assertStringContainsString('"latest_eoi_matter"."office_id" is null', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_migration_agent" is null', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_person_responsible" is null', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_person_assisting" is null', $sql['sql']);
    }

    #[Test]
    public function invalid_assignee_filter_values_are_ignored(): void
    {
        $sql = $this->sqlForFilters([
            'handling_office' => 'melbourne',
            'migration_agent' => 'abc',
        ]);

        $this->assertStringNotContainsString('office_id', $sql['sql']);
        $this->assertStringNotContainsString('sel_migration_agent', $sql['sql']);
    }

    #[Test]
    public function legacy_officer_filter_still_matches_agent_or_responsible(): void
    {
        $sql = $this->sqlForFilters(['officer' => '21']);

        $this->assertStringContainsString('"latest_eoi_matter"."sel_migration_agent" = ?', $sql['sql']);
        $this->assertStringContainsString('"latest_eoi_matter"."sel_person_responsible" = ?', $sql['sql']);
        $this->assertContains('21', $sql['bindings']);
    }

    #[Test]
    public function active_filter_count_includes_the_four_assignee_filters(): void
    {
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'countActiveFilters');
        $request = Request::create('/clients/sheets/eoi-roi', 'GET', [
            'handling_office' => '3',
            'migration_agent' => '11',
            'person_responsible' => '12',
            'person_assisting' => '13',
            'chip' => 'active',
            'sort_by' => 'submission',
        ]);

        $this->assertSame(4, $method->invoke($controller, $request));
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

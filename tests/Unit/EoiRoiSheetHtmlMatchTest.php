<?php

namespace Tests\Unit;

use App\Http\Controllers\CRM\EoiRoiSheetController;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiRoiSheetHtmlMatchTest extends TestCase
{
    #[Test]
    public function search_includes_roi_reference_and_keeps_existing_name_and_eoi_fields(): void
    {
        $sql = $this->postgresSqlForFilters(['search' => 'VIC-SAMPLE']);

        $this->assertStringContainsString('eoi_roi', strtolower($sql['sql']));
        $this->assertStringContainsString('eoi_number', strtolower($sql['sql']));
        $this->assertStringContainsString('first_name', strtolower($sql['sql']));
        $this->assertStringNotContainsString('"""', $sql['sql']);
    }

    #[Test]
    public function federal_state_filter_matches_fed_and_federal_values(): void
    {
        $sql = $this->postgresSqlForFilters(['state' => 'FED']);

        $this->assertContains('["FED"]', $sql['bindings']);
        $this->assertContains('["Federal"]', $sql['bindings']);
    }

    #[Test]
    public function default_sort_is_most_urgent(): void
    {
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'resolvedSheetSort');

        $this->assertSame('urgent', $method->invoke($controller, Request::create('/clients/sheets/eoi-roi', 'GET')));
        $this->assertSame('submission', $method->invoke($controller, Request::create('/clients/sheets/eoi-roi', 'GET', ['sort_by' => 'submission'])));
    }

    /**
     * @param  array<string, string>  $filters
     * @return array{sql: string, bindings: list<mixed>}
     */
    private function postgresSqlForFilters(array $filters): array
    {
        $query = DB::table('client_eoi_references as eoi');
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'applyFilters');
        $method->invoke($controller, $query, Request::create('/clients/sheets/eoi-roi', 'GET', $filters));

        $postgresQuery = new Builder(
            $query->getConnection(),
            new PostgresGrammar($query->getConnection()),
            $query->getProcessor()
        );
        $postgresQuery->from($query->from);
        $postgresQuery->wheres = $query->wheres;
        $postgresQuery->bindings = $query->bindings;

        return [
            'sql' => $postgresQuery->toSql(),
            'bindings' => $postgresQuery->getBindings(),
        ];
    }
}

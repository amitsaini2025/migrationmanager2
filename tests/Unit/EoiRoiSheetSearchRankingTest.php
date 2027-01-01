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

class EoiRoiSheetSearchRankingTest extends TestCase
{
    #[Test]
    public function search_ranks_client_name_matches_before_the_existing_sheet_sort(): void
    {
        $sql = $this->postgresSqlForSorting([
            'search' => 'Ankit',
            'sort_by' => 'urgent',
        ]);

        $orderSql = strtolower($sql['sql']);
        $rankPos = strpos($orderSql, 'case when lower(concat');
        $deadlinePos = strpos($orderSql, 'latest_eoi_matter.deadline');

        $this->assertNotFalse($rankPos);
        $this->assertNotFalse($deadlinePos);
        $this->assertLessThan($deadlinePos, $rankPos);
        $this->assertContains('ankit', $sql['bindings']);
        $this->assertContains('ankit%', $sql['bindings']);
        $this->assertContains('%ankit%', $sql['bindings']);
        $this->assertStringContainsString('admins.first_name', $orderSql);
        $this->assertStringContainsString('else 4 end', $orderSql);
    }

    #[Test]
    public function listing_without_search_keeps_the_existing_urgent_sort(): void
    {
        $sql = $this->postgresSqlForSorting(['sort_by' => 'urgent']);
        $orderSql = strtolower($sql['sql']);

        $this->assertStringNotContainsString('else 4 end', $orderSql);
        $this->assertStringContainsString('latest_eoi_matter.deadline', $orderSql);
        $this->assertStringNotContainsString('ankit', strtolower(implode(' ', $sql['bindings'])));
    }

    #[Test]
    public function explicit_column_sort_still_applies_after_search_name_ranking(): void
    {
        $sql = $this->postgresSqlForSorting([
            'search' => 'Ankit Bansal',
            'sort' => 'client_name',
            'direction' => 'asc',
        ]);
        $orderSql = strtolower($sql['sql']);

        $this->assertStringContainsString('else 4 end', $orderSql);
        $this->assertStringContainsString('admins.first_name asc', $orderSql);
        $this->assertContains('ankit bansal', $sql['bindings']);
    }

    #[Test]
    public function search_filter_still_matches_name_eoi_and_next_action_fields(): void
    {
        $query = DB::table('client_eoi_references as eoi');
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'applyFilters');
        $method->invoke($controller, $query, Request::create('/clients/sheets/eoi-roi', 'GET', [
            'search' => 'Ankit',
        ]));

        $postgresQuery = new Builder(
            $query->getConnection(),
            new PostgresGrammar($query->getConnection()),
            $query->getProcessor()
        );
        $postgresQuery->from($query->from);
        $postgresQuery->wheres = $query->wheres;
        $postgresQuery->bindings = $query->bindings;
        $filterSql = strtolower($postgresQuery->toSql());

        $this->assertStringContainsString('admins.first_name', $filterSql);
        $this->assertStringContainsString('admins.last_name', $filterSql);
        $this->assertStringContainsString('eoi_number', $filterSql);
        $this->assertStringContainsString('eoi_occupation', $filterSql);
        $this->assertStringContainsString('eoi_roi', $filterSql);
    }

    /**
     * @param  array<string, string>  $params
     * @return array{sql: string, bindings: list<mixed>}
     */
    private function postgresSqlForSorting(array $params): array
    {
        $query = DB::table('client_eoi_references as eoi');
        $controller = $this->app->make(EoiRoiSheetController::class);
        $method = new ReflectionMethod($controller, 'applySorting');
        $method->invoke($controller, $query, Request::create('/clients/sheets/eoi-roi', 'GET', $params));

        $postgresQuery = new Builder(
            $query->getConnection(),
            new PostgresGrammar($query->getConnection()),
            $query->getProcessor()
        );
        $postgresQuery->from($query->from);
        $postgresQuery->orders = $query->orders;
        $postgresQuery->bindings = $query->bindings;

        return [
            'sql' => $postgresQuery->toSql(),
            'bindings' => $postgresQuery->getBindings(),
        ];
    }
}

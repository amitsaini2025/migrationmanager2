<?php

namespace Tests\Unit;

use App\Http\Controllers\CRM\EoiRoiSheetController;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiRoiSheetChipFilterTest extends TestCase
{
    #[Test]
    public function alert_chips_do_not_query_mixed_case_eoi_point_in_sql(): void
    {
        foreach (['action', 'review', 'points'] as $chip) {
            $sql = $this->postgresSqlForChip($chip);

            $this->assertStringNotContainsString('EOI_point', $sql, "Chip [{$chip}] should not filter on EOI_point in SQL.");
            $this->assertStringNotContainsString('"""', $sql, "Chip [{$chip}] should not double-quote identifiers.");
        }
    }

    #[Test]
    public function other_sheet_chips_do_not_query_eoi_point(): void
    {
        foreach (['active', 'monitor', 'invited', 'ne', 'closed'] as $chip) {
            $sql = $this->postgresSqlForChip($chip);

            $this->assertStringNotContainsString('EOI_point', $sql, "Chip [{$chip}] should not filter on EOI_point.");
            $this->assertStringNotContainsString('"""', $sql, "Chip [{$chip}] should not double-quote identifiers.");
        }
    }

    private function postgresSqlForChip(string $chip): string
    {
        $query = DB::table('client_eoi_references as eoi');
        $controller = $this->app->make(EoiRoiSheetController::class);

        $method = new ReflectionMethod($controller, 'applyChipFilter');
        $method->invoke($controller, $query, $chip);

        $postgresQuery = new Builder(
            $query->getConnection(),
            new PostgresGrammar($query->getConnection()),
            $query->getProcessor()
        );
        $postgresQuery->from($query->from);
        $postgresQuery->wheres = $query->wheres;
        $postgresQuery->bindings = $query->bindings;

        return $postgresQuery->toSql();
    }
}

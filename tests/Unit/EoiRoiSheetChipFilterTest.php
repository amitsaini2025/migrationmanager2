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
    public function points_chip_quotes_mixed_case_eoi_point_once_for_postgres(): void
    {
        $sql = $this->postgresSqlForChip('points');

        $this->assertStringContainsString('"eoi"."EOI_point" is null', $sql);
        $this->assertStringContainsString('"eoi"."EOI_point" = ?', $sql);
        $this->assertStringNotContainsString('"""EOI_point"""', $sql);
        $this->assertStringNotContainsString('"EOI_point"', str_replace('"eoi"."EOI_point"', '', $sql));
    }

    #[Test]
    public function other_sheet_chips_do_not_query_eoi_point(): void
    {
        foreach (['active', 'action', 'monitor', 'review', 'invited', 'closed'] as $chip) {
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

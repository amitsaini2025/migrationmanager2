<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiRoiSheetPinMigrationTest extends TestCase
{
    #[Test]
    public function repair_migration_adds_is_pinned_only_when_the_column_is_missing(): void
    {
        $migration = (string) file_get_contents(base_path('database/migrations/2026_12_30_031719_add_is_pinned_to_client_eoi_references_table.php'));

        $this->assertStringContainsString("Schema::hasTable('client_eoi_references')", $migration);
        $this->assertStringContainsString("Schema::hasColumn('client_eoi_references', 'is_pinned')", $migration);
        $this->assertStringContainsString("boolean('is_pinned')->default(false)->index()", $migration);
        $this->assertStringContainsString("dropColumn('is_pinned')", $migration);
    }

    #[Test]
    public function eoi_model_keeps_pin_flag_fillable_and_boolean(): void
    {
        $model = (string) file_get_contents(base_path('app/Models/ClientEoiReference.php'));

        $this->assertStringContainsString("'is_pinned'", $model);
        $this->assertStringContainsString("'is_pinned' => 'boolean'", $model);
    }

    #[Test]
    public function sheet_toggle_pin_still_updates_only_the_eoi_pin_fields(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/CRM/EoiRoiSheetController.php'));
        $blade = (string) file_get_contents(base_path('resources/views/crm/clients/sheets/eoi-roi.blade.php'));

        $this->assertStringContainsString('public function togglePin', $controller);
        $this->assertStringContainsString("'is_pinned' => \$newPinStatus", $controller);
        $this->assertStringContainsString('/toggle-pin', $blade);
        $this->assertStringContainsString('pin-star', $blade);
        $this->assertStringContainsString('/comment', $blade);
        $this->assertStringContainsString('/sheet-field', $blade);
    }
}

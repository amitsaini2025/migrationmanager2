<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StaffListingPaginationMarkupTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function staffListingViews(): array
    {
        return [
            'active' => ['views/AdminConsole/staff/active.blade.php'],
            'inactive' => ['views/AdminConsole/staff/inactive.blade.php'],
            'invited' => ['views/AdminConsole/staff/invited.blade.php'],
        ];
    }

    #[Test]
    #[DataProvider('staffListingViews')]
    public function staff_listing_views_load_scoped_pagination_styles(string $relativeViewPath): void
    {
        $markup = file_get_contents(resource_path($relativeViewPath));
        $this->assertIsString($markup);

        $this->assertStringContainsString("asset('css/listing-pagination.css')", $markup);
        $this->assertStringContainsString('card listing-container', $markup);
        $this->assertStringContainsString("\$lists->appends(Request::except('page'))->render()", $markup);
        $this->assertStringNotContainsString("asset('css/listing-container.css')", $markup);
    }
}

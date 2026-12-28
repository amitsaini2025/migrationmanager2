<?php

namespace Tests\Unit;

use App\Services\EoiDashboardService;
use App\Services\ExpireSubmittedEoisService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiDashboardPaginationTest extends TestCase
{
    #[Test]
    public function action_and_dates_lists_show_ten_records_per_page(): void
    {
        $items = [];
        for ($i = 1; $i <= 25; $i++) {
            $items[] = ['id' => $i];
        }

        $pageOne = $this->paginate($items, 'action_page', Request::create('/eoi-dashboard', 'GET'));
        $this->assertSame(10, $pageOne->perPage());
        $this->assertSame(10, $pageOne->count());
        $this->assertSame(25, $pageOne->total());
        $this->assertSame(1, $pageOne->currentPage());
        $this->assertSame(1, $pageOne->items()[0]['id']);
        $this->assertSame(10, $pageOne->items()[9]['id']);

        $pageTwo = $this->paginate($items, 'action_page', Request::create('/eoi-dashboard', 'GET', ['action_page' => 2]));
        $this->assertSame(10, $pageTwo->count());
        $this->assertSame(2, $pageTwo->currentPage());
        $this->assertSame(11, $pageTwo->items()[0]['id']);

        $pageThree = $this->paginate($items, 'dates_page', Request::create('/eoi-dashboard', 'GET', ['dates_page' => 3]));
        $this->assertSame(5, $pageThree->count());
        $this->assertSame(3, $pageThree->currentPage());
        $this->assertSame(21, $pageThree->items()[0]['id']);
    }

    #[Test]
    public function action_and_dates_pagers_keep_independent_page_names(): void
    {
        $items = [];
        for ($i = 1; $i <= 12; $i++) {
            $items[] = ['id' => $i];
        }

        $request = Request::create('/eoi-dashboard', 'GET', [
            'action_page' => 2,
            'dates_page' => 1,
        ]);

        $actions = $this->paginate($items, 'action_page', $request);
        $dates = $this->paginate($items, 'dates_page', $request);

        $this->assertSame('action_page', $actions->getPageName());
        $this->assertSame('dates_page', $dates->getPageName());
        $this->assertSame(2, $actions->currentPage());
        $this->assertSame(1, $dates->currentPage());
        $this->assertSame(2, $actions->count());
        $this->assertSame(10, $dates->count());
    }

    #[Test]
    public function out_of_range_pages_clamp_to_the_last_page(): void
    {
        $items = [['id' => 1], ['id' => 2]];
        $paginator = $this->paginate($items, 'action_page', Request::create('/eoi-dashboard', 'GET', ['action_page' => 9]));

        $this->assertSame(1, $paginator->currentPage());
        $this->assertSame(2, $paginator->count());
        $this->assertFalse($paginator->hasPages());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function paginate(array $items, string $pageName, Request $request): LengthAwarePaginator
    {
        $service = new EoiDashboardService(new ExpireSubmittedEoisService);
        $method = new ReflectionMethod(EoiDashboardService::class, 'paginateList');

        return $method->invoke($service, $items, $pageName, $request);
    }
}

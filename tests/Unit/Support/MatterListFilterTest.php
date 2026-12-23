<?php

namespace Tests\Unit\Support;

use App\Support\MatterListFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MatterListFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('client_matters');
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sel_matter_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });

        DB::table('client_matters')->insert([
            ['id' => 1, 'sel_matter_id' => 10, 'office_id' => 1],
            ['id' => 2, 'sel_matter_id' => 20, 'office_id' => 2],
            ['id' => 3, 'sel_matter_id' => 10, 'office_id' => 2],
            ['id' => 4, 'sel_matter_id' => 30, 'office_id' => null],
        ]);
    }

    public function test_legacy_single_matter_id_still_normalizes(): void
    {
        $this->assertSame([10], MatterListFilter::matterIds('10'));
        $this->assertSame([10], MatterListFilter::matterIds(' 10 '));
    }

    public function test_multi_select_matter_ids_are_unique_and_ignore_invalid_values(): void
    {
        $this->assertSame([10, 20], MatterListFilter::matterIds(['10', '20', '10', '', 'abc', '0']));
        $this->assertSame([], MatterListFilter::matterIds([]));
        $this->assertSame([], MatterListFilter::matterIds(''));
        $this->assertFalse(MatterListFilter::hasMatterFilter([]));
        $this->assertTrue(MatterListFilter::hasMatterFilter(['10']));
    }

    public function test_office_id_accepts_positive_integers_only(): void
    {
        $this->assertSame(2, MatterListFilter::officeId('2'));
        $this->assertNull(MatterListFilter::officeId(''));
        $this->assertNull(MatterListFilter::officeId('adelaide'));
        $this->assertFalse(MatterListFilter::hasOfficeFilter(null));
        $this->assertTrue(MatterListFilter::hasOfficeFilter('1'));
    }

    public function test_empty_filters_leave_the_full_list_unchanged(): void
    {
        $query = DB::table('client_matters as cm');
        MatterListFilter::applyToQuery($query, Request::create('/clientsmatterslist', 'GET'));

        $this->assertSame([1, 2, 3, 4], $query->orderBy('cm.id')->pluck('cm.id')->all());
    }

    public function test_legacy_single_matter_filter_still_matches_one_type(): void
    {
        $query = DB::table('client_matters as cm');
        MatterListFilter::applyToQuery($query, Request::create('/clientsmatterslist', 'GET', [
            'sel_matter_id' => '10',
        ]));

        $this->assertSame([1, 3], $query->orderBy('cm.id')->pluck('cm.id')->all());
    }

    public function test_multi_matter_and_office_filters_can_be_combined(): void
    {
        $query = DB::table('client_matters as cm');
        MatterListFilter::applyToQuery($query, Request::create('/clientsmatterslist', 'GET', [
            'sel_matter_id' => ['10', '20'],
            'office_id' => '2',
        ]));

        $this->assertSame([2, 3], $query->orderBy('cm.id')->pluck('cm.id')->all());
    }
}

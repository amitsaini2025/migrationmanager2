<?php

namespace Tests\Unit\Support;

use App\Models\Staff;
use App\Support\BranchCatalogueScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchCatalogueScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
            ['id' => 8, 'office_name' => 'INDIA'],
        ]);

        DB::table('email_templates')->insert([
            ['id' => 1, 'name' => 'Melbourne welcome', 'office_id' => 6],
            ['id' => 2, 'name' => 'Adelaide welcome', 'office_id' => 7],
            ['id' => 3, 'name' => 'Sydney welcome', 'office_id' => 10],
        ]);
    }

    #[Test]
    public function admin_catalogue_defaults_to_the_staff_branch(): void
    {
        $staff = new Staff;
        $staff->office_id = 7;

        $request = Request::create('/adminconsole/features/tags');
        $request->setLaravelSession($this->app['session.store']);

        $this->assertSame(7, BranchCatalogueScope::resolveAdminOfficeId($request, $staff));
    }

    #[Test]
    public function admin_catalogue_can_switch_to_another_working_branch(): void
    {
        $staff = new Staff;
        $staff->office_id = 6;
        $request = Request::create('/adminconsole/features/tags', 'GET', ['office_id' => 10]);
        $request->setLaravelSession($this->app['session.store']);

        $this->assertSame(10, BranchCatalogueScope::resolveAdminOfficeId($request, $staff));
        $this->assertSame(10, (int) $request->session()->get(BranchCatalogueScope::SESSION_KEY));
    }

    #[Test]
    public function closed_or_invalid_branch_falls_back_to_the_staff_branch(): void
    {
        $staff = new Staff;
        $staff->office_id = 7;
        $request = Request::create('/adminconsole/features/tags', 'GET', ['office_id' => 8]);
        $request->setLaravelSession($this->app['session.store']);

        $this->assertSame(7, BranchCatalogueScope::resolveAdminOfficeId($request, $staff));
    }

    #[Test]
    public function constrain_keeps_only_the_selected_branch_rows(): void
    {
        $names = BranchCatalogueScope::constrain(DB::table('email_templates'), 7, 'office_id', 'email_templates')
            ->orderBy('id')
            ->pluck('name')
            ->all();

        $this->assertSame(['Adelaide welcome'], $names);
    }

    #[Test]
    public function matter_office_wins_over_the_staff_branch(): void
    {
        $staff = new Staff;
        $staff->office_id = 6;
        $matter = (object) ['office_id' => 10];

        $this->assertSame(10, BranchCatalogueScope::resolveMatterOfficeId($matter, $staff));
    }

    #[Test]
    public function new_catalogue_rows_are_stamped_with_the_selected_branch(): void
    {
        $row = new \stdClass;
        BranchCatalogueScope::assignOffice($row, 10);

        $this->assertSame(10, $row->office_id);
        $this->assertTrue(BranchCatalogueScope::belongsToOffice($row, 10));
        $this->assertFalse(BranchCatalogueScope::belongsToOffice($row, 6));
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id')->nullable();
        });
    }
}

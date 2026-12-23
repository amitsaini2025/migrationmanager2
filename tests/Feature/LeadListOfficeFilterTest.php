<?php

namespace Tests\Feature;

use App\Http\Controllers\CRM\Leads\LeadController;
use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Lead;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LeadListOfficeFilterTest extends TestCase
{
    protected Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        $this->createSchema();

        $this->staff = Staff::create([
            'first_name' => 'Lead',
            'last_name' => 'Office',
            'email' => 'lead-office-filter@test.com',
            'password' => Hash::make('password'),
            'role' => 1,
            'status' => 1,
        ]);

        DB::table('user_roles')->insert([
            'id' => 1,
            'name' => 'Super Admin',
            'module_access' => json_encode(['20' => 1]),
        ]);

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
        ]);

        Lead::create([
            'client_id' => 'OFF6001',
            'first_name' => 'Mel',
            'last_name' => 'Lead',
            'email' => 'mel.lead@test.com',
            'phone' => '0400000601',
            'status' => 1,
            'lead_status' => 'new',
            'source' => 'Website',
            'office_id' => 6,
            'is_archived' => 0,
        ]);

        Lead::create([
            'client_id' => 'OFF7001',
            'first_name' => 'Ade',
            'last_name' => 'Lead',
            'email' => 'ade.lead@test.com',
            'phone' => '0400000701',
            'status' => 1,
            'lead_status' => 'new',
            'source' => 'Phone',
            'office_id' => 7,
            'is_archived' => 0,
        ]);
    }

    public function test_lead_list_filters_by_office_and_shows_office_after_source(): void
    {
        $this->actingAs($this->staff, 'admin');

        $view = app(LeadController::class)->index(Request::create('/leads', 'GET', [
            'office_id' => 7,
        ]));

        $lists = $view->getData()['lists'];
        $this->assertSame(['OFF7001'], $lists->pluck('client_id')->all());
        $this->assertSame('ADELAIDE', $lists->first()->office?->office_name);

        $blade = file_get_contents(resource_path('views/crm/leads/index.blade.php'));
        $sourcePos = strpos($blade, "@sortablelink('source', 'Source')");
        $officePos = strpos($blade, '<th>Office</th>');
        $actionPos = strpos($blade, '<th>Action</th>');

        $this->assertNotFalse($sourcePos);
        $this->assertNotFalse($officePos);
        $this->assertNotFalse($actionPos);
        $this->assertGreaterThan($sourcePos, $officePos);
        $this->assertLessThan($actionPos, $officePos);
        $this->assertStringContainsString('name="office_id"', $blade);
        $this->assertStringContainsString('$list->office?->office_name', $blade);
        $this->assertStringContainsString('colspan="8"', $blade);
    }

    public function test_unfiltered_lead_list_keeps_both_offices(): void
    {
        $this->actingAs($this->staff, 'admin');

        $view = app(LeadController::class)->index(Request::create('/leads', 'GET'));
        $ids = $view->getData()['lists']->pluck('client_id')->sort()->values()->all();

        $this->assertSame(['OFF6001', 'OFF7001'], $ids);
    }

    public function test_office_filter_also_applies_to_csv_export(): void
    {
        $response = $this->actingAs($this->staff, 'admin')
            ->get(route('leads.export-list', ['office_id' => 6]));

        $response->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('OFF6001', $content);
        $this->assertStringNotContainsString('OFF7001', $content);
    }

    private function createSchema(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('company_name')->nullable();
            $table->timestamps();
        });

        foreach ([
            'client_addresses',
            'client_contacts',
            'client_emails',
            'client_passport_informations',
            'client_travel_informations',
            'client_visa_countries',
            'client_characters',
            'client_testscore',
            'client_matters',
        ] as $relatedTable) {
            Schema::create($relatedTable, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('client_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('type')->nullable();
            $table->integer('status')->nullable();
            $table->string('lead_status')->nullable();
            $table->string('source')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedTinyInteger('is_archived')->default(0);
            $table->unsignedTinyInteger('is_deleted')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedTinyInteger('send_to_legal_crm')->nullable();
            $table->timestamps();
        });
    }
}

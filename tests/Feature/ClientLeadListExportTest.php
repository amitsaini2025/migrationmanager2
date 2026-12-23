<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Lead;
use App\Models\Staff;
use App\Services\ClientLeadListExportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientLeadListExportTest extends TestCase
{
    protected Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        $this->createExportSchema();

        $this->staff = Staff::create([
            'first_name' => 'Export',
            'last_name' => 'Tester',
            'email' => 'export-tester@test.com',
            'password' => Hash::make('password'),
            'role' => 1,
            'status' => 1,
        ]);
    }

    public function test_client_csv_export_includes_filtered_client_details(): void
    {
        Admin::factory()->create([
            'type' => 'client',
            'client_id' => 'EXP1001',
            'first_name' => 'Exportable',
            'last_name' => 'Client',
            'email' => 'exportable.client@test.com',
            'phone' => '0400000001',
            'status' => '1',
            'is_archived' => 0,
        ]);

        Admin::factory()->create([
            'type' => 'client',
            'client_id' => 'OTH1002',
            'first_name' => 'Hidden',
            'last_name' => 'Client',
            'email' => 'hidden.client@test.com',
            'status' => '1',
            'is_archived' => 0,
        ]);

        $response = $this->actingAs($this->staff, 'admin')
            ->get(route('clients.export-list', ['name' => 'Exportable']));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('Client ID', $content);
        $this->assertStringContainsString('EXP1001', $content);
        $this->assertStringContainsString('exportable.client@test.com', $content);
        $this->assertStringNotContainsString('OTH1002', $content);
        $this->assertStringContainsString('Export Summary', $content);
        $this->assertStringContainsString('Total exported in this file', $content);
        $this->assertStringContainsString('Export complete for this file', $content);
    }

    public function test_lead_csv_export_includes_lead_details(): void
    {
        Lead::create([
            'type' => 'lead',
            'client_id' => 'LED2001',
            'first_name' => 'Lead',
            'last_name' => 'Export',
            'email' => 'lead.export@test.com',
            'phone' => '0400000002',
            'status' => '1',
            'lead_status' => 'new',
            'is_archived' => 0,
        ]);

        $response = $this->actingAs($this->staff, 'admin')
            ->get(route('leads.export-list'));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('LED2001', $content);
        $this->assertStringContainsString('lead.export@test.com', $content);
        $this->assertStringContainsString('Export Summary', $content);
        $this->assertStringContainsString('Total exported in this file', $content);
    }

    public function test_calculate_batch_count_for_large_exports(): void
    {
        $service = app(ClientLeadListExportService::class);

        $this->assertSame(1, $service->calculateBatchCount(1));
        $this->assertSame(1, $service->calculateBatchCount(10000));
        $this->assertSame(2, $service->calculateBatchCount(10001));
        $this->assertSame(2, $service->calculateBatchCount(10146));
    }

    public function test_export_preview_reports_cap_when_over_limit(): void
    {
        $service = app(ClientLeadListExportService::class);
        $query = Admin::query()->whereRaw('1 = 0');

        $preview = $service->buildExportPreview($query);

        $this->assertSame(0, $preview['total_matching']);
        $this->assertSame(0, $preview['expected_export_count']);
        $this->assertSame(0, $preview['batch_count']);
        $this->assertFalse($preview['capped']);
        $this->assertSame(ClientLeadListExportService::EXPORT_LIMIT, $preview['limit']);
    }

    public function test_export_service_builds_complete_row_for_client(): void
    {
        $client = Admin::factory()->create([
            'type' => 'client',
            'client_id' => 'ROW3001',
            'first_name' => 'Row',
            'last_name' => 'Builder',
            'email' => 'row.builder@test.com',
            'status' => '1',
            'is_archived' => 0,
        ]);

        $service = app(ClientLeadListExportService::class);
        $row = $service->buildRow($client, 'client');

        $this->assertSame('ROW3001', $row[0]);
        $this->assertSame('Row', $row[1]);
        $this->assertSame('Builder', $row[2]);
        $this->assertSame('row.builder@test.com', $row[3]);
        $this->assertSame('Active', $row[7]);
    }

    private function createExportSchema(): void
    {
        if (! Schema::hasTable('staff')) {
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
        }

        if (! Schema::hasTable('user_roles')) {
            Schema::create('user_roles', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->text('module_access')->nullable();
                $table->timestamps();
            });
        }

        DB::table('user_roles')->updateOrInsert(
            ['id' => 1],
            [
                'name' => 'Super Admin',
                'module_access' => json_encode(['20' => 1]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('country_code')->nullable();
                $table->string('password')->nullable();
                $table->string('type')->nullable();
                $table->string('country')->nullable();
                $table->string('state')->nullable();
                $table->string('city')->nullable();
                $table->string('address')->nullable();
                $table->string('zip')->nullable();
                $table->integer('status')->nullable();
                $table->date('dob')->nullable();
                $table->string('gender')->nullable();
                $table->string('marital_status')->nullable();
                $table->unsignedInteger('is_deleted')->nullable();
                $table->unsignedInteger('is_archived')->nullable();
                $table->unsignedTinyInteger('is_company')->nullable();
                $table->string('client_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('lead_status')->nullable();
                $table->date('followup_date')->nullable();
                $table->string('source')->nullable();
                $table->string('tagname')->nullable();
                $table->string('visa_type')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('company_name')->nullable();
                $table->string('company_website')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_matters')) {
            Schema::create('client_matters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedTinyInteger('matter_status')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('matters')) {
            Schema::create('matters', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->string('nick_name')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            'client_addresses',
            'client_contacts',
            'client_emails',
            'client_passport_informations',
            'client_travel_informations',
            'client_visa_countries',
            'client_characters',
            'client_testscore',
        ] as $relatedTable) {
            if (! Schema::hasTable($relatedTable)) {
                Schema::create($relatedTable, function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('client_id')->nullable();
                    $table->timestamps();
                });
            }
        }
    }
}

<?php

namespace Tests\Unit;

use App\Models\Staff;
use App\Services\EoiDashboardService;
use App\Support\EoiRoiWorkflowStages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class EoiDashboardHtmlContentTest extends TestCase
{
    #[Test]
    public function empty_dashboard_uses_eoi_roi_workflow_stage_names(): void
    {
        $this->ensureUserRolesTable();

        $staff = new Staff;
        $staff->role = 1;

        $data = app(EoiDashboardService::class)->build(
            $staff,
            Request::create('/eoi-dashboard', 'GET')
        );

        $expected = EoiRoiWorkflowStages::sheetFilterStages();
        $this->assertSame(
            $expected !== [] ? array_values($expected) : EoiRoiWorkflowStages::htmlStageNames(),
            array_column($data['stages'], 'label')
        );
        $this->assertNotContains('Pending Verification', array_column($data['stages'], 'label'));
        $this->assertSame('Active EOI files', $data['figures'][0]['label']);
        $this->assertSame('Awaiting invitation', $data['figures'][1]['label']);
    }

    #[Test]
    public function workload_lists_only_person_responsible_role_staff(): void
    {
        $this->ensureStaffTable();

        $personResponsible = Staff::query()->create([
            'first_name' => 'Priya',
            'last_name' => 'Responsible',
            'email' => 'priya-responsible-'.uniqid().'@test.com',
            'role' => 12,
            'status' => 1,
        ]);
        $migrationAgent = Staff::query()->create([
            'first_name' => 'Ajay',
            'last_name' => 'Agent',
            'email' => 'ajay-agent-'.uniqid().'@test.com',
            'role' => 16,
            'status' => 1,
        ]);

        $active = new Collection([
            (object) ['officer_responsible_id' => $personResponsible->id],
            (object) ['officer_responsible_id' => $migrationAgent->id],
            (object) ['officer_responsible_id' => null],
        ]);

        $method = new ReflectionMethod(EoiDashboardService::class, 'workloadByPersonResponsible');
        $rows = $method->invoke(app(EoiDashboardService::class), $active);
        $names = array_column($rows, 'name');

        $this->assertContains('Priya Responsible', $names);
        $this->assertNotContains('Ajay Agent', $names);
        $this->assertContains('Unassigned', $names);

        $priya = collect($rows)->firstWhere('name', 'Priya Responsible');
        $this->assertSame(1, $priya['count']);
        $unassigned = collect($rows)->firstWhere('name', 'Unassigned');
        $this->assertSame(2, $unassigned['count']);
    }

    private function ensureUserRolesTable(): void
    {
        if (! Schema::hasTable('user_roles')) {
            Schema::create('user_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('name')->nullable();
                $table->text('module_access')->nullable();
                $table->timestamps();
            });
        }
    }

    private function ensureStaffTable(): void
    {
        if (Schema::hasTable('staff')) {
            return;
        }

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->timestamps();
        });
    }
}

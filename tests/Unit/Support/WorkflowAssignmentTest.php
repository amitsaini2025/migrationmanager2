<?php

namespace Tests\Unit\Support;

use App\Models\Matter;
use App\Support\VisaApplicationWorkflowStages;
use App\Support\WorkflowAssignment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('matters');
        Schema::dropIfExists('workflows');

        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('workflow_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('workflow_id')->nullable();
            $table->unsignedInteger('sort_order')->nullable();
        });

        Schema::create('matters', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('workflow_id')->nullable();
        });

        DB::table('workflows')->insert([
            ['id' => 3, 'name' => 'General'],
            ['id' => 10, 'name' => 'EOI /ROI'],
            ['id' => 12, 'name' => 'Visa Application'],
        ]);

        DB::table('workflow_stages')->insert([
            ['id' => 2, 'name' => 'Checklist', 'workflow_id' => 3, 'sort_order' => 1],
            ['id' => 71, 'name' => 'Checklist & Initial Email Sent', 'workflow_id' => 10, 'sort_order' => 1],
            ['id' => 96, 'name' => 'Nomination Decision', 'workflow_id' => 12, 'sort_order' => 1],
            ['id' => 97, 'name' => 'Checklist & Initial Email Sent', 'workflow_id' => 12, 'sort_order' => 2],
        ]);

        DB::table('matters')->insert([
            ['id' => 1, 'title' => 'General', 'workflow_id' => null],
            ['id' => 31, 'title' => '189 Skilled - Independent - Points-tested', 'workflow_id' => 12],
            ['id' => 34, 'title' => '190 - Skilled - Nominated', 'workflow_id' => null],
            ['id' => 151, 'title' => 'Expression Of Interest', 'workflow_id' => 10],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('matters');
        Schema::dropIfExists('workflows');

        parent::tearDown();
    }

    #[Test]
    public function skilled_visa_matter_types_start_on_visa_application_nomination_decision(): void
    {
        $assigned = Matter::query()->find(31);
        $unassignedTitle = Matter::query()->find(34);

        $this->assertSame(12, WorkflowAssignment::resolveWorkflowIdForNewClientMatter($assigned));
        $this->assertSame(12, WorkflowAssignment::resolveWorkflowIdForNewClientMatter($unassignedTitle));
        $this->assertSame(96, WorkflowAssignment::firstStageIdForWorkflow(12));
        $this->assertContains('190 - Skilled - Nominated', VisaApplicationWorkflowStages::skilledVisaMatterTitles());
    }

    #[Test]
    public function other_matter_types_keep_their_existing_default_workflows(): void
    {
        $general = Matter::query()->find(1);
        $eoi = Matter::query()->find(151);

        $this->assertSame(3, WorkflowAssignment::resolveWorkflowIdForNewClientMatter($general));
        $this->assertSame(2, WorkflowAssignment::firstStageIdForWorkflow(3));
        $this->assertSame(10, WorkflowAssignment::resolveWorkflowIdForNewClientMatter($eoi));
        $this->assertSame(71, WorkflowAssignment::firstStageIdForWorkflow(10));
    }
}

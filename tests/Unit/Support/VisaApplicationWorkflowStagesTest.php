<?php

namespace Tests\Unit\Support;

use App\Support\VisaApplicationWorkflowStages;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VisaApplicationWorkflowStagesTest extends TestCase
{
    #[Test]
    public function skilled_visa_matter_type_ids_cover_the_seven_listed_types(): void
    {
        $this->assertSame([31, 32, 33, 34, 35, 71, 117], VisaApplicationWorkflowStages::MATTER_TYPE_IDS);
        $this->assertTrue(VisaApplicationWorkflowStages::isSkilledVisaMatterType(34));
        $this->assertFalse(VisaApplicationWorkflowStages::isSkilledVisaMatterType(99));
    }

    #[Test]
    public function skilled_visa_matter_titles_cover_the_seven_listed_types(): void
    {
        $this->assertSame([
            '189 Skilled - Independent - Points-tested',
            '189 - Skilled - Independent - New Zealand',
            '189 - Skilled - Independent - Hong Kong',
            '190 - Skilled - Nominated',
            '191 - Permanent Residence (Skilled Regional)',
            '191 - Permanent Residence (Skilled Regional) - Hong Kong',
            '491 - Skilled Work Regional (Provisional)',
        ], VisaApplicationWorkflowStages::skilledVisaMatterTitles());
    }

    #[Test]
    public function html_stage_list_matches_the_approved_visa_application_workflow(): void
    {
        $this->assertSame([
            'Nomination Decision',
            'Checklist & Initial Email Sent',
            'Agreement Signed & Payment Requested',
            'Documents & Payment Received',
            'Nomination Preparation',
            'Nomination Senior Verification',
            'Nomination Submitted',
            'Awaiting Nomination Outcome',
            'Visa Application Preparation',
            'Visa Senior Verification',
            'Visa Application Lodged',
            'Awaiting Decision',
            'Decision Received',
            'Ready to Close',
            'File Closed',
        ], VisaApplicationWorkflowStages::htmlStageNames());
    }

    #[Test]
    public function old_visa_stages_map_onto_the_html_list(): void
    {
        $this->assertSame('Checklist & Initial Email Sent', VisaApplicationWorkflowStages::mapOldStageToHtml('Checklist'));
        $this->assertSame('Agreement Signed & Payment Requested', VisaApplicationWorkflowStages::mapOldStageToHtml('Cost Agreement, form 956 Received'));
        $this->assertSame('Visa Application Preparation', VisaApplicationWorkflowStages::mapOldStageToHtml('Documents Completed and Preparing for Lodgement'));
        $this->assertSame('Visa Senior Verification', VisaApplicationWorkflowStages::mapOldStageToHtml('Verification: Payment, Service Agreement, Forms'));
        $this->assertSame('Visa Application Lodged', VisaApplicationWorkflowStages::mapOldStageToHtml('Application Lodged'));
        $this->assertSame('Awaiting Decision', VisaApplicationWorkflowStages::mapOldStageToHtml('Immi Request Received'));
        $this->assertSame('Decision Received', VisaApplicationWorkflowStages::mapOldStageToHtml('Decision Received'));
        $this->assertSame('File Closed', VisaApplicationWorkflowStages::mapOldStageToHtml('File Closed'));
        $this->assertSame('Nomination Decision', VisaApplicationWorkflowStages::mapOldStageToHtml('Nomination Decision'));
    }

    #[Test]
    public function foreign_workflow_files_map_back_to_their_own_stage_names(): void
    {
        $generalStages = [
            'Checklist',
            'Cost Agreement, form 956 and First email Sent1',
            'Application Lodged',
            'File Closed',
        ];

        $this->assertSame('Checklist', VisaApplicationWorkflowStages::mapVisaStageOntoWorkflow('Checklist', $generalStages));
        $this->assertSame('Checklist', VisaApplicationWorkflowStages::mapVisaStageOntoWorkflow('Nomination Decision', $generalStages));
        $this->assertSame('Application Lodged', VisaApplicationWorkflowStages::mapVisaStageOntoWorkflow('Application Lodged', $generalStages));
        $this->assertSame('File Closed', VisaApplicationWorkflowStages::mapVisaStageOntoWorkflow('File Closed', $generalStages));
    }

    #[Test]
    public function visa_application_workflow_name_is_detected_without_matching_other_workflows(): void
    {
        $this->assertTrue(VisaApplicationWorkflowStages::isVisaApplicationWorkflowName('Visa Application'));
        $this->assertFalse(VisaApplicationWorkflowStages::isVisaApplicationWorkflowName('General'));
        $this->assertFalse(VisaApplicationWorkflowStages::isVisaApplicationWorkflowName('EOI /ROI'));
    }

    #[Test]
    public function apply_replaces_only_visa_application_stages_and_leaves_other_workflows_unchanged(): void
    {
        Schema::dropIfExists('workflow_file_notes');
        Schema::dropIfExists('cp_doc_checklists');
        Schema::dropIfExists('workflow_stage_portal_tasklists');
        Schema::dropIfExists('workflow_stage_checklists');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('client_matters');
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
            $table->timestamps();
        });

        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workflow_id')->nullable();
            $table->unsignedBigInteger('workflow_stage_id')->nullable();
            $table->timestamps();
        });

        DB::table('workflows')->insert([
            ['id' => 3, 'name' => 'General'],
            ['id' => 10, 'name' => 'EOI /ROI'],
            ['id' => 12, 'name' => 'Visa Application'],
        ]);

        DB::table('workflow_stages')->insert([
            ['id' => 2, 'name' => 'Checklist', 'workflow_id' => 3, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 14, 'name' => 'File Closed', 'workflow_id' => 3, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 71, 'name' => 'Checklist & Initial Email Sent', 'workflow_id' => 10, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 82, 'name' => 'File Closed', 'workflow_id' => 10, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 83, 'name' => 'Checklist', 'workflow_id' => 12, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 93, 'name' => 'Decision Received', 'workflow_id' => 12, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 95, 'name' => 'File Closed', 'workflow_id' => 12, 'sort_order' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 1, 'workflow_id' => 3, 'workflow_stage_id' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'workflow_id' => 12, 'workflow_stage_id' => 83, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'workflow_id' => 10, 'workflow_stage_id' => 83, 'created_at' => now(), 'updated_at' => now()],
        ]);

        VisaApplicationWorkflowStages::apply();

        $this->assertSame(
            VisaApplicationWorkflowStages::htmlStageNames(),
            DB::table('workflow_stages')->where('workflow_id', 12)->orderBy('sort_order')->pluck('name')->all()
        );
        $this->assertSame(['Checklist', 'File Closed'], DB::table('workflow_stages')->where('workflow_id', 3)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(['Checklist & Initial Email Sent', 'File Closed'], DB::table('workflow_stages')->where('workflow_id', 10)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame([2, 14], DB::table('workflow_stages')->where('workflow_id', 3)->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([71, 82], DB::table('workflow_stages')->where('workflow_id', 10)->orderBy('sort_order')->pluck('id')->map(fn ($id) => (int) $id)->all());

        $visaMatter = DB::table('client_matters')->where('id', 2)->first();
        $visaChecklistStageId = (int) DB::table('workflow_stages')
            ->where('workflow_id', 12)
            ->where('name', 'Checklist & Initial Email Sent')
            ->value('id');
        $this->assertSame($visaChecklistStageId, (int) $visaMatter->workflow_stage_id);

        $generalMatter = DB::table('client_matters')->where('id', 1)->first();
        $this->assertSame(3, (int) $generalMatter->workflow_id);
        $this->assertSame(2, (int) $generalMatter->workflow_stage_id);

        $foreignMatter = DB::table('client_matters')->where('id', 3)->first();
        $this->assertSame(10, (int) $foreignMatter->workflow_id);
        $this->assertSame(71, (int) $foreignMatter->workflow_stage_id);

        $this->assertFalse(DB::table('workflow_stages')->whereIn('id', [83, 93, 95])->exists());

        VisaApplicationWorkflowStages::apply();
        $this->assertSame(15, DB::table('workflow_stages')->where('workflow_id', 12)->count());
        $this->assertSame(2, DB::table('workflow_stages')->where('workflow_id', 3)->count());
        $this->assertSame(2, DB::table('workflow_stages')->where('workflow_id', 10)->count());
    }
}

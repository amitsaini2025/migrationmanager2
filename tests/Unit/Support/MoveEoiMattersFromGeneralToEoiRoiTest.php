<?php

namespace Tests\Unit\Support;

use App\Support\MoveEoiMattersFromGeneralToEoiRoi;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoveEoiMattersFromGeneralToEoiRoiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('activities_logs');
        Schema::dropIfExists('workflow_file_notes');
        Schema::dropIfExists('cp_doc_checklists');
        Schema::dropIfExists('workflow_stage_portal_tasklists');
        Schema::dropIfExists('workflow_stage_checklists');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('client_matters');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('matters');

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

        Schema::create('matters', function (Blueprint $table) {
            $table->id();
            $table->string('title');
        });

        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('sel_matter_id')->nullable();
            $table->string('client_unique_matter_no')->nullable();
            $table->unsignedBigInteger('workflow_id')->nullable();
            $table->unsignedBigInteger('workflow_stage_id')->nullable();
            $table->unsignedTinyInteger('matter_status')->default(1);
            $table->timestamps();
        });

        Schema::create('cp_doc_checklists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_matter_id');
            $table->string('wf_stage')->nullable();
            $table->unsignedBigInteger('wf_stage_id')->nullable();
            $table->string('cp_checklist_name')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_file_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_matter_id');
            $table->unsignedBigInteger('workflow_stage_id');
            $table->text('body')->nullable();
            $table->timestamps();
            $table->unique(['client_matter_id', 'workflow_stage_id']);
        });

        Schema::create('activities_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->text('description')->nullable();
            $table->string('activity_type')->nullable();
            $table->string('subject')->nullable();
            $table->string('use_for')->nullable();
            $table->integer('task_status')->nullable();
            $table->integer('pin')->nullable();
            $table->string('source')->nullable();
            $table->timestamps();
        });

        DB::table('workflows')->insert([
            ['id' => 3, 'name' => 'General'],
            ['id' => 10, 'name' => 'EOI /ROI'],
            ['id' => 12, 'name' => 'Visa Application'],
        ]);

        DB::table('workflow_stages')->insert([
            ['id' => 2, 'name' => 'Checklist', 'workflow_id' => 3, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 11, 'name' => 'Application Lodged', 'workflow_id' => 3, 'sort_order' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 71, 'name' => 'Checklist & Initial Email Sent', 'workflow_id' => 10, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 96, 'name' => 'Nomination Decision', 'workflow_id' => 12, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('matters')->insert([
            ['id' => 151, 'title' => 'Expression Of Interest'],
            ['id' => 31, 'title' => '189 Skilled - Independent - Points-tested'],
            ['id' => 1, 'title' => 'General Matter'],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 200, 'client_id' => 8, 'sel_matter_id' => 151, 'client_unique_matter_no' => 'EOI_1', 'workflow_id' => 3, 'workflow_stage_id' => 2, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 201, 'client_id' => 9, 'sel_matter_id' => 151, 'client_unique_matter_no' => 'EOI_2', 'workflow_id' => 10, 'workflow_stage_id' => 71, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 202, 'client_id' => 10, 'sel_matter_id' => 31, 'client_unique_matter_no' => 'BA_189', 'workflow_id' => 3, 'workflow_stage_id' => 2, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 203, 'client_id' => 11, 'sel_matter_id' => 1, 'client_unique_matter_no' => 'BA_GEN', 'workflow_id' => 3, 'workflow_stage_id' => 11, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('cp_doc_checklists')->insert([
            ['id' => 1, 'client_matter_id' => 200, 'wf_stage' => 'Checklist', 'wf_stage_id' => 2, 'cp_checklist_name' => 'Document checklist sent', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'client_matter_id' => 202, 'wf_stage' => 'Checklist', 'wf_stage_id' => 2, 'cp_checklist_name' => 'Visa checklist', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'client_matter_id' => 203, 'wf_stage' => 'Application Lodged', 'wf_stage_id' => 11, 'cp_checklist_name' => 'Visa lodged', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('workflow_file_notes')->insert([
            ['id' => 1, 'client_matter_id' => 200, 'workflow_stage_id' => 2, 'body' => 'EOI note', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'client_matter_id' => 203, 'workflow_stage_id' => 11, 'body' => 'General note', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('activities_logs');
        Schema::dropIfExists('workflow_file_notes');
        Schema::dropIfExists('cp_doc_checklists');
        Schema::dropIfExists('workflow_stage_portal_tasklists');
        Schema::dropIfExists('workflow_stage_checklists');
        Schema::dropIfExists('workflow_stages');
        Schema::dropIfExists('client_matters');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('matters');

        parent::tearDown();
    }

    #[Test]
    public function apply_moves_only_eoi_matters_on_general_and_logs_from_to_activity(): void
    {
        $this->assertCount(1, MoveEoiMattersFromGeneralToEoiRoi::mattersToMove());

        $result = MoveEoiMattersFromGeneralToEoiRoi::apply();

        $this->assertSame(['moved' => 1, 'skipped' => 0, 'failed' => 0], $result);

        $moved = DB::table('client_matters')->where('id', 200)->first();
        $this->assertSame(10, (int) $moved->workflow_id);
        $this->assertSame(71, (int) $moved->workflow_stage_id);

        $alreadyOnEoi = DB::table('client_matters')->where('id', 201)->first();
        $this->assertSame(10, (int) $alreadyOnEoi->workflow_id);
        $this->assertSame(71, (int) $alreadyOnEoi->workflow_stage_id);

        $skilled = DB::table('client_matters')->where('id', 202)->first();
        $this->assertSame(3, (int) $skilled->workflow_id);
        $this->assertSame(2, (int) $skilled->workflow_stage_id);

        $general = DB::table('client_matters')->where('id', 203)->first();
        $this->assertSame(3, (int) $general->workflow_id);
        $this->assertSame(11, (int) $general->workflow_stage_id);

        $checklist = DB::table('cp_doc_checklists')->where('id', 1)->first();
        $this->assertSame('Checklist & Initial Email Sent', $checklist->wf_stage);
        $this->assertSame(71, (int) $checklist->wf_stage_id);

        $skilledChecklist = DB::table('cp_doc_checklists')->where('id', 2)->first();
        $this->assertSame('Checklist', $skilledChecklist->wf_stage);
        $this->assertSame(2, (int) $skilledChecklist->wf_stage_id);

        $otherChecklist = DB::table('cp_doc_checklists')->where('id', 3)->first();
        $this->assertSame('Application Lodged', $otherChecklist->wf_stage);
        $this->assertSame(11, (int) $otherChecklist->wf_stage_id);

        $note = DB::table('workflow_file_notes')->where('id', 1)->first();
        $this->assertSame(71, (int) $note->workflow_stage_id);

        $otherNote = DB::table('workflow_file_notes')->where('id', 2)->first();
        $this->assertSame(11, (int) $otherNote->workflow_stage_id);

        $activity = DB::table('activities_logs')->where('client_id', 8)->first();
        $this->assertNotNull($activity);
        $this->assertStringContainsString('Workflow changed from <b>General</b> to <b>EOI /ROI</b>', (string) $activity->description);
        $this->assertStringContainsString('Stage changed from <b>Checklist</b> to <b>Checklist &amp; Initial Email Sent</b>', (string) $activity->description);
        $this->assertSame(0, DB::table('activities_logs')->where('client_id', 9)->count());
        $this->assertSame(0, DB::table('activities_logs')->where('client_id', 10)->count());
        $this->assertSame(0, DB::table('activities_logs')->where('client_id', 11)->count());

        $second = MoveEoiMattersFromGeneralToEoiRoi::apply();
        $this->assertSame(['moved' => 0, 'skipped' => 0, 'failed' => 0], $second);
        $this->assertSame(1, DB::table('activities_logs')->count());
        $this->assertCount(0, MoveEoiMattersFromGeneralToEoiRoi::mattersToMove());
    }
}

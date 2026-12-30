<?php

namespace Tests\Unit\Support;

use App\Support\MoveSkilledVisaMattersToVisaApplication;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MoveSkilledVisaMattersToVisaApplicationTest extends TestCase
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
            ['id' => 78, 'name' => 'Awaiting Invitation & Monitoring', 'workflow_id' => 10, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 96, 'name' => 'Nomination Decision', 'workflow_id' => 12, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('matters')->insert([
            ['id' => 31, 'title' => '189 Skilled - Independent - Points-tested'],
            ['id' => 1, 'title' => 'General Matter'],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 100, 'client_id' => 5, 'sel_matter_id' => 31, 'client_unique_matter_no' => 'BA_189', 'workflow_id' => 3, 'workflow_stage_id' => 2, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 101, 'client_id' => 6, 'sel_matter_id' => 1, 'client_unique_matter_no' => 'BA_GEN', 'workflow_id' => 3, 'workflow_stage_id' => 11, 'matter_status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('cp_doc_checklists')->insert([
            ['id' => 1, 'client_matter_id' => 100, 'wf_stage' => 'Checklist', 'wf_stage_id' => 2, 'cp_checklist_name' => 'Document checklist sent', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'client_matter_id' => 101, 'wf_stage' => 'Application Lodged', 'wf_stage_id' => 11, 'cp_checklist_name' => 'Visa lodged', 'created_at' => now(), 'updated_at' => now()],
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
    public function apply_moves_only_skilled_visa_matters_and_logs_from_to_activity(): void
    {
        $result = MoveSkilledVisaMattersToVisaApplication::apply();

        $this->assertSame(['moved' => 1, 'skipped' => 0, 'failed' => 0], $result);

        $moved = DB::table('client_matters')->where('id', 100)->first();
        $this->assertSame(12, (int) $moved->workflow_id);
        $this->assertSame(96, (int) $moved->workflow_stage_id);

        $untouched = DB::table('client_matters')->where('id', 101)->first();
        $this->assertSame(3, (int) $untouched->workflow_id);
        $this->assertSame(11, (int) $untouched->workflow_stage_id);

        $checklist = DB::table('cp_doc_checklists')->where('id', 1)->first();
        $this->assertSame('Nomination Decision', $checklist->wf_stage);
        $this->assertSame(96, (int) $checklist->wf_stage_id);

        $otherChecklist = DB::table('cp_doc_checklists')->where('id', 2)->first();
        $this->assertSame('Application Lodged', $otherChecklist->wf_stage);
        $this->assertSame(11, (int) $otherChecklist->wf_stage_id);

        $activity = DB::table('activities_logs')->where('client_id', 5)->first();
        $this->assertNotNull($activity);
        $this->assertStringContainsString('Workflow changed from <b>General</b> to <b>Visa Application</b>', (string) $activity->description);
        $this->assertStringContainsString('Stage changed from <b>Checklist</b> to <b>Nomination Decision</b>', (string) $activity->description);
        $this->assertSame(0, DB::table('activities_logs')->where('client_id', 6)->count());

        $second = MoveSkilledVisaMattersToVisaApplication::apply();
        $this->assertSame(['moved' => 0, 'skipped' => 1, 'failed' => 0], $second);
        $this->assertSame(1, DB::table('activities_logs')->count());
    }
}

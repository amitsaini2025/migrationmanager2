<?php

namespace Tests\Unit\Support;

use App\Models\Workflow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkflowLinkedMattersDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('matters');
        Schema::dropIfExists('workflows');

        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('matter_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
        });

        Schema::create('matters', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('workflow_id')->nullable();
        });

        DB::table('workflows')->insert([
            ['id' => 10, 'name' => 'EOI /ROI', 'matter_id' => 151, 'status' => 1],
            ['id' => 11, 'name' => 'Skill assessment', 'matter_id' => 174, 'status' => 1],
            ['id' => 12, 'name' => 'Visa Application', 'matter_id' => null, 'status' => 1],
            ['id' => 3, 'name' => 'General', 'matter_id' => null, 'status' => 1],
        ]);

        DB::table('matters')->insert([
            ['id' => 151, 'title' => 'Expression Of Interest', 'workflow_id' => 10],
            ['id' => 174, 'title' => 'Skill assessment - Australian Physiotherapy Council', 'workflow_id' => 11],
            ['id' => 126, 'title' => 'Skill Assessment CWA', 'workflow_id' => 11],
            ['id' => 31, 'title' => '189 Skilled - Independent - Points-tested', 'workflow_id' => 12],
            ['id' => 34, 'title' => '190 - Skilled - Nominated', 'workflow_id' => 12],
            ['id' => 1, 'title' => 'General', 'workflow_id' => null],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('matters');
        Schema::dropIfExists('workflows');

        parent::tearDown();
    }

    #[Test]
    public function workflows_list_shows_all_related_matter_titles_comma_separated(): void
    {
        $visa = Workflow::with(['matter', 'linkedMatters'])->find(12);
        $skill = Workflow::with(['matter', 'linkedMatters'])->find(11);
        $eoi = Workflow::with(['matter', 'linkedMatters'])->find(10);
        $general = Workflow::with(['matter', 'linkedMatters'])->find(3);

        $this->assertSame(
            '189 Skilled - Independent - Points-tested, 190 - Skilled - Nominated',
            $visa->linkedMatterTitles()
        );
        $this->assertSame(
            'Skill Assessment CWA, Skill assessment - Australian Physiotherapy Council',
            $skill->linkedMatterTitles()
        );
        $this->assertSame('Expression Of Interest', $eoi->linkedMatterTitles());
        $this->assertSame('—', $general->linkedMatterTitles());
        $this->assertSame(151, $eoi->matter_id);
        $this->assertNull($visa->matter_id);
    }
}

<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MoveIndiaMattersToMelbourneCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        $this->seedOfficesAndMatters();
    }

    public function test_dry_run_does_not_change_matters_or_write_activities(): void
    {
        $this->artisan('crm:move-india-matters-to-melbourne')
            ->expectsOutputToContain('Dry run only. Nothing was written.')
            ->assertExitCode(0);

        $this->assertSame(8, (int) DB::table('client_matters')->where('id', 101)->value('office_id'));
        $this->assertSame(8, (int) DB::table('client_matters')->where('id', 102)->value('office_id'));
        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 201)->value('office_id'));
        $this->assertSame(0, DB::table('activities_logs')->count());
        $this->assertSame(8, (int) DB::table('staff')->where('id', 1)->value('office_id'));
        $this->assertSame(7, (int) DB::table('client_matters')->where('id', 301)->value('office_id'));
    }

    public function test_commit_moves_india_matters_to_melbourne_and_logs_activity(): void
    {
        $this->artisan('crm:move-india-matters-to-melbourne', [
            '--commit' => true,
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 101)->value('office_id'));
        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 102)->value('office_id'));
        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 201)->value('office_id'));
        $this->assertSame(7, (int) DB::table('client_matters')->where('id', 301)->value('office_id'));
        $this->assertSame(9, (int) DB::table('client_matters')->where('id', 401)->value('office_id'));
        $this->assertSame(8, (int) DB::table('staff')->where('id', 1)->value('office_id'));
        $this->assertSame(0, DB::table('client_matters')->where('office_id', 8)->count());

        $subjects = DB::table('activities_logs')->orderBy('id')->pluck('subject')->all();
        $this->assertCount(2, $subjects);
        $this->assertSame(
            'changed matter office from INDIA to MELBOURNE - Notes: This matter office is updated from India to Melbourne.',
            $subjects[0]
        );
        $this->assertSame([11, 12], DB::table('activities_logs')->orderBy('id')->pluck('client_id')->all());
    }

    public function test_active_only_leaves_closed_india_matters_unchanged(): void
    {
        $this->artisan('crm:move-india-matters-to-melbourne', [
            '--active-only' => true,
            '--commit' => true,
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 101)->value('office_id'));
        $this->assertSame(8, (int) DB::table('client_matters')->where('id', 102)->value('office_id'));
        $this->assertSame(1, DB::table('activities_logs')->count());
        $this->assertSame(11, (int) DB::table('activities_logs')->value('client_id'));
    }

    public function test_command_aborts_when_office_ids_do_not_match_expected_names(): void
    {
        DB::table('branches')->where('id', 8)->update(['office_name' => 'NOT INDIA']);

        $this->artisan('crm:move-india-matters-to-melbourne', [
            '--commit' => true,
            '--force' => true,
        ])
            ->expectsOutputToContain('expected INDIA')
            ->assertExitCode(1);

        $this->assertSame(8, (int) DB::table('client_matters')->where('id', 101)->value('office_id'));
        $this->assertSame(0, DB::table('activities_logs')->count());
    }

    private function seedOfficesAndMatters(): void
    {
        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 8, 'office_name' => 'INDIA'],
            ['id' => 9, 'office_name' => 'REMOTE'],
        ]);

        DB::table('admins')->insert([
            ['id' => 11, 'type' => 'client', 'first_name' => 'India', 'last_name' => 'Active'],
            ['id' => 12, 'type' => 'client', 'first_name' => 'India', 'last_name' => 'Closed'],
            ['id' => 21, 'type' => 'client', 'first_name' => 'Melbourne', 'last_name' => 'Client'],
            ['id' => 31, 'type' => 'client', 'first_name' => 'Adelaide', 'last_name' => 'Client'],
            ['id' => 41, 'type' => 'client', 'first_name' => 'Remote', 'last_name' => 'Client'],
        ]);

        DB::table('client_matters')->insert([
            ['id' => 101, 'client_id' => 11, 'office_id' => 8, 'matter_status' => 1, 'client_unique_matter_no' => 'IND_A'],
            ['id' => 102, 'client_id' => 12, 'office_id' => 8, 'matter_status' => 0, 'client_unique_matter_no' => 'IND_C'],
            ['id' => 201, 'client_id' => 21, 'office_id' => 6, 'matter_status' => 1, 'client_unique_matter_no' => 'MEL_1'],
            ['id' => 301, 'client_id' => 31, 'office_id' => 7, 'matter_status' => 1, 'client_unique_matter_no' => 'ADL_1'],
            ['id' => 401, 'client_id' => 41, 'office_id' => 9, 'matter_status' => 1, 'client_unique_matter_no' => 'REM_1'],
        ]);

        DB::table('staff')->insert([
            ['id' => 1, 'first_name' => 'India', 'last_name' => 'Staff', 'office_id' => 8],
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('lead_status')->nullable();
            $table->string('status')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedTinyInteger('matter_status')->nullable();
            $table->string('client_unique_matter_no')->nullable();
            $table->timestamps();
        });
        Schema::create('activities_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('subject')->nullable();
            $table->text('description')->nullable();
            $table->string('activity_type')->nullable();
            $table->unsignedTinyInteger('task_status')->nullable();
            $table->unsignedTinyInteger('pin')->nullable();
            $table->timestamps();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
    }
}

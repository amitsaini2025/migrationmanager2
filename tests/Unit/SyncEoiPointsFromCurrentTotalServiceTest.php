<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Services\EoiVerificationFingerprintService;
use App\Services\PointsService;
use App\Services\SyncEoiPointsFromCurrentTotalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SyncEoiPointsFromCurrentTotalServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
    }

    #[Test]
    public function it_uses_the_first_eoi_subclass(): void
    {
        $service = $this->service();
        $eoi = new ClientEoiReference;
        $eoi->eoi_subclasses = ['190', '189'];
        $eoi->EOI_subclass = '189';

        $this->assertSame('190', $service->primarySubclass($eoi));
    }

    #[Test]
    public function dry_run_does_not_change_saved_points_or_other_fields(): void
    {
        $this->mockPointsTotal(90);
        [$client, $eoi] = $this->makeEoi(['EOI_point' => 70, 'EOI_occupation' => '261313 Software Tester']);

        $result = $this->service()->sync($eoi->fresh(['client']), true);

        $this->assertSame('would_update', $result['status']);
        $this->assertSame(70, (int) $eoi->fresh()->EOI_point);
        $this->assertSame('261313 Software Tester', $eoi->fresh()->EOI_occupation);
        $this->assertSame($client->id, $eoi->fresh()->client_id);
    }

    #[Test]
    public function it_updates_only_saved_points_and_keeps_updated_at(): void
    {
        $this->mockPointsTotal(90);
        [, $eoi] = $this->makeEoi([
            'EOI_point' => 70,
            'EOI_status' => 'draft',
            'EOI_occupation' => '261313 Software Tester',
            'updated_at' => '2026-12-01 10:00:00',
        ]);

        $before = DB::table('client_eoi_references')->where('id', $eoi->id)->first();
        $result = $this->service()->sync($eoi->fresh(['client']));
        $after = DB::table('client_eoi_references')->where('id', $eoi->id)->first();

        $this->assertSame('updated', $result['status']);
        $this->assertSame(90, (int) $after->EOI_point);
        $this->assertSame($before->updated_at, $after->updated_at);
        $this->assertSame($before->EOI_occupation, $after->EOI_occupation);
        $this->assertSame($before->eoi_status, $after->eoi_status);
        $this->assertSame($before->EOI_number, $after->EOI_number);
    }

    #[Test]
    public function it_refreshes_an_existing_verification_hash_so_verification_stays_valid(): void
    {
        $this->mockPointsTotal(90);
        [$client, $eoi] = $this->makeEoi([
            'EOI_point' => 70,
            'staff_verified' => true,
        ]);

        $client->setRelation('qualifications', collect());
        $client->setRelation('experiences', collect());
        $client->setRelation('occupations', collect());
        $client->setRelation('testScores', collect());
        $client->setRelation('partner', null);

        $fingerprint = new EoiVerificationFingerprintService;
        $eoi->verification_hash = $fingerprint->hashFor($client, $eoi);
        $eoi->save();

        $this->service()->sync($eoi->fresh(['client']));

        $fresh = $eoi->fresh();
        $this->assertSame(90, (int) $fresh->EOI_point);
        $this->assertFalse($fingerprint->needsReverification($client->fresh(), $fresh));
    }

    #[Test]
    public function it_skips_eoi_records_with_no_subclass(): void
    {
        $this->mockPointsTotal(90);
        [, $eoi] = $this->makeEoi([
            'EOI_point' => 70,
            'EOI_subclass' => null,
            'eoi_subclasses' => [],
        ]);

        $result = $this->service()->sync($eoi->fresh(['client']));

        $this->assertSame('skipped', $result['status']);
        $this->assertSame(70, (int) $eoi->fresh()->EOI_point);
    }

    private function service(): SyncEoiPointsFromCurrentTotalService
    {
        return app(SyncEoiPointsFromCurrentTotalService::class);
    }

    private function mockPointsTotal(int $total): void
    {
        $this->mock(PointsService::class, function ($mock) use ($total) {
            $mock->shouldReceive('compute')->andReturn(['total' => $total]);
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: Admin, 1: ClientEoiReference}
     */
    private function makeEoi(array $overrides = []): array
    {
        $client = new Admin;
        $client->first_name = 'Vipul';
        $client->last_name = 'Kumar';
        $client->email = 'vipul-points-sync@test.com';
        $client->dob = '1994-01-01';
        $client->marital_status = 'Single';
        $client->type = 'client';
        $client->save();

        $eoi = new ClientEoiReference;
        $eoi->client_id = $client->id;
        $eoi->EOI_number = 'EOI665';
        $eoi->EOI_subclass = '189';
        $eoi->eoi_subclasses = ['189'];
        $eoi->EOI_occupation = '261313 Software Tester';
        $eoi->EOI_point = 70;
        $eoi->eoi_status = 'draft';
        foreach ($overrides as $key => $value) {
            $eoi->{$key} = $value;
        }
        $eoi->save();

        return [$client, $eoi];
    }

    private function createSchema(): void
    {
        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('type')->nullable();
                $table->date('dob')->nullable();
                $table->string('marital_status')->nullable();
                $table->string('australian_study')->nullable();
                $table->string('specialist_education')->nullable();
                $table->string('regional_study')->nullable();
                $table->string('naati_test')->nullable();
                $table->string('py_test')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_eoi_references')) {
            Schema::create('client_eoi_references', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->string('EOI_number')->nullable();
                $table->string('EOI_subclass')->nullable();
                $table->string('EOI_occupation')->nullable();
                $table->integer('EOI_point')->nullable();
                $table->text('eoi_subclasses')->nullable();
                $table->text('eoi_states')->nullable();
                $table->string('eoi_status')->nullable();
                $table->boolean('staff_verified')->nullable();
                $table->timestamp('confirmation_date')->nullable();
                $table->string('verification_hash')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        foreach ([
            'client_testscore',
            'client_spouse_details',
            'client_occupations',
        ] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                Schema::create($tableName, function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('client_id')->nullable();
                    $table->timestamps();
                });
            }
        }

        if (! Schema::hasTable('client_qualifications')) {
            Schema::create('client_qualifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->date('finish_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_experiences')) {
            Schema::create('client_experiences', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->date('job_start_date')->nullable();
                $table->date('job_finish_date')->nullable();
                $table->timestamps();
            });
        }
    }
}

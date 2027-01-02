<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientContact;
use App\Models\ClientEmail;
use App\Models\ClientMatter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BranchContactUniquenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);
    }

    public function test_same_email_can_exist_in_another_branch(): void
    {
        Admin::factory()->create([
            'type' => 'lead',
            'email' => 'shared.person@test.com',
            'phone' => '0412000001',
            'office_id' => 6,
            'is_company' => 0,
        ]);

        $this->assertTrue(Admin::emailIsTaken('shared.person@test.com', null, false, 6));
        $this->assertFalse(Admin::emailIsTaken('shared.person@test.com', null, false, 7));
        $this->assertFalse(Admin::phoneIsTaken('0412000001', null, false, 7));
        $this->assertTrue(Admin::phoneIsTaken('0412000001', null, false, 6));
    }

    public function test_client_email_is_taken_only_in_branches_that_own_a_matter(): void
    {
        $client = Admin::factory()->create([
            'type' => 'client',
            'email' => 'dual.branch@test.com',
            'phone' => '0412000002',
            'office_id' => 6,
            'is_company' => 0,
        ]);

        ClientMatter::query()->create([
            'client_id' => $client->id,
            'office_id' => 6,
        ]);

        $this->assertTrue(Admin::emailIsTaken('dual.branch@test.com', null, false, 6));
        $this->assertFalse(Admin::emailIsTaken('dual.branch@test.com', null, false, 7));

        ClientMatter::query()->create([
            'client_id' => $client->id,
            'office_id' => 7,
        ]);

        $this->assertTrue(Admin::emailIsTaken('dual.branch@test.com', null, false, 7));
        $this->assertEqualsCanonicalizing([6, 7], Admin::uniquenessOfficeIdsForRecord($client->fresh()));
    }

    public function test_extra_email_and_phone_follow_the_owner_branch(): void
    {
        $lead = Admin::factory()->create([
            'type' => 'lead',
            'email' => 'owner.adelaide@test.com',
            'phone' => '0412000003',
            'office_id' => 7,
            'is_company' => 0,
        ]);

        ClientEmail::create([
            'client_id' => $lead->id,
            'email' => 'extra.adelaide@test.com',
        ]);
        ClientContact::create([
            'client_id' => $lead->id,
            'phone' => '0412-999-000',
        ]);

        $this->assertTrue(Admin::emailIsTaken('extra.adelaide@test.com', null, false, 7));
        $this->assertFalse(Admin::emailIsTaken('extra.adelaide@test.com', null, false, 6));
        $this->assertTrue(Admin::phoneIsTaken('0412999000', null, false, 7));
        $this->assertFalse(Admin::phoneIsTaken('0412999000', null, false, 6));
    }

    public function test_company_contact_match_stays_on_the_requested_branch(): void
    {
        $melbourne = Admin::factory()->create([
            'type' => 'lead',
            'first_name' => 'Melbourne',
            'last_name' => 'Person',
            'email' => 'match.person@test.com',
            'phone' => '0412000004',
            'office_id' => 6,
            'is_company' => 0,
        ]);

        $this->assertSame(
            $melbourne->id,
            Admin::findPersonalClientOrLeadByNormalizedContact('0412000004', 'match.person@test.com', 6)?->id
        );
        $this->assertNull(
            Admin::findPersonalClientOrLeadByNormalizedContact('0412000004', 'match.person@test.com', 7)
        );
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('type')->nullable();
            $table->string('country')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('zip')->nullable();
            $table->integer('status')->nullable();
            $table->date('dob')->nullable();
            $table->unsignedInteger('is_deleted')->nullable();
            $table->unsignedInteger('is_archived')->nullable();
            $table->unsignedTinyInteger('is_company')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->string('client_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('client_emails', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('email')->nullable();
            $table->string('email_type')->nullable();
            $table->timestamps();
        });

        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('phone')->nullable();
            $table->string('contact_type')->nullable();
            $table->timestamps();
        });

        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
    }
}

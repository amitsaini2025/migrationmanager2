<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientMatter;
use App\Models\Document;
use App\Models\Staff;
use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DefaultMelbourneOfficeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 8, 'office_name' => 'INDIA'],
        ]);
    }

    #[Test]
    public function undefined_and_closed_offices_default_to_melbourne(): void
    {
        $this->assertSame(6, BranchOffice::officeIdOrMelbourne(null));
        $this->assertSame(6, BranchOffice::officeIdOrMelbourne(0));
        $this->assertSame(6, BranchOffice::officeIdOrMelbourne(4));
        $this->assertSame(6, BranchOffice::officeIdOrMelbourne(8));
        $this->assertSame(7, BranchOffice::officeIdOrMelbourne(7));
    }

    #[Test]
    public function saving_a_lead_without_a_branch_assigns_melbourne(): void
    {
        $lead = new Admin;
        $lead->type = 'lead';
        $lead->first_name = 'No';
        $lead->last_name = 'Branch';
        $lead->email = 'nolead@test.com';
        $lead->save();

        $this->assertSame(6, (int) $lead->fresh()->office_id);
    }

    #[Test]
    public function saving_a_matter_without_a_branch_assigns_melbourne(): void
    {
        $matter = new ClientMatter;
        $matter->client_id = 1;
        $matter->save();

        $this->assertSame(6, (int) $matter->fresh()->office_id);
    }

    #[Test]
    public function saving_staff_on_adelaide_keeps_adelaide(): void
    {
        $staff = new Staff;
        $staff->first_name = 'Adl';
        $staff->last_name = 'Staff';
        $staff->email = 'adl-staff@test.com';
        $staff->password = 'secret';
        $staff->office_id = 7;
        $staff->save();

        $this->assertSame(7, (int) $staff->fresh()->office_id);
    }

    #[Test]
    public function saving_a_document_without_a_branch_uses_the_matter_branch(): void
    {
        DB::table('client_matters')->insert([
            'id' => 11,
            'client_id' => 1,
            'office_id' => 7,
        ]);

        $document = new Document;
        $document->client_id = 1;
        $document->client_matter_id = 11;
        $document->file_name = 'passport.pdf';
        $document->save();

        $this->assertSame(7, (int) $document->fresh()->office_id);
    }

    #[Test]
    public function backfill_moves_undefined_rows_to_melbourne_and_leaves_adelaide(): void
    {
        DB::table('staff')->insert([
            ['id' => 1, 'first_name' => 'Empty', 'last_name' => 'Staff', 'email' => 'empty@test.com', 'password' => 'x', 'office_id' => null],
            ['id' => 2, 'first_name' => 'Adl', 'last_name' => 'Staff', 'email' => 'adl@test.com', 'password' => 'x', 'office_id' => 7],
        ]);
        DB::table('admins')->insert([
            ['id' => 1, 'type' => 'lead', 'office_id' => null],
            ['id' => 2, 'type' => 'client', 'office_id' => 8],
        ]);
        DB::table('client_matters')->insert([
            ['id' => 1, 'client_id' => 2, 'office_id' => 4],
            ['id' => 2, 'client_id' => 2, 'office_id' => 7],
        ]);

        $counts = BranchOffice::backfillUndefinedOfficesToMelbourne();

        $this->assertSame(1, $counts['staff']);
        $this->assertSame(2, $counts['admins']);
        $this->assertSame(1, $counts['client_matters']);
        $this->assertSame(6, (int) DB::table('staff')->where('id', 1)->value('office_id'));
        $this->assertSame(7, (int) DB::table('staff')->where('id', 2)->value('office_id'));
        $this->assertSame(6, (int) DB::table('admins')->where('id', 2)->value('office_id'));
        $this->assertSame(6, (int) DB::table('client_matters')->where('id', 1)->value('office_id'));
        $this->assertSame(7, (int) DB::table('client_matters')->where('id', 2)->value('office_id'));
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
            $table->string('email')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('client_matter_id')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
    }
}

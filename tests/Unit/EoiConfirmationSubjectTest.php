<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Support\EoiConfirmationSubject;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiConfirmationSubjectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('client_matters');
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id');
            $table->string('client_unique_matter_no')->nullable();
        });
    }

    #[Test]
    public function subject_stays_the_eoi_number_when_there_is_no_office_reference(): void
    {
        $this->assertSame(
            'Please Confirm Your EOI Details - E0042718076',
            EoiConfirmationSubject::make($this->eoi('E0042718076'))
        );
        $this->assertSame(
            'Please Confirm Your EOI Details - E0042718076',
            EoiConfirmationSubject::make($this->eoi('E0042718076'), '   ')
        );
    }

    #[Test]
    public function subject_adds_the_office_file_reference(): void
    {
        $this->assertSame(
            'Please Confirm Your EOI Details - E0042718076 (Our REF: HARJ2504855-EOI_1)',
            EoiConfirmationSubject::make($this->eoi('E0042718076'), 'HARJ2504855-EOI_1')
        );
    }

    #[Test]
    public function a_reference_that_would_exceed_the_subject_limit_is_left_off(): void
    {
        $eoiNumber = str_repeat('E', 240);

        $this->assertSame(
            'Please Confirm Your EOI Details - '.$eoiNumber,
            EoiConfirmationSubject::make($this->eoi($eoiNumber), 'HARJ2504855-EOI_1')
        );
    }

    #[Test]
    public function our_reference_uses_the_open_matter_for_this_client(): void
    {
        $client = $this->client(15, 'HARJ2504855');
        DB::table('client_matters')->insert([
            ['client_id' => 15, 'client_unique_matter_no' => 'EOI_1'],
            ['client_id' => 15, 'client_unique_matter_no' => '482SD_1'],
            ['client_id' => 99, 'client_unique_matter_no' => 'OTHER_1'],
        ]);

        $this->assertSame('HARJ2504855-EOI_1', EoiConfirmationSubject::ourReference($client, 'EOI_1'));
        $this->assertSame('', EoiConfirmationSubject::ourReference($client, 'OTHER_1'));
        $this->assertSame('', EoiConfirmationSubject::ourReference($client));
    }

    #[Test]
    public function our_reference_uses_the_only_matter_when_none_is_given(): void
    {
        $client = $this->client(15, 'HARJ2504855');
        DB::table('client_matters')->insert([
            'client_id' => 15,
            'client_unique_matter_no' => 'EOI_1',
        ]);

        $this->assertSame('HARJ2504855-EOI_1', EoiConfirmationSubject::ourReference($client));
    }

    #[Test]
    public function our_reference_is_blank_without_a_client_code(): void
    {
        $client = $this->client(15, '');
        DB::table('client_matters')->insert([
            'client_id' => 15,
            'client_unique_matter_no' => 'EOI_1',
        ]);

        $this->assertSame('', EoiConfirmationSubject::ourReference($client, 'EOI_1'));
    }

    private function eoi(string $number): ClientEoiReference
    {
        $eoi = new ClientEoiReference;
        $eoi->EOI_number = $number;

        return $eoi;
    }

    private function client(int $id, string $code): Admin
    {
        $client = new Admin;
        $client->id = $id;
        $client->client_id = $code;

        return $client;
    }
}

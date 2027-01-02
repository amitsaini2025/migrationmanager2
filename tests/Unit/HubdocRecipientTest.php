<?php

namespace Tests\Unit;

use App\Support\HubdocRecipient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HubdocRecipientTest extends TestCase
{
    private const DEFAULT_EMAIL = 'easyvisa.1ae4@app.hubdoc.com';

    private const ADELAIDE_EMAIL = 'hubdoc.adelaideconsultant.57b2@app.hubdoc.com';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.hubdoc.email' => self::DEFAULT_EMAIL,
            'services.hubdoc.adelaide_email' => self::ADELAIDE_EMAIL,
        ]);
        $this->createSchema();
    }

    #[Test]
    public function missing_office_keeps_the_default_hubdoc_inbox(): void
    {
        $this->assertSame(self::DEFAULT_EMAIL, HubdocRecipient::forOfficeId(null));
        $this->assertSame(self::DEFAULT_EMAIL, HubdocRecipient::forInvoiceRecord((object) [
            'client_id' => 0,
            'client_matter_id' => 0,
        ]));
    }

    #[Test]
    public function melbourne_without_its_own_inbox_keeps_the_default_hubdoc_inbox(): void
    {
        $this->assertSame(self::DEFAULT_EMAIL, HubdocRecipient::forOfficeId(6));
    }

    #[Test]
    public function adelaide_uses_the_adelaide_env_hubdoc_inbox(): void
    {
        $this->assertSame(self::ADELAIDE_EMAIL, HubdocRecipient::forOfficeId(7));
    }

    #[Test]
    public function adelaide_falls_back_to_the_branch_inbox_when_the_env_inbox_is_empty(): void
    {
        config(['services.hubdoc.adelaide_email' => null]);
        DB::table('branches')->where('id', 7)->update(['hubdoc_email' => self::ADELAIDE_EMAIL]);

        $this->assertSame(self::ADELAIDE_EMAIL, HubdocRecipient::forOfficeId(7));
    }

    #[Test]
    public function melbourne_ignores_the_adelaide_env_hubdoc_inbox(): void
    {
        $this->assertSame(self::DEFAULT_EMAIL, HubdocRecipient::forOfficeId(6));
    }

    #[Test]
    public function invoice_uses_the_matter_office_inbox(): void
    {
        $email = HubdocRecipient::forInvoiceRecord((object) [
            'client_id' => 20,
            'client_matter_id' => 101,
        ]);

        $this->assertSame(self::ADELAIDE_EMAIL, $email);
    }

    #[Test]
    public function invoice_falls_back_to_the_client_office_when_the_matter_has_no_office(): void
    {
        $email = HubdocRecipient::forInvoiceRecord((object) [
            'client_id' => 20,
            'client_matter_id' => 102,
        ]);

        $this->assertSame(self::ADELAIDE_EMAIL, $email);
    }

    #[Test]
    public function invoice_for_a_melbourne_matter_keeps_the_default_inbox(): void
    {
        $email = HubdocRecipient::forInvoiceRecord((object) [
            'client_id' => 21,
            'client_matter_id' => 201,
        ]);

        $this->assertSame(self::DEFAULT_EMAIL, $email);
    }

    #[Test]
    public function receipt_uses_the_document_office_then_the_matter_office(): void
    {
        $fromDocument = HubdocRecipient::forDocument((object) [
            'office_id' => 7,
            'client_id' => 21,
            'client_matter_id' => 201,
        ]);
        $fromMatter = HubdocRecipient::forDocument((object) [
            'office_id' => null,
            'client_id' => 21,
            'client_matter_id' => 101,
        ]);

        $this->assertSame(self::ADELAIDE_EMAIL, $fromDocument);
        $this->assertSame(self::ADELAIDE_EMAIL, $fromMatter);
    }

    #[Test]
    public function invalid_adelaide_env_inbox_falls_back_to_the_default_inbox(): void
    {
        config(['services.hubdoc.adelaide_email' => 'not-an-email']);
        DB::table('branches')->where('id', 7)->update(['hubdoc_email' => 'not-an-email']);

        $this->assertSame(self::DEFAULT_EMAIL, HubdocRecipient::forOfficeId(7));
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('admins');
        Schema::dropIfExists('client_matters');
        Schema::dropIfExists('branches');

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
            $table->string('hubdoc_email')->nullable();
        });
        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id')->nullable();
        });

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE', 'hubdoc_email' => null],
            ['id' => 7, 'office_name' => 'ADELAIDE', 'hubdoc_email' => null],
        ]);
        DB::table('admins')->insert([
            ['id' => 20, 'office_id' => 7],
            ['id' => 21, 'office_id' => 6],
        ]);
        DB::table('client_matters')->insert([
            ['id' => 101, 'client_id' => 20, 'office_id' => 7],
            ['id' => 102, 'client_id' => 20, 'office_id' => null],
            ['id' => 201, 'client_id' => 21, 'office_id' => 6],
        ]);
    }
}

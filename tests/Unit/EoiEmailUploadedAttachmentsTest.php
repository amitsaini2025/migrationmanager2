<?php

namespace Tests\Unit;

use App\Support\EoiEmailUploadedAttachments;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EoiEmailUploadedAttachmentsTest extends TestCase
{
    #[Test]
    public function it_normalizes_a_single_uploaded_file_or_a_list(): void
    {
        $file = UploadedFile::fake()->create('note.pdf', 20, 'application/pdf');

        $this->assertCount(1, EoiEmailUploadedAttachments::normalize($file));
        $this->assertCount(2, EoiEmailUploadedAttachments::normalize([$file, $file]));
        $this->assertSame([], EoiEmailUploadedAttachments::normalize(null));
    }

    #[Test]
    public function it_builds_email_only_attachment_payloads_without_saving_documents(): void
    {
        $file = UploadedFile::fake()->createWithContent('Client Note.pdf', 'hello-eoi');

        $result = EoiEmailUploadedAttachments::toMailAttachments([$file]);

        $this->assertCount(1, $result['attachments']);
        $this->assertSame('hello-eoi', $result['attachments'][0]['data']);
        $this->assertSame('Client Note.pdf', $result['attachments'][0]['name']);
        $this->assertSame(9, $result['total_size_bytes']);
    }

    #[Test]
    public function it_strips_unsafe_characters_from_uploaded_filenames(): void
    {
        $file = UploadedFile::fake()->create('../evil<>.pdf', 10, 'application/pdf');

        $this->assertSame('evil__.pdf', EoiEmailUploadedAttachments::safeFilename($file));
    }

    #[Test]
    public function it_builds_upload_diagnostics_without_file_contents(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'eoi');
        file_put_contents($tmp, 'secret-bytes');
        $file = new UploadedFile($tmp, 'TEST2600026_Vipul_signed.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $diagnostics = EoiEmailUploadedAttachments::uploadDiagnostics([$file]);

        $this->assertCount(1, $diagnostics);
        $this->assertSame('TEST2600026_Vipul_signed.pdf', $diagnostics[0]['name']);
        $this->assertSame(UPLOAD_ERR_INI_SIZE, $diagnostics[0]['error']);
        $this->assertNotSame('', $diagnostics[0]['error_message']);
        $this->assertFalse($diagnostics[0]['valid']);
        $this->assertArrayNotHasKey('data', $diagnostics[0]);
        $this->assertStringNotContainsString('secret-bytes', json_encode($diagnostics));
    }
}

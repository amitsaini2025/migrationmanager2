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
}

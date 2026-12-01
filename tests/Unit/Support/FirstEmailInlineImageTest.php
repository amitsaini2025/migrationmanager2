<?php

namespace Tests\Unit\Support;

use App\Support\FirstEmailInlineImage;
use Tests\TestCase;

class FirstEmailInlineImageTest extends TestCase
{
    private string $filename = '';

    protected function tearDown(): void
    {
        if ($this->filename !== '') {
            @unlink(public_path('uploads/email-templates/'.$this->filename));
        }

        parent::tearDown();
    }

    public function test_relative_footer_image_is_embedded(): void
    {
        $path = $this->writePng();
        $mail = new class
        {
            public function embed(string $file): string
            {
                return 'cid:footer-'.basename($file);
            }
        };

        $html = '<p>Hello</p><img src="../../../../uploads/email-templates/'.$this->filename.'" alt="Holiday">';
        $result = FirstEmailInlineImage::embed($html, $mail);

        $this->assertStringContainsString('src="cid:footer-'.$this->filename.'"', $result);
        $this->assertStringContainsString('alt="Holiday"', $result);
        $resolved = FirstEmailInlineImage::localTemplateImagePath('../../../../uploads/email-templates/'.$this->filename);
        $this->assertNotNull($resolved);
        $this->assertSame(realpath($path), $resolved);
    }

    public function test_external_and_unsafe_sources_stay_unchanged(): void
    {
        $this->writePng();
        $mail = new class
        {
            public function embed(string $file): string
            {
                return 'cid:should-not-use';
            }
        };

        $html = '<img src="https://example.com/banner.png"><img src="../../../../uploads/email-templates/../../../.env"><img src="uploads/email-templates/missing-file.png">';
        $result = FirstEmailInlineImage::embed($html, $mail);

        $this->assertSame($html, $result);
        $this->assertNull(FirstEmailInlineImage::localTemplateImagePath('https://example.com/banner.png'));
        $this->assertNull(FirstEmailInlineImage::localTemplateImagePath('../../../../uploads/email-templates/../../../.env'));
    }

    private function writePng(): string
    {
        $directory = public_path('uploads/email-templates');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $this->filename = 'unit-inline-'.uniqid().'.png';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $path = $directory.DIRECTORY_SEPARATOR.$this->filename;
        file_put_contents($path, $png);

        return $path;
    }
}

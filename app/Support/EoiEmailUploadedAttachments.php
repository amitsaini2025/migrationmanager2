<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class EoiEmailUploadedAttachments
{
    public const MAX_FILES = 10;

    public const MAX_TOTAL_BYTES = 26214400;

    public const MAX_FILE_KB = 25600;

    /**
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    /**
     * @return list<UploadedFile>
     */
    public static function normalize(mixed $files): array
    {
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter(
            $files,
            fn (mixed $file): bool => $file instanceof UploadedFile
        ));
    }

    /**
     * Convert uploaded files into the same payload used by EOI confirmation mail.
     * Files are email-only and are not stored as Visa Documents.
     *
     * @param  list<UploadedFile>  $files
     * @return array{attachments: list<array{data: string, name: string, mime: string}>, total_size_bytes: int}
     */
    public static function toMailAttachments(array $files): array
    {
        $attachments = [];
        $totalSizeBytes = 0;

        foreach ($files as $file) {
            if (! $file->isValid()) {
                throw new RuntimeException('One of the uploaded files is invalid.');
            }

            $path = $file->getRealPath();
            $data = is_string($path) ? file_get_contents($path) : false;
            if ($data === false) {
                throw new RuntimeException('Could not read uploaded file '.$file->getClientOriginalName());
            }

            $totalSizeBytes += strlen($data);
            $attachments[] = [
                'data' => $data,
                'name' => self::safeFilename($file),
                'mime' => $file->getMimeType() ?: 'application/octet-stream',
            ];
        }

        return [
            'attachments' => $attachments,
            'total_size_bytes' => $totalSizeBytes,
        ];
    }

    public static function safeFilename(UploadedFile $file): string
    {
        $original = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $safe = preg_replace('/[^a-zA-Z0-9._\-\s]/', '_', $original) ?? '';
        $safe = trim($safe);

        return $safe !== '' ? $safe : 'attachment';
    }

    /**
     * Safe upload diagnostics for logs. File contents are never included.
     *
     * @return list<array{name: string, size: int|null, error: int, error_message: string, valid: bool}>
     */
    public static function uploadDiagnostics(mixed $files): array
    {
        $diagnostics = [];

        foreach (self::normalize($files) as $file) {
            $size = null;
            try {
                $size = $file->getSize();
            } catch (\Throwable) {
                $size = null;
            }

            $diagnostics[] = [
                'name' => $file->getClientOriginalName(),
                'size' => is_int($size) ? $size : null,
                'error' => $file->getError(),
                'error_message' => $file->getErrorMessage(),
                'valid' => $file->isValid(),
            ];
        }

        return $diagnostics;
    }
}

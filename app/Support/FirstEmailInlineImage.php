<?php

namespace App\Support;

/**
 * Attach First Email footer images inside the outgoing message.
 * Other templates leave their image addresses unchanged.
 */
final class FirstEmailInlineImage
{
    /**
     * @param  object  $message  Laravel mail message with embed()
     */
    public static function embed(string $html, object $message): string
    {
        if ($html === '' || ! method_exists($message, 'embed')) {
            return $html;
        }

        $embedded = preg_replace_callback(
            '/(<img\b[^>]*\bsrc\s*=\s*)(["\'])([^"\']+)(\2)/i',
            function (array $match) use ($message): string {
                $path = self::localTemplateImagePath(html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5));
                if ($path === null) {
                    return $match[0];
                }

                try {
                    $src = $message->embed($path);
                } catch (\Throwable) {
                    return $match[0];
                }

                if (! is_string($src) || $src === '') {
                    return $match[0];
                }

                return $match[1].$match[2].$src.$match[4];
            },
            $html
        );

        return is_string($embedded) ? $embedded : $html;
    }

    public static function localTemplateImagePath(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || str_starts_with($src, 'cid:') || str_starts_with($src, 'data:')) {
            return null;
        }

        $path = parse_url($src, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            $path = $src;
        }

        $path = rawurldecode(str_replace('\\', '/', $path));
        if (! preg_match('#uploads/email-templates/([A-Za-z0-9._-]+)$#', $path, $match)) {
            return null;
        }

        $filename = $match[1];
        if (! preg_match('/\.(jpe?g|png|gif|webp)$/i', $filename)) {
            return null;
        }

        $root = realpath(public_path('uploads/email-templates'));
        $real = realpath(public_path('uploads/email-templates/'.$filename));
        if ($root === false || $real === false || ! is_file($real)) {
            return null;
        }

        $rootPrefix = rtrim(str_replace('\\', '/', $root), '/').'/';
        $realPath = str_replace('\\', '/', $real);
        if (! str_starts_with($realPath, $rootPrefix)) {
            return null;
        }

        return $real;
    }
}

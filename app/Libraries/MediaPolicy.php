<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * One list of file types and the size limit for chat media, used by every channel
 * (WhatsApp, Instagram, Messenger) and by the media upload screen.
 */
final class MediaPolicy
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    public const ALLOWED_MIMES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'application/pdf',
        'audio/mpeg', 'audio/ogg', 'audio/aac', 'audio/mp4',
        'video/mp4', 'video/3gpp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/msword',
        'text/plain', 'text/csv',
    ];

    /** Error text when the file is not allowed, null when it is fine. */
    public static function check(string $mime, int $sizeBytes): ?string
    {
        $mime = strtolower(trim(explode(';', $mime)[0]));
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            return 'File type not allowed: ' . $mime;
        }
        if ($sizeBytes > self::MAX_BYTES) {
            return 'File exceeds ' . (int) (self::MAX_BYTES / 1048576) . 'MB limit.';
        }

        return null;
    }

    /** image | video | audio | document, from a mime type. */
    public static function typeOf(string $mime): string
    {
        $mime = strtolower($mime);
        foreach (['image', 'video', 'audio'] as $type) {
            if (str_starts_with($mime, $type . '/')) {
                return $type;
            }
        }

        return 'document';
    }
}

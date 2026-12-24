<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * One place for the Meta Graph / Marketing API version.
 * Override in .env with `metaGraph.version = v26.0`.
 * Versions saved in client or platform settings go through usable(): an older saved value
 * (v21.0, v25.0 ...) moves to the current version by itself, only a newer one is kept.
 */
class MetaGraph extends BaseConfig
{
    public string $version = 'v26.0';

    /** Oldest major version still served after 21 January 2027. */
    private const OLDEST = 22;

    public static function current(): string
    {
        $version = (string) (config(self::class)->version ?? 'v26.0');

        return self::isServed($version) ? $version : 'v26.0';
    }

    /** A newer version saved in settings, otherwise the current one. */
    public static function usable(?string $saved): string
    {
        $saved = trim((string) $saved);

        $newer = self::isServed($saved) && version_compare($saved, self::current(), '>');

        return $newer ? $saved : self::current();
    }

    public static function base(): string
    {
        return 'https://graph.facebook.com/' . self::current();
    }

    private static function isServed(string $version): bool
    {
        return preg_match('/^v(\d{1,2})\.\d$/', $version, $parts) === 1 && (int) $parts[1] >= self::OLDEST;
    }
}

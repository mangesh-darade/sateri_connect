<?php

declare(strict_types=1);

namespace App\Libraries;

use MaxMind\Db\Reader;
use Throwable;

/**
 * City and country of a public IP, read from the free DB-IP city lite file in writable/geo (no network call).
 * Empty text when the file is missing or the IP is private.
 */
class IpLocation
{
    public const FILE = WRITEPATH . 'geo/dbip-city-lite.mmdb';

    public static function lookup(string $ip): string
    {
        static $reader = null;
        static $cache  = [];

        if (isset($cache[$ip])) {
            return $cache[$ip];
        }
        $cache[$ip] = '';
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || ! is_file(self::FILE)) {
            return '';
        }

        try {
            if (! class_exists(Reader::class)) {
                require_once ROOTPATH . 'vendor/maxmind-db/reader/autoload.php'; // server without "composer install": the package folder is copied
            }
            $reader ??= new Reader(self::FILE);
            $record = $reader->get($ip);
        } catch (Throwable $e) {
            log_message('warning', 'IP location lookup failed: {msg}', ['msg' => $e->getMessage()]);

            return '';
        }
        if (! is_array($record)) {
            return '';
        }

        $parts = array_filter([
            (string) ($record['city']['names']['en'] ?? ''),
            (string) ($record['subdivisions'][0]['names']['en'] ?? ''),
            (string) ($record['country']['iso_code'] ?? ''),
        ], static fn (string $part): bool => $part !== '');

        return $cache[$ip] = implode(', ', array_unique($parts));
    }
}

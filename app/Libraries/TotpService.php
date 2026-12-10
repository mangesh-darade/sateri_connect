<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\UserModel;

/**
 * Two-factor login with an authenticator app (TOTP, RFC 6238: 6 digits, 30 seconds, SHA-1) and one-time recovery codes.
 * The secret is stored encrypted, recovery codes only as hashes, and a code is accepted once (the last used time step is kept).
 * Wrong codes are counted per user, so restarting the login cannot give more guesses.
 */
class TotpService
{
    public const ISSUER       = 'Sateri Connect';
    public const MAX_FAILS    = 5;
    public const LOCK_SECONDS = 900;
    public const RECOVERY_N   = 10;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * @param array<string, mixed> $user users row
     */
    public static function enabled(array $user): bool
    {
        return ! empty($user['totp_enabled_at']) && (string) ($user['totp_secret'] ?? '') !== '';
    }

    /** A new random secret, base32 (what the authenticator app asks for). */
    public function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits  = '';
        foreach (str_split($bytes) as $ch) {
            $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    public function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/' . rawurlencode(self::ISSUER . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode(self::ISSUER);
    }

    /**
     * The time step of a correct code (this one or the steps either side, for clock drift), or null.
     * A step not newer than $lastStep is refused, so a code cannot be used twice.
     */
    public function verify(string $secret, string $code, int $lastStep = 0): ?int
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        $key = $this->base32Decode($secret);
        if ($key === '') {
            return null;
        }
        $now = (int) floor(time() / 30);
        for ($step = $now - 1; $step <= $now + 1; $step++) {
            if ($step > $lastStep && hash_equals($this->codeFor($key, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Checks a login code (6 digits) or a recovery code for a user, and saves what it used. Returns 'ok', 'bad' or 'blocked'.
     *
     * @param array<string, mixed> $user users row with totp fields
     */
    public function attempt(array $user, string $code): string
    {
        $cache = cache();
        $fail  = 'totp_fail_' . md5((string) db_connect()->getDatabase()) . '_' . (int) $user['id'];
        $count = (int) $cache->get($fail);
        if ($count >= self::MAX_FAILS) {
            return 'blocked';
        }

        // Counted before the code is checked, so many guesses sent at the same moment cannot all slip under the limit.
        $cache->save($fail, $count + 1, self::LOCK_SECONDS);

        $code   = trim($code);
        $secret = (new EncryptionService())->decryptIfNeeded((string) ($user['totp_secret'] ?? ''));
        $users  = model(UserModel::class);

        if (preg_match('/^\d{6}$/', $code) === 1) {
            $step = $this->verify($secret, $code, (int) ($user['totp_last_step'] ?? 0));
            if ($step !== null) {
                $users->update((int) $user['id'], ['totp_last_step' => $step]);
                $cache->delete($fail);

                return 'ok';
            }
        } else {
            $hash   = hash('sha256', $this->normalizeRecovery($code));
            $hashes = json_decode((string) ($user['totp_recovery'] ?? ''), true);
            $hashes = is_array($hashes) ? $hashes : [];
            $at     = array_search($hash, $hashes, true);
            if ($at !== false) {
                unset($hashes[$at]);
                $users->update((int) $user['id'], ['totp_recovery' => json_encode(array_values($hashes))]);
                $cache->delete($fail);

                return 'ok';
            }
        }

        return 'bad';
    }

    /**
     * New recovery codes: the plain codes (shown once) and the JSON of their hashes (stored).
     *
     * @return array{plain: list<string>, stored: string}
     */
    public function newRecoveryCodes(): array
    {
        $plain  = [];
        $hashes = [];
        for ($i = 0; $i < self::RECOVERY_N; $i++) {
            $raw      = bin2hex(random_bytes(5));
            $plain[]  = substr($raw, 0, 5) . '-' . substr($raw, 5);
            $hashes[] = hash('sha256', $raw);
        }

        return ['plain' => $plain, 'stored' => (string) json_encode($hashes)];
    }

    private function normalizeRecovery(string $code): string
    {
        return strtolower(str_replace(['-', ' '], '', $code));
    }

    private function codeFor(string $key, int $step): string
    {
        $hash   = hash_hmac('sha1', pack('N*', 0) . pack('N*', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value  = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');
        $bits   = '';
        foreach (str_split($secret) as $ch) {
            $pos = strpos(self::ALPHABET, $ch);
            if ($pos === false) {
                return '';
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}

<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Libraries\EncryptionService;
use CodeIgniter\Database\Migration;

/**
 * The webhook verify tokens are now stored encrypted like the other secrets (SettingsService reads both forms).
 * This encrypts the values that are still plain text.
 */
class EncryptWebhookVerifyTokens extends Migration
{
    private const KEYS = ['meta_webhook_verify_token', 'cheerio_webhook_verify_token'];

    public function up(): void
    {
        $this->convert(true);
    }

    public function down(): void
    {
        $this->convert(false);
    }

    private function convert(bool $encrypt): void
    {
        if (! $this->db->tableExists('settings')) {
            return;
        }
        $service = new EncryptionService();
        $rows    = $this->db->table('settings')->whereIn('key', self::KEYS)->get()->getResultArray();
        foreach ($rows as $row) {
            $value = (string) ($row['value'] ?? '');
            if ($value === '') {
                continue;
            }
            $isEncrypted = $service->isEncrypted($value);
            if ($encrypt && ! $isEncrypted) {
                $new = $service->encryptIfNeeded($value);
            } elseif (! $encrypt && $isEncrypted) {
                $new = $service->decryptIfNeeded($value);
            } else {
                continue;
            }
            $this->db->table('settings')->where('id', $row['id'])->update(['value' => $new, 'is_encrypted' => $encrypt ? 1 : 0]);
        }
    }
}

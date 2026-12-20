<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * meta_pages: the Facebook Pages a client connected (lead forms, Messenger, Instagram).
 * The single Page kept in Settings (meta_page_id + meta_page_access_token) is copied in as the first row
 * and stays the default Page, so everything that reads the old settings keeps working.
 */
class CreateMetaPages extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('meta_pages')) {
            $this->forge->addField([
                'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'page_id'              => ['type' => 'VARCHAR', 'constraint' => 64],
                'name'                 => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true],
                // encrypted with EncryptionService, like the other tokens
                'access_token'         => ['type' => 'TEXT', 'null' => true],
                'instagram_account_id' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
                // active | disabled
                'status'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'active'],
                'subscribed_at'        => ['type' => 'DATETIME', 'null' => true],
                'created_at'           => ['type' => 'DATETIME', 'null' => true],
                'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('page_id', 'meta_pages_page_id');
            $this->forge->createTable('meta_pages', true);
        }

        $this->copyLegacyPage();
    }

    public function down(): void
    {
        $this->forge->dropTable('meta_pages', true);
    }

    private function copyLegacyPage(): void
    {
        if (! $this->db->tableExists('settings')) {
            return;
        }
        $get = fn (string $key): string => (string) ($this->db->table('settings')->select('value')->where('key', $key)->get()->getRowArray()['value'] ?? '');
        $pageId = trim($get('meta_page_id'));
        if ($pageId === '' || $this->db->table('meta_pages')->where('page_id', $pageId)->countAllResults() > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('meta_pages')->insert([
            'page_id'              => $pageId,
            // copied as stored: it is already encrypted when the setting is
            'access_token'         => $get('meta_page_access_token'),
            'instagram_account_id' => trim($get('meta_instagram_account_id')) ?: null,
            'status'               => 'active',
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
    }
}

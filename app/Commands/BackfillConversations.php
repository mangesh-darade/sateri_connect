<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\ConversationModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * One-off: old outbound messages (queue, keyword bot) were saved without a conversation and channel.
 * This gives each of them the conversation of its contact, so they show in the chat thread.
 *
 *   php spark messages:backfill-conversations -tenant acme
 *   php spark messages:backfill-conversations -tenant acme --dry-run
 *
 * Safe to run again: it only touches outbound rows that have no conversation.
 */
class BackfillConversations extends BaseCommand
{
    protected $group       = 'Sateri';
    protected $name        = 'messages:backfill-conversations';
    protected $description = 'Give old outbound messages their contact\'s conversation and channel.';
    protected $usage       = 'messages:backfill-conversations [-tenant <key>] [--dry-run]';

    public function run(array $params)
    {
        $tenant = (string) (CLI::getOption('tenant') ?? '');
        if ($tenant !== '') {
            \App\Libraries\TenantResolver::ensureFromPublicKey($tenant);
        }
        $dryRun = CLI::getOption('dry-run') !== null;

        $db            = db_connect();
        $conversations = model(ConversationModel::class);
        $contacts      = 0;
        $messages      = 0;
        $skipped       = [0]; // contacts that no longer exist: not looked at again

        do {
            $rows = $db->table('messages')
                ->select('contact_id, COUNT(*) AS total')
                ->where('direction', 'outbound')
                ->where('conversation_id', null)
                ->whereNotIn('contact_id', $skipped)
                ->groupBy('contact_id')
                ->limit(200)
                ->get()
                ->getResultArray();

            foreach ($rows as $row) {
                $contactId = (int) $row['contact_id'];
                $contact   = $db->table('contacts')->select('id, channel')->where('id', $contactId)->get()->getRowArray();
                if ($contact === null) {
                    $skipped[] = $contactId;
                    continue;
                }
                $channel = strtolower(trim((string) ($contact['channel'] ?? ''))) ?: 'whatsapp';
                $messages += (int) $row['total'];
                $contacts++;
                if ($dryRun) {
                    continue;
                }
                $conversation = $conversations->findOrCreateForContact($contactId, $channel);
                $db->table('messages')
                    ->where('contact_id', $contactId)
                    ->where('direction', 'outbound')
                    ->where('conversation_id', null)
                    ->update(['conversation_id' => (int) $conversation['id'], 'channel' => $channel]);
            }
        } while ($rows !== [] && ! $dryRun);

        CLI::write(($dryRun ? 'Would update ' : 'Updated ') . $messages . ' message(s) of ' . $contacts . ' contact(s).', 'green');

        return EXIT_SUCCESS;
    }
}

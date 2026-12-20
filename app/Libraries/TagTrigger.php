<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use Throwable;

/**
 * Fires the "tag_added" automation trigger when a contact really gets a new tag, from every place
 * that adds tags (panel, bulk, REST API, chat, keyword bot, automation step).
 * An automation that adds a tag can start another one; the chain stops at AutomationEngine::MAX_TRIGGER_DEPTH.
 */
final class TagTrigger
{
    /**
     * @param list<int> $tagIds only tags that were newly attached
     */
    public static function fire(int $contactId, array $tagIds, string $source = 'panel'): void
    {
        if ($contactId < 1 || $tagIds === []) {
            return;
        }
        $depth = AutomationEngine::triggerDepth();
        if ($depth >= AutomationEngine::MAX_TRIGGER_DEPTH) {
            log_message('warning', 'tag_added not fired for contact {c}: automation chain reached depth {d}.', ['c' => $contactId, 'd' => $depth]);

            return;
        }

        $contact = null;
        try {
            $contact = model(ContactModel::class)->find($contactId);
        } catch (Throwable) {
            // the flow still runs with the contact id
        }

        try {
            $engine = service('automationEngine');
            foreach (array_unique(array_map('intval', $tagIds)) as $tagId) {
                if ($tagId < 1) {
                    continue;
                }
                $engine->processTrigger('tag_added', [
                    'contact_id'     => $contactId,
                    'contact'        => $contact,
                    'tag_id'         => $tagId,
                    'source'         => $source,
                    '_trigger_depth' => $depth + 1,
                ]);
            }
        } catch (Throwable $e) {
            log_message('error', 'tag_added trigger failed: {msg}', ['msg' => $e->getMessage()]);
        }
    }
}

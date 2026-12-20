<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * "Campaign replied": a contact writes back within 72 hours of getting a campaign message.
 * Fires the campaign_replied trigger once per contact and campaign.
 */
class CampaignReplies
{
    public const WINDOW_HOURS = 72;

    /**
     * @param array<string, mixed> $context extra trigger data (message_id, content ...)
     *
     * @return bool true when the trigger was fired
     */
    public function onInbound(int $contactId, array $context = []): bool
    {
        $campaignId = $this->latestCampaignId($contactId);
        if ($campaignId === null) {
            return false;
        }

        $key = 'camp_replied_' . sha1((TenantContext::get() ?? 'default') . ':' . $campaignId . ':' . $contactId);
        try {
            if (cache($key)) {
                return false;
            }
            cache()->save($key, 1, self::WINDOW_HOURS * 3600);
        } catch (Throwable) {
            // no cache: still fire, the window is short
        }

        try {
            service('automationEngine')->processTrigger('campaign_replied', $context + [
                'contact_id'  => $contactId,
                'campaign_id' => $campaignId,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'campaign_replied trigger failed: {msg}', ['msg' => $e->getMessage()]);
        }

        return true;
    }

    /** Campaign of the newest campaign message this contact got in the last 72 hours. */
    protected function latestCampaignId(int $contactId): ?int
    {
        $row = db_connect()->table('messages')
            ->select('campaign_id')
            ->where('contact_id', $contactId)
            ->where('direction', 'outbound')
            ->where('campaign_id IS NOT NULL', null, false)
            ->where('created_at >=', date('Y-m-d H:i:s', time() - self::WINDOW_HOURS * 3600))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();

        $id = (int) ($row['campaign_id'] ?? 0);

        return $id > 0 ? $id : null;
    }
}

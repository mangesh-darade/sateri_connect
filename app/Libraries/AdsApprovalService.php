<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdCampaignHistoryModel;
use App\Models\AdCampaignModel;
use App\Models\AdSetModel;
use Throwable;

/**
 * Ads approval workflow and campaign history.
 *
 * When the client turns on "Campaigns need approval" (setting ads_require_approval) a draft goes
 * draft -> pending (submitted) -> approved -> launched. Someone with ads.approve, who is not the
 * person who submitted it, approves or rejects with a note. Editing a campaign sends it back to
 * draft. Every step, and every budget change, is added to ad_campaign_history.
 */
class AdsApprovalService
{
    public const SETTING_KEY = 'ads_require_approval';

    private AdCampaignModel $campaigns;
    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings  = $settings ?? service('settingsService');
        $this->campaigns = new AdCampaignModel();
    }

    public function required(): bool
    {
        return (string) $this->settings->get(self::SETTING_KEY, '0') === '1';
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function submit(int $campaignId, ?int $userId): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        if (! self::canSubmit($c)) {
            return $this->err(409, 'Only a draft that was never sent to Meta can be submitted for approval.');
        }

        $this->campaigns->update($campaignId, [
            'status'       => 'pending',
            'submitted_by' => $userId,
            'submitted_at' => date('Y-m-d H:i:s'),
            'approved_by'  => null,
            'approved_at'  => null,
            'last_error'   => null,
        ]);
        $this->record($campaignId, 'submitted', $userId, '', ['daily_budget_minor' => (int) $c['daily_budget_minor']]);
        log_activity('submit', 'ads', 'Ad campaign submitted for approval', ['campaign_id' => $campaignId]);

        return $this->ok('Sent for approval.');
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function approve(int $campaignId, ?int $userId, string $note): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        if ($c['status'] !== 'pending') {
            return $this->err(409, 'This campaign is not waiting for approval.');
        }
        if ($userId !== null && (int) ($c['submitted_by'] ?? 0) === $userId) {
            return $this->err(403, 'You submitted this campaign, so another person must approve it.');
        }

        // Only while it is still pending: a builder save in between resets it to draft and must win.
        $db = db_connect();
        $db->table('ad_campaigns')->where('id', $campaignId)->where('status', 'pending')
            ->update(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        if ($db->affectedRows() < 1) {
            return $this->err(409, 'The campaign changed while you were approving it. Reload and check it again.');
        }
        $this->record($campaignId, 'approved', $userId, $note, ['daily_budget_minor' => (int) $c['daily_budget_minor']]);
        log_activity('approve', 'ads', 'Ad campaign approved', ['campaign_id' => $campaignId]);

        return $this->ok('Campaign approved. It can now be launched.');
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function reject(int $campaignId, ?int $userId, string $note): array
    {
        $note = trim(strip_tags($note));
        if ($note === '') {
            return $this->err(422, 'Write why the campaign is rejected, so the creator can fix it.');
        }
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        if ($c['status'] !== 'pending') {
            return $this->err(409, 'This campaign is not waiting for approval.');
        }

        $db = db_connect();
        $db->table('ad_campaigns')->where('id', $campaignId)->where('status', 'pending')
            ->update(['status' => 'draft', 'last_error' => mb_substr('Not approved: ' . $note, 0, 255), 'updated_at' => date('Y-m-d H:i:s')]);
        if ($db->affectedRows() < 1) {
            return $this->err(409, 'The campaign changed while you were reviewing it. Reload and check it again.');
        }
        $this->record($campaignId, 'rejected', $userId, $note);
        log_activity('reject', 'ads', 'Ad campaign not approved', ['campaign_id' => $campaignId]);

        return $this->ok('Campaign sent back to the creator.');
    }

    /**
     * Campaigns with one of these statuses that use a saved audience, in the wizard or in an ad set.
     *
     * @param list<string> $statuses
     *
     * @return list<array<string, mixed>>
     */
    public function campaignsUsing(int $audienceId, array $statuses): array
    {
        new AdSetModel(); // creates the table on first use

        return db_connect()->query(
            'SELECT c.id, c.name, c.status, c.meta_campaign_id
               FROM ad_campaigns c
              WHERE c.status IN ?
                AND (c.audience_id = ? OR EXISTS (SELECT 1 FROM ad_sets s WHERE s.campaign_id = c.id AND s.audience_id = ?))',
            [$statuses, $audienceId, $audienceId]
        )->getResultArray();
    }

    /** The audience was changed: whoever approved (or is checking) a campaign that uses it saw other targeting. */
    public function resetForAudience(int $audienceId, string $audienceName, ?int $userId): int
    {
        $db    = db_connect();
        $count = 0;
        foreach ($this->campaignsUsing($audienceId, ['pending', 'approved']) as $c) {
            $db->table('ad_campaigns')->where('id', (int) $c['id'])->where('status', $c['status'])->update([
                'status'       => 'draft',
                'submitted_by' => null,
                'submitted_at' => null,
                'approved_by'  => null,
                'approved_at'  => null,
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
            if ($db->affectedRows() < 1) {
                continue;
            }
            $this->record((int) $c['id'], 'rejected', $userId, 'Audience "' . $audienceName . '" was changed after it was ' . $c['status'] . ': approval reset to draft.');
            $count++;
        }

        return $count;
    }

    /**
     * Newest first, with the user name.
     *
     * @return list<array<string, mixed>>
     */
    public function history(int $campaignId): array
    {
        new AdCampaignHistoryModel(); // creates the table on first use

        return db_connect()->query(
            'SELECT h.event, h.note, h.data, h.created_at, u.name AS user_name
               FROM ad_campaign_history h
               LEFT JOIN users u ON u.id = h.user_id
              WHERE h.campaign_id = ?
              ORDER BY h.id DESC
              LIMIT 100',
            [$campaignId]
        )->getResultArray();
    }

    /**
     * Add one history row. Never fails the caller: history is a record, not a gate.
     *
     * @param array<string, mixed> $data
     */
    public function record(int $campaignId, string $event, ?int $userId, string $note = '', array $data = []): void
    {
        try {
            (new AdCampaignHistoryModel())->insert([
                'campaign_id' => $campaignId,
                'event'       => $event,
                'user_id'     => $userId,
                'note'        => $note !== '' ? mb_substr(trim(strip_tags($note)), 0, 500) : null,
                'data'        => $data !== [] ? json_encode($data) : null,
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AdsApprovalService::record ' . $e::class . ' for campaign ' . $campaignId);
        }
    }

    /* ---------- Pure helpers ---------- */

    /** @param array<string, mixed> $campaign */
    public static function canSubmit(array $campaign): bool
    {
        $status = (string) ($campaign['status'] ?? '');

        return $status === 'draft' || ($status === 'error' && empty($campaign['meta_campaign_id']));
    }

    /**
     * Launch blocker of the approval rule, or null. A campaign already on Meta (paused, or a launch
     * that stopped half way) was approved before, so it is not asked again.
     *
     * @param array<string, mixed> $campaign
     */
    public static function launchProblem(array $campaign, bool $required): ?string
    {
        $status = (string) ($campaign['status'] ?? '');
        // A pending campaign waits for its approver even if the setting was turned off meanwhile.
        if ($status === 'pending') {
            return 'This campaign is waiting for approval.';
        }
        if (! $required) {
            return null;
        }
        if ($status === 'approved' || $status === 'paused' || ! empty($campaign['meta_campaign_id'])) {
            return null;
        }

        return 'Submit this campaign for approval before launching.';
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function ok(string $message): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message];
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function err(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }
}

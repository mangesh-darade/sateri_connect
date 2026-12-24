<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdLeadModel;
use Throwable;

/**
 * Lead form ads: keeps the Meta ids of every form lead (ad_leads) and reads the lead form picker.
 * The people themselves are contacts; there is no separate lead list.
 *
 * FacebookLeadService (the webhook) calls record() for every lead it handles; the row keeps the
 * Meta lead, form and ad ids, the local campaign they match and the contact the lead was saved to.
 * The same Meta lead id is stored once (unique key), so a repeated webhook adds nothing.
 */
class AdsLeadService
{
    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings = $settings ?? service('settingsService');
    }

    /**
     * Store one lead. Never throws: the lead itself is already handled by the caller.
     *
     * @param array<string, mixed> $lead leadgen_id, form_id, form_name, ad_id, campaign_id, campaign_name, ad_name, page_id, platform, contact_id, is_new
     */
    public function record(array $lead): void
    {
        $leadId = preg_replace('/\D+/', '', (string) ($lead['leadgen_id'] ?? '')) ?? '';
        if ($leadId === '' || strlen($leadId) > 40) {
            return;
        }

        try {
            new AdLeadModel(); // creates the table on first use
            $adId       = self::metaId((string) ($lead['ad_id'] ?? ''));
            $campaignId = self::metaId((string) ($lead['campaign_id'] ?? ''));
            $contactId  = (int) ($lead['contact_id'] ?? 0);

            db_connect()->table('ad_leads')->ignore(true)->insert([
                'leadgen_id'       => $leadId,
                'form_id'          => self::metaId((string) ($lead['form_id'] ?? '')) ?: null,
                'form_name'        => mb_substr(trim((string) ($lead['form_name'] ?? '')), 0, 191) ?: null,
                'meta_ad_id'       => $adId ?: null,
                'meta_campaign_id' => $campaignId ?: null,
                'campaign_name'    => mb_substr(trim((string) ($lead['campaign_name'] ?? '')), 0, 191) ?: null,
                'ad_name'          => mb_substr(trim((string) ($lead['ad_name'] ?? '')), 0, 191) ?: null,
                'page_id'          => self::metaId((string) ($lead['page_id'] ?? '')) ?: null,
                'platform'         => mb_substr(strtolower(trim((string) ($lead['platform'] ?? ''))), 0, 12) ?: null,
                'campaign_id'      => $this->localCampaign($adId, $campaignId),
                'contact_id'       => $contactId > 0 ? $contactId : null,
                'is_new_contact'   => ! empty($lead['is_new']) ? 1 : 0,
                'created_at'       => date('Y-m-d H:i:s'),
                'updated_at'       => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            log_message('error', 'AdsLeadService::record ' . $e::class . ' for lead ' . substr($leadId, -4));
        }
    }

    /**
     * Active instant forms of the Page chosen in Ad settings, read with that Page's token.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function pageForms(): array
    {
        $pageId = (new AdsSettings($this->settings))->pageId();
        if (! preg_match('/^\d{5,32}$/', $pageId)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Choose the Facebook Page in Ad settings first.'];
        }

        try {
            $api = new MetaPageMessagingAPI();
            if (! $api->usePage($pageId)) {
                return ['ok' => false, 'status' => 422, 'message' => 'This Page is not connected for lead forms. Connect it in Settings > Facebook Lead Ads first.'];
            }
            // Archived forms count in Meta's pages too, so read on until the list ends (at most 1000 forms)
            $query = ['fields' => 'id,name,status', 'limit' => 100];
            $rows  = [];
            for ($page = 0; $page < 10; $page++) {
                $res  = $api->request('GET', $pageId . '/leadgen_forms', $query);
                $rows = array_merge($rows, (array) ($res['data'] ?? []));
                $query['after'] = (string) ($res['paging']['cursors']['after'] ?? '');
                if ($query['after'] === '' || empty($res['paging']['next'])) {
                    break;
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'AdsLeadService::pageForms ' . $e::class);

            return ['ok' => false, 'status' => 502, 'message' => 'Meta did not return the lead forms. Check that the Page is connected with lead permissions, or type the form id.'];
        }

        $forms = [];
        foreach ($rows as $row) {
            $id     = (string) ($row['id'] ?? '');
            $status = strtoupper((string) ($row['status'] ?? 'ACTIVE'));
            if (preg_match('/^\d{5,32}$/', $id) && $status === 'ACTIVE') {
                $forms[] = ['id' => $id, 'name' => mb_substr(trim(strip_tags((string) ($row['name'] ?? ''))), 0, 150) ?: $id];
            }
        }

        return ['ok' => true, 'status' => 200, 'message' => $forms === [] ? 'No active lead form on this Page. Create one in Meta Ads Manager (Instant forms).' : 'OK', 'data' => ['forms' => $forms]];
    }

    /* ---------- Pure helpers ---------- */

    public static function metaId(string $id): string
    {
        $id = trim($id);

        return preg_match('/^\d{5,64}$/', $id) ? $id : '';
    }

    /** Local campaign of a Meta ad (wizard or builder ad), else of the Meta campaign. */
    private function localCampaign(string $adId, string $metaCampaignId): ?int
    {
        $db = db_connect();
        if ($adId !== '') {
            $row = $db->query('SELECT id FROM ad_campaigns WHERE meta_ad_id = ? LIMIT 1', [$adId])->getRowArray();
            if (! $row && $db->fieldExists('meta_ad_id', 'ad_creatives')) {
                $row = $db->query('SELECT campaign_id AS id FROM ad_creatives WHERE meta_ad_id = ? LIMIT 1', [$adId])->getRowArray();
            }
            if ($row) {
                return (int) $row['id'];
            }
        }
        if ($metaCampaignId !== '') {
            $row = $db->query('SELECT id FROM ad_campaigns WHERE meta_campaign_id = ? LIMIT 1', [$metaCampaignId])->getRowArray();
            if ($row) {
                return (int) $row['id'];
            }
        }

        return null;
    }
}

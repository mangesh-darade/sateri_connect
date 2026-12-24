<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdCampaignModel;
use App\Models\AdCreativeModel;
use App\Models\AdSetModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;
use Throwable;

/**
 * Ads > Campaign builder (advanced mode): one campaign with several ad sets, each with several ads.
 *
 * Saving is local only (a draft); nothing goes to Meta until Launch, and AdsService creates every
 * campaign, ad set and ad PAUSED first. The objective / destination table below is the one place
 * that decides which Meta optimisation goal, destination and call-to-action a choice maps to; the
 * screen gets the same table, so the browser cannot offer a pair the server refuses.
 */
class AdsBuilderService
{
    public const MAX_AD_SETS = 10;
    public const MAX_ADS     = 6;
    public const IMAGE_MAX   = 8388608; // 8 MB

    /** Our objective => Meta objective and the destinations it allows. */
    public const OBJECTIVES = [
        'awareness'  => ['label' => 'Awareness', 'meta' => 'OUTCOME_AWARENESS', 'destinations' => ['none']],
        'traffic'    => ['label' => 'Traffic', 'meta' => 'OUTCOME_TRAFFIC', 'destinations' => ['website', 'whatsapp', 'messenger']],
        'engagement' => ['label' => 'Engagement', 'meta' => 'OUTCOME_ENGAGEMENT', 'destinations' => ['whatsapp', 'messenger', 'instagram_direct', 'on_post']],
        'leads'      => ['label' => 'Leads', 'meta' => 'OUTCOME_LEADS', 'destinations' => ['lead_form', 'whatsapp']],
        'sales'      => ['label' => 'Sales', 'meta' => 'OUTCOME_SALES', 'destinations' => ['website']],
    ];

    /** Shown on the screen as not available, with the reason. */
    public const NOT_SUPPORTED = [
        'App promotion' => 'Needs a registered app (application id and store URL); not supported in this app.',
    ];

    /** Destination => Meta destination_type and the call-to-action buttons it allows. */
    public const DESTINATIONS = [
        'none'             => ['label' => 'No destination (reach people)', 'meta' => '', 'ctas' => ['LEARN_MORE']],
        'website'          => ['label' => 'Website', 'meta' => 'WEBSITE', 'ctas' => ['LEARN_MORE', 'SHOP_NOW', 'SIGN_UP', 'CONTACT_US', 'GET_QUOTE', 'APPLY_NOW', 'SUBSCRIBE', 'BOOK_TRAVEL', 'DOWNLOAD']],
        'whatsapp'         => ['label' => 'WhatsApp chat', 'meta' => 'WHATSAPP', 'ctas' => ['WHATSAPP_MESSAGE']],
        'messenger'        => ['label' => 'Messenger chat', 'meta' => 'MESSENGER', 'ctas' => ['MESSAGE_PAGE']],
        'instagram_direct' => ['label' => 'Instagram Direct', 'meta' => 'INSTAGRAM_DIRECT', 'ctas' => ['MESSAGE_PAGE']],
        'on_post'          => ['label' => 'Post engagement', 'meta' => 'ON_POST', 'ctas' => ['LEARN_MORE']],
        'lead_form'        => ['label' => 'Instant form (lead form)', 'meta' => 'ON_AD', 'ctas' => ['SIGN_UP', 'APPLY_NOW', 'GET_QUOTE', 'SUBSCRIBE', 'LEARN_MORE']],
    ];

    /** Website conversion events for Sales (ad set promoted_object.custom_event_type). */
    public const CONVERSION_EVENTS = ['PURCHASE', 'LEAD', 'COMPLETE_REGISTRATION', 'ADD_TO_CART', 'INITIATED_CHECKOUT'];

    /** Ad set bid strategies; the two caps need an amount (minor currency unit, like the budget). */
    public const BID_STRATEGIES = [
        'LOWEST_COST_WITHOUT_CAP'  => 'Highest volume (no cap)',
        'COST_CAP'                 => 'Cost per result goal (cost cap)',
        'LOWEST_COST_WITH_BID_CAP' => 'Bid cap (manual bidding)',
    ];

    /** Manual placements (Meta placement targeting). */
    public const PLATFORMS           = ['facebook', 'instagram', 'messenger', 'audience_network'];
    public const FACEBOOK_POSITIONS  = ['feed', 'marketplace', 'story', 'search', 'instream_video', 'facebook_reels', 'profile_feed', 'right_hand_column'];
    public const INSTAGRAM_POSITIONS = ['stream', 'story', 'explore', 'explore_home', 'reels', 'profile_feed', 'ig_search'];
    public const DEVICES             = ['mobile', 'desktop'];

    /** Our special category => Meta special_ad_categories value. */
    public const SPECIAL = [
        'credit'        => 'FINANCIAL_PRODUCTS_SERVICES',
        'employment'    => 'EMPLOYMENT',
        'housing'       => 'HOUSING',
        'social_issues' => 'ISSUES_ELECTIONS_POLITICS',
    ];

    private AdCampaignModel $campaigns;
    private AdSetModel $sets;
    private AdCreativeModel $ads;
    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings  = $settings ?? service('settingsService');
        $this->campaigns = new AdCampaignModel();
        $this->sets      = new AdSetModel();
        $this->ads       = new AdCreativeModel();
    }

    /**
     * The campaign as the builder screen edits it: campaign fields, ad sets, their ads.
     *
     * @return array<string, mixed>|null
     */
    public function load(int $campaignId): ?array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c || ($c['builder'] ?? 'simple') !== 'advanced') {
            return null;
        }

        $out = [
            'id'               => (int) $c['id'],
            'name'             => (string) $c['name'],
            'objective'        => (string) $c['objective'],
            'special_category' => (string) ($c['special_category'] ?? ''),
            'status'           => (string) $c['status'],
            'editable'         => self::isEditable($c),
            'is_mock'          => (int) ($c['is_mock'] ?? 0) === 1,
            'ad_sets'          => [],
        ];

        $sets = $this->sets->where('campaign_id', $campaignId)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
        $ads  = $this->ads->where('campaign_id', $campaignId)->where('ad_set_id IS NOT NULL')->orderBy('id', 'ASC')->findAll();
        foreach ($sets as $set) {
            $promoted = json_decode((string) ($set['promoted'] ?? ''), true) ?: [];
            $row      = [
                'id'               => (int) $set['id'],
                'name'             => (string) $set['name'],
                'audience_id'      => (int) ($set['audience_id'] ?? 0),
                'destination'      => (string) $set['destination'],
                'daily_budget'     => number_format((int) $set['daily_budget_minor'] / 100, 2, '.', ''),
                'budget_type'      => (string) ($set['budget_type'] ?? 'daily'),
                'lifetime_budget'  => number_format((int) ($set['lifetime_budget_minor'] ?? 0) / 100, 2, '.', ''),
                'bid_strategy'     => (string) ($set['bid_strategy'] ?? 'LOWEST_COST_WITHOUT_CAP'),
                'bid_amount'       => ! empty($set['bid_amount_minor']) ? number_format((int) $set['bid_amount_minor'] / 100, 2, '.', '') : '',
                'starts_on'        => $set['starts_at'] ? substr((string) $set['starts_at'], 0, 10) : '',
                'ends_on'          => $set['ends_at'] ? substr((string) $set['ends_at'], 0, 10) : '',
                'placements'       => json_decode((string) ($set['placements'] ?? ''), true) ?: ['mode' => 'advantage'],
                'lead_form_id'     => (string) ($promoted['lead_form_id'] ?? ''),
                'conversion_event' => (string) ($promoted['custom_event_type'] ?? ''),
                'ads'              => [],
            ];
            foreach ($ads as $ad) {
                if ((int) $ad['ad_set_id'] !== (int) $set['id']) {
                    continue;
                }
                $row['ads'][] = [
                    'id'           => (int) $ad['id'],
                    'name'         => (string) ($ad['name'] ?? ''),
                    'format'       => (string) ($ad['ad_format'] ?? 'image'),
                    'headline'     => (string) $ad['headline'],
                    'primary_text' => (string) $ad['primary_text'],
                    'description'  => (string) ($ad['description'] ?? ''),
                    'link_url'     => (string) ($ad['link_url'] ?? ''),
                    'cta'          => (string) $ad['cta'],
                    'post_id'      => (string) ($ad['post_external_id'] ?? ''),
                    'image_file'   => (string) ($ad['image_file'] ?? ''),
                ];
            }
            $out['ad_sets'][] = $row;
        }

        return $out;
    }

    /**
     * Save the builder as a draft. A new campaign when there is no id; an existing one only while it
     * is still a draft that never reached Meta (its ad sets and ads are written again).
     *
     * @param array<string, mixed> $in
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>, errors?: array<string, string>}
     */
    public function save(array $in, ?int $userId): array
    {
        $id = (int) ($in['id'] ?? 0);
        if ($id > 0) {
            $existing = $this->campaigns->find($id);
            if (! $existing || ($existing['builder'] ?? 'simple') !== 'advanced') {
                return $this->err(404, 'Campaign not found.');
            }
            if (! self::isEditable($existing)) {
                return $this->err(409, 'This campaign was already sent to Meta and cannot be edited. Duplicate it to make changes.');
            }
        }

        $audiences = [];
        foreach ((new AdsAudienceService($this->settings))->list(false) as $row) {
            $audiences[(int) $row['id']] = (string) ($row['special_category'] ?? '');
        }

        $result = self::validate($in, [
            'audiences'  => $audiences,
            'image_ok'   => fn (string $name): bool => $this->imagePath($name) !== null,
            'has_pixel'  => trim((string) $this->settings->get('ads_meta_pixel_id', '')) !== '',
        ]);
        if ($result['errors'] !== []) {
            return ['ok' => false, 'status' => 422, 'message' => reset($result['errors']), 'errors' => $result['errors']];
        }
        $plan = $result['plan'];

        $db   = db_connect();
        $lock = '';
        if ($id > 0) {
            // Same lock as AdsService::launch, so a draft cannot be rewritten while it is being launched.
            $lock = 'ad_launch_' . md5($db->getDatabase()) . '_' . $id;
            $got  = $db->query('SELECT GET_LOCK(?, 0) AS got', [$lock])->getRowArray();
            if ((int) ($got['got'] ?? 0) !== 1) {
                return $this->err(409, 'This campaign is being launched right now. Reload the page.');
            }
            $fresh = $this->campaigns->find($id);
            if (! $fresh || ! self::isEditable($fresh)) {
                $db->query('SELECT RELEASE_LOCK(?)', [$lock]);

                return $this->err(409, 'This campaign was already sent to Meta and cannot be edited. Duplicate it to make changes.');
            }
        }

        try {
            $result = $this->write($id, $plan, $userId);
        } finally {
            if ($lock !== '') {
                $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }

        if ($result['ok'] && isset($fresh)) {
            $history = new AdsApprovalService($this->settings);
            if ((int) $fresh['daily_budget_minor'] !== (int) $plan['daily_budget_minor']) {
                $history->record($id, 'budget', $userId, 'Daily budget changed in the builder', ['from' => (int) $fresh['daily_budget_minor'], 'to' => (int) $plan['daily_budget_minor']]);
            }
            if (self::isTestLaunch($fresh)) {
                $history->record($id, 'rejected', $userId, 'Edited after a test launch: back to draft.');
            } elseif (in_array($fresh['status'], ['pending', 'approved'], true)) {
                $history->record($id, 'rejected', $userId, 'Edited after it was ' . $fresh['status'] . ': approval reset to draft.');
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $plan validated builder plan
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    private function write(int $id, array $plan, ?int $userId): array
    {
        $db = db_connect();
        $db->transStart();

        $campaignRow = [
            'name'               => $plan['name'],
            'objective'          => $plan['objective'],
            'builder'            => 'advanced',
            'special_category'   => $plan['special_category'] !== '' ? $plan['special_category'] : null,
            'daily_budget_minor' => $plan['daily_budget_minor'],
            'currency'           => self::currency((string) $this->settings->get('ads_meta_currency', '')),
            'starts_at'          => $plan['starts_at'],
            'ends_at'            => $plan['ends_at'],
            'status'             => 'draft',
            'last_error'         => null,
            'submitted_by'       => null,
            'submitted_at'       => null,
            'approved_by'        => null,
            'approved_at'        => null,
        ];
        if ($id > 0) {
            // Forget a test launch: the changed campaign has to be launched again (only mock ids get here)
            $campaignRow['is_mock']          = 0;
            $campaignRow['meta_campaign_id'] = null;
            $campaignRow['meta_adset_id']    = null;
            $campaignRow['meta_ad_id']       = null;
            $this->campaigns->update($id, $campaignRow);
            $this->ads->where('campaign_id', $id)->where('ad_set_id IS NOT NULL')->delete();
            $this->sets->where('campaign_id', $id)->delete();
        } else {
            $campaignRow['created_by'] = $userId;
            $campaignRow['is_mock']    = 0;
            $id                        = (int) $this->campaigns->insert($campaignRow, true);
        }

        foreach ($plan['ad_sets'] as $order => $set) {
            $setId = (int) $this->sets->insert([
                'campaign_id'        => $id,
                'name'               => $set['name'],
                'audience_id'        => $set['audience_id'],
                'destination'        => $set['destination'],
                'optimization_goal'  => $set['optimization_goal'],
                'budget_type'        => $set['budget_type'],
                'daily_budget_minor' => $set['daily_budget_minor'],
                'lifetime_budget_minor' => $set['lifetime_budget_minor'],
                'bid_strategy'       => $set['bid_strategy'],
                'bid_amount_minor'   => $set['bid_amount_minor'],
                'starts_at'          => $set['starts_at'],
                'ends_at'            => $set['ends_at'],
                'placements'         => json_encode($set['placements']),
                'promoted'           => json_encode($set['promoted']),
                'sort_order'         => $order,
            ], true);
            foreach ($set['ads'] as $ad) {
                $this->ads->insert([
                    'campaign_id'      => $id,
                    'ad_set_id'        => $setId,
                    'name'             => $ad['name'],
                    'ad_format'        => $ad['format'],
                    'headline'         => $ad['headline'],
                    'primary_text'     => $ad['primary_text'],
                    'description'      => $ad['description'] !== '' ? $ad['description'] : null,
                    'link_url'         => $ad['link_url'] !== '' ? $ad['link_url'] : null,
                    'cta'              => $ad['cta'],
                    'post_external_id' => $ad['post_id'] !== '' ? $ad['post_id'] : null,
                    'image_file'       => $ad['image_file'] !== '' ? $ad['image_file'] : null,
                    'is_selected'      => 0,
                    'ai_generated'     => 0,
                ]);
            }
        }

        $db->transComplete();
        if (! $db->transStatus()) {
            log_message('error', 'AdsBuilderService::save transaction failed for campaign ' . $id);

            return $this->err(500, 'The campaign could not be saved. Try again.');
        }

        log_activity('save_draft', 'ads', 'Advanced ad campaign saved as draft', [
            'campaign_id' => $id,
            'ad_sets'     => count($plan['ad_sets']),
            'daily_budget_minor' => $plan['daily_budget_minor'],
        ]);

        return $this->ok('Draft saved. Nothing was sent to Meta.', ['id' => $id]);
    }

    /**
     * Copy a campaign (simple or advanced) as a new draft. Meta ids are not copied.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function duplicate(int $campaignId, ?int $userId): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }

        $db = db_connect();
        $db->transStart();

        $copy = [];
        foreach (['objective', 'builder', 'website_url', 'brief', 'audience', 'audience_id', 'special_category', 'daily_budget_minor', 'currency', 'starts_at', 'ends_at', 'source_target_id'] as $field) {
            $copy[$field] = $c[$field] ?? null;
        }
        $copy['builder']    = $copy['builder'] ?: 'simple';
        $copy['name']       = mb_substr('Copy of ' . $c['name'], 0, 150);
        $copy['status']     = 'draft';
        $copy['is_mock']    = 0;
        $copy['created_by'] = $userId;
        $newId              = (int) $this->campaigns->insert($copy, true);

        $setMap = [];
        foreach ($this->sets->where('campaign_id', $campaignId)->findAll() as $set) {
            $oldSetId = (int) $set['id'];
            unset($set['id'], $set['created_at'], $set['updated_at']);
            $set['campaign_id']   = $newId;
            $set['meta_adset_id'] = null;
            $set['last_error']    = null;
            $setMap[$oldSetId]    = (int) $this->sets->insert($set, true);
        }
        foreach ($this->ads->where('campaign_id', $campaignId)->findAll() as $ad) {
            unset($ad['id'], $ad['created_at'], $ad['updated_at']);
            $ad['campaign_id']      = $newId;
            $ad['ad_set_id']        = $ad['ad_set_id'] !== null ? ($setMap[(int) $ad['ad_set_id']] ?? null) : null;
            $ad['meta_creative_id'] = null;
            $ad['meta_ad_id']       = null;
            $ad['image_hash']       = null;
            if ($ad['ad_set_id'] === null && ($c['builder'] ?? 'simple') === 'advanced') {
                continue;
            }
            $this->ads->insert($ad);
        }

        $db->transComplete();
        if (! $db->transStatus()) {
            log_message('error', 'AdsBuilderService::duplicate transaction failed for campaign ' . $campaignId);

            return $this->err(500, 'The campaign could not be copied. Try again.');
        }

        log_activity('duplicate', 'ads', 'Ad campaign duplicated', ['campaign_id' => $campaignId, 'new_campaign_id' => $newId]);

        return $this->ok('Copy saved as a draft.', ['id' => $newId, 'builder' => $copy['builder']]);
    }

    /**
     * Store an ad image for this client. JPG or PNG, up to 8 MB, at least 500 x 500 pixels.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function uploadImage(?UploadedFile $file): array
    {
        if ($file === null || ! $file->isValid()) {
            return $this->err(422, 'Choose an image to upload.');
        }
        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return $this->err(422, 'Use a JPG or PNG image.');
        }
        if ((int) $file->getSize() > self::IMAGE_MAX) {
            return $this->err(422, 'The image is larger than 8 MB.');
        }
        $size = @getimagesize($file->getTempName());
        if (! is_array($size) || $size[0] < 500 || $size[1] < 500) {
            return $this->err(422, 'The image must be at least 500 x 500 pixels (1080 x 1080 works best).');
        }

        $name = bin2hex(random_bytes(16)) . ($mime === 'image/png' ? '.png' : '.jpg');
        try {
            $file->move($this->imageDir(), $name);
        } catch (Throwable $e) {
            log_message('error', 'AdsBuilderService::uploadImage ' . $e::class);

            return $this->err(500, 'The image could not be stored.');
        }
        log_activity('upload', 'ads', 'Ad image uploaded', ['file' => $name]);

        return $this->ok('Image uploaded.', ['file' => $name, 'width' => $size[0], 'height' => $size[1]]);
    }

    /** Full path of a stored ad image of this client, or null when the name is not one of ours. */
    public function imagePath(string $name): ?string
    {
        if (! preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $name)) {
            return null;
        }
        $path = $this->imageDir() . $name;

        return is_file($path) ? $path : null;
    }

    /**
     * Daily amount of all ad sets together if the campaign is launched now. A lifetime budget is spread
     * over the days that are left; what a paused campaign already spent is taken off first.
     *
     * @param array<string, mixed> $campaign
     */
    public function launchDaily(array $campaign): int
    {
        $sets     = $this->sets->where('campaign_id', (int) $campaign['id'])->findAll();
        $lifetime = 0;
        $allLife  = true;
        foreach ($sets as $set) {
            if (($set['budget_type'] ?? 'daily') === 'lifetime') {
                $lifetime += (int) $set['lifetime_budget_minor'];
            } else {
                $allLife = false;
            }
        }

        $spent = 0;
        // Spend is stored per campaign, so it can only be taken off when every ad set has a lifetime budget.
        if ($allLife && $lifetime > 0 && ! empty($campaign['meta_campaign_id'])) {
            $row   = db_connect()->query('SELECT COALESCE(SUM(spend_minor), 0) AS spent FROM ad_metrics_daily WHERE campaign_id = ?', [(int) $campaign['id']])->getRowArray();
            $spent = min($lifetime, (int) ($row['spent'] ?? 0));
        }

        $total = 0;
        foreach ($sets as $set) {
            $budget = (int) $set['lifetime_budget_minor'];
            if ($spent > 0) {
                $budget -= (int) floor($spent * $budget / $lifetime);
            }
            $total += self::dailyEquivalent((string) ($set['budget_type'] ?? 'daily'), (int) $set['daily_budget_minor'], $budget, $set['starts_at'], $set['ends_at'], time());
        }

        return $total;
    }

    /**
     * Launch blockers of an advanced campaign, most important first.
     *
     * @param array<string, mixed> $campaign
     *
     * @return list<string>
     */
    public function launchProblems(array $campaign, bool $live): array
    {
        $problems = [];
        $sets     = $this->sets->where('campaign_id', (int) $campaign['id'])->orderBy('sort_order', 'ASC')->findAll();
        if ($sets === []) {
            return ['Add at least one ad set.'];
        }

        $budget = (new AdsBudgetGuard($this->settings))->check($this->launchDaily($campaign));
        if (! $budget['ok']) {
            $problems[] = 'All ad sets together: ' . $budget['message'];
        }

        $audiences = new AdsAudienceService($this->settings);
        $adsSettings = new AdsSettings($this->settings);
        $pageId      = $adsSettings->pageId();
        $whatsapp    = $adsSettings->whatsappNumber();
        $pixel     = trim((string) $this->settings->get('ads_meta_pixel_id', ''));
        // The Instagram id is only known after "Connect with Facebook"; a token typed by hand is not checked here.
        $noInstagram = $adsSettings->instagramId() === ''
            && trim((string) $this->settings->get('ads_meta_connected_at', '')) !== '';
        foreach ($sets as $set) {
            $label = 'Ad set "' . $set['name'] . '": ';
            if (empty($set['audience_id']) || $audiences->targetingFor((int) $set['audience_id']) === null) {
                $problems[] = $label . 'its saved audience was archived or removed. Pick another audience.';
            } elseif ($mismatch = $audiences->launchProblem((int) $set['audience_id'], $campaign['special_category'] ?? null)) {
                $problems[] = $label . $mismatch;
            }
            // Only for an ad set still to be created on Meta; resuming one that runs there is not blocked.
            if (empty($set['meta_adset_id']) && ! self::isTestLaunch($campaign) && AdsService::endTooSoon($set['starts_at'] ?? null, $set['ends_at'] ?? null, time())) {
                $problems[] = $label . AdsService::END_TOO_SOON;
            }
            $promoted = json_decode((string) ($set['promoted'] ?? ''), true) ?: [];
            if ($live) {
                if ($pageId === '') {
                    $problems[] = 'Connect a Facebook Page in Ad settings.';
                }
                if ($set['destination'] === 'whatsapp' && $whatsapp === '') {
                    $problems[] = $label . 'set the WhatsApp number in Ad settings.';
                }
                if ($set['destination'] === 'instagram_direct' && $noInstagram) {
                    $problems[] = $label . 'Instagram Direct needs an Instagram account linked to your Facebook Page. Link it, then connect again in Ad settings > Meta connection.';
                }
                if ($campaign['objective'] === 'sales' && $pixel === '') {
                    $problems[] = $label . 'Sales needs a pixel. Pick one in Ad settings > Meta connection.';
                }
                if ($set['destination'] === 'lead_form' && empty($promoted['lead_form_id'])) {
                    $problems[] = $label . 'enter the instant form id.';
                }
            }

            $ads = $this->ads->where('ad_set_id', (int) $set['id'])->findAll();
            if ($ads === []) {
                $problems[] = $label . 'add at least one ad.';
            }
            foreach ($ads as $ad) {
                if (preg_match('/\[[^\]]+\]/', $ad['headline'] . ' ' . $ad['primary_text'])) {
                    $problems[] = $label . 'replace the [placeholder] text in ad "' . $ad['name'] . '".';
                }
                if (($ad['ad_format'] ?? '') === 'image' && empty($ad['image_hash']) && $this->imagePath((string) $ad['image_file']) === null) {
                    $problems[] = $label . 'the image of ad "' . $ad['name'] . '" is missing. Upload it again.';
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /* ---------- Pure helpers (tested without a database or Meta) ---------- */

    /** Meta optimisation goal for an objective and destination. */
    public static function goalFor(string $objective, string $destination): string
    {
        if ($objective === 'awareness') {
            return 'REACH';
        }
        if ($objective === 'traffic') {
            return $destination === 'website' ? 'LANDING_PAGE_VIEWS' : 'LINK_CLICKS';
        }
        if ($objective === 'sales') {
            return 'OFFSITE_CONVERSIONS';
        }
        if ($destination === 'lead_form') {
            return 'LEAD_GENERATION';
        }
        if ($destination === 'on_post') {
            return 'POST_ENGAGEMENT';
        }

        return 'CONVERSATIONS';
    }

    /** @param array<string, mixed> $campaign */
    public static function isEditable(array $campaign): bool
    {
        $status = (string) ($campaign['status'] ?? '');

        // A test launch created nothing on Meta, so it can be changed too (saving makes it a draft again).
        if (self::isTestLaunch($campaign)) {
            return in_array($status, ['draft', 'pending', 'approved', 'error', 'active', 'paused'], true);
        }

        // pending / approved are not on Meta yet; editing them sends them back to draft.
        return empty($campaign['meta_campaign_id']) && in_array($status, ['draft', 'pending', 'approved', 'error'], true);
    }

    /** @param array<string, mixed> $campaign */
    public static function isTestLaunch(array $campaign): bool
    {
        return (int) ($campaign['is_mock'] ?? 0) === 1 && str_starts_with((string) ($campaign['meta_campaign_id'] ?? ''), 'mock_');
    }

    /**
     * Daily amount used for the limits: the daily budget, or a lifetime budget spread over its days.
     */
    public static function dailyEquivalent(string $type, int $dailyMinor, int $lifetimeMinor, ?string $startsAt, ?string $endsAt, int $now): int
    {
        if ($type !== 'lifetime') {
            return $dailyMinor;
        }
        // "Today" is the day in the app timezone, like the stored start and end dates.
        $today = strtotime((new DateTimeImmutable('@' . $now))->setTimezone(AppDateTime::appZone())->format('Y-m-d 00:00:00'));
        $start = $startsAt !== null ? (int) strtotime($startsAt) : $today;
        $end   = $endsAt !== null ? (int) strtotime($endsAt) : 0;
        $days  = max(1, (int) ceil(($end - max($start, $today)) / 86400));

        return (int) ceil($lifetimeMinor / $days);
    }

    /**
     * Check and normalise what the builder sent.
     *
     * @param array<string, mixed> $in
     * @param array{audiences: array<int, string>, image_ok: callable, has_pixel: bool} $ctx
     *
     * @return array{errors: array<string, string>, plan: array<string, mixed>}
     */
    public static function validate(array $in, array $ctx): array
    {
        $errors    = [];
        $name      = trim(strip_tags((string) ($in['name'] ?? '')));
        $objective = (string) ($in['objective'] ?? '');
        $special   = (string) ($in['special_category'] ?? '');

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Enter a campaign name (up to 150 characters).';
        }
        if (! isset(self::OBJECTIVES[$objective])) {
            $errors['objective'] = 'Choose a campaign objective.';
        }
        if ($special !== '' && ! isset(self::SPECIAL[$special])) {
            $errors['special_category'] = 'Unknown special ad category.';
        }

        $rawSets = is_array($in['ad_sets'] ?? null) ? array_values($in['ad_sets']) : [];
        if ($rawSets === []) {
            $errors['ad_sets'] = 'Add at least one ad set.';
        }
        if (count($rawSets) > self::MAX_AD_SETS) {
            $errors['ad_sets'] = 'A campaign can have up to ' . self::MAX_AD_SETS . ' ad sets here.';
        }

        $sets    = [];
        $total   = 0;
        $starts  = [];
        $ends    = [];
        $openEnd = false;
        foreach (array_slice($rawSets, 0, self::MAX_AD_SETS) as $i => $raw) {
            $raw   = is_array($raw) ? $raw : [];
            $key   = 'ad_sets.' . $i;
            $label = 'Ad set ' . ($i + 1) . ': ';
            $set   = self::validateSet($raw, $objective, $special, $ctx, $key, $label, $errors);
            if ($set === null) {
                continue;
            }
            $total += $set['daily_budget_minor'];
            $starts[] = $set['starts_at'] ?? date('Y-m-d 00:00:00');
            if ($set['ends_at'] === null) {
                $openEnd = true;
            } else {
                $ends[] = $set['ends_at'];
            }
            $sets[] = $set;
        }

        return [
            'errors' => $errors,
            'plan'   => [
                'name'               => $name,
                'objective'          => $objective,
                'special_category'   => $special,
                'daily_budget_minor' => $total,
                'starts_at'          => $starts !== [] ? min($starts) : null,
                'ends_at'            => (! $openEnd && $ends !== []) ? max($ends) : null,
                'ad_sets'            => $sets,
            ],
        ];
    }

    /**
     * @param array<string, mixed>  $raw
     * @param array<string, mixed>  $ctx
     * @param array<string, string> $errors
     *
     * @return array<string, mixed>|null
     */
    private static function validateSet(array $raw, string $objective, string $special, array $ctx, string $key, string $label, array &$errors): ?array
    {
        $name        = trim(strip_tags((string) ($raw['name'] ?? '')));
        $audienceId  = (int) ($raw['audience_id'] ?? 0);
        $destination = (string) ($raw['destination'] ?? '');
        $budgetType  = (string) ($raw['budget_type'] ?? 'daily') === 'lifetime' ? 'lifetime' : 'daily';
        $budget      = (int) round(((float) str_replace(',', '', (string) ($raw['daily_budget'] ?? '0'))) * 100);
        $lifetime    = (int) round(((float) str_replace(',', '', (string) ($raw['lifetime_budget'] ?? '0'))) * 100);
        $bidStrategy = (string) ($raw['bid_strategy'] ?? 'LOWEST_COST_WITHOUT_CAP');
        $bidAmount   = (int) round(((float) str_replace(',', '', (string) ($raw['bid_amount'] ?? '0'))) * 100);
        $startsOn    = (string) ($raw['starts_on'] ?? '');
        $endsOn      = (string) ($raw['ends_on'] ?? '');

        if ($name === '' || mb_strlen($name) > 150) {
            $errors[$key . '.name'] = $label . 'enter a name.';
        }
        if (! isset($ctx['audiences'][$audienceId])) {
            $errors[$key . '.audience_id'] = $label . 'pick a saved audience (Ads > Audiences).';
        } elseif (AdsAudienceService::categoryMismatch($special !== '' ? $special : null, $ctx['audiences'][$audienceId])) {
            $errors[$key . '.audience_id'] = $label . 'the audience was made for another special ad category than this campaign.';
        }
        $allowed = self::OBJECTIVES[$objective]['destinations'] ?? [];
        if (! in_array($destination, $allowed, true)) {
            $errors[$key . '.destination'] = $label . 'choose where people go (not allowed for this objective).';
        }
        if ($budgetType === 'daily' && $budget <= 0) {
            $errors[$key . '.daily_budget'] = $label . 'enter a daily budget greater than zero.';
        }
        if ($budgetType === 'lifetime') {
            if ($lifetime <= 0) {
                $errors[$key . '.lifetime_budget'] = $label . 'enter a lifetime budget greater than zero.';
            }
            if ($endsOn === '') {
                $errors[$key . '.ends_on'] = $label . 'a lifetime budget needs an end date.';
            }
        }
        if (! isset(self::BID_STRATEGIES[$bidStrategy])) {
            $errors[$key . '.bid_strategy'] = $label . 'choose a bid strategy.';
        } elseif ($bidStrategy !== 'LOWEST_COST_WITHOUT_CAP' && $bidAmount <= 0) {
            $errors[$key . '.bid_amount'] = $label . 'enter the cap amount for this bid strategy.';
        }
        foreach (['starts_on' => $startsOn, 'ends_on' => $endsOn] as $field => $value) {
            if ($value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $errors[$key . '.' . $field] = $label . 'use a valid date.';
            }
        }
        if ($startsOn !== '' && $endsOn !== '' && $endsOn <= $startsOn) {
            $errors[$key . '.ends_on'] = $label . 'the end date must be after the start date.';
        }

        $placements = self::placements(is_array($raw['placements'] ?? null) ? $raw['placements'] : []);
        if (is_string($placements)) {
            $errors[$key . '.placements'] = $label . $placements;
            $placements = ['mode' => 'advantage'];
        }

        $promoted = [];
        if ($destination === 'lead_form') {
            $form = trim((string) ($raw['lead_form_id'] ?? ''));
            if ($form !== '' && ! preg_match('/^\d{5,32}$/', $form)) {
                $errors[$key . '.lead_form_id'] = $label . 'the instant form id must be digits only.';
            }
            $promoted['lead_form_id'] = $form;
        }
        if ($objective === 'sales') {
            $event = (string) ($raw['conversion_event'] ?? 'PURCHASE');
            if (! in_array($event, self::CONVERSION_EVENTS, true)) {
                $errors[$key . '.conversion_event'] = $label . 'choose the conversion event.';
            }
            if (empty($ctx['has_pixel'])) {
                $errors[$key . '.conversion_event'] = $label . 'Sales needs a pixel. Pick one in Ad settings > Meta connection first.';
            }
            $promoted['custom_event_type'] = $event;
        }

        $rawAds = is_array($raw['ads'] ?? null) ? array_values($raw['ads']) : [];
        if ($rawAds === []) {
            $errors[$key . '.ads'] = $label . 'add at least one ad.';
        }
        if (count($rawAds) > self::MAX_ADS) {
            $errors[$key . '.ads'] = $label . 'up to ' . self::MAX_ADS . ' ads per ad set.';
        }
        $ads = [];
        foreach (array_slice($rawAds, 0, self::MAX_ADS) as $j => $rawAd) {
            $ad = self::validateAd(is_array($rawAd) ? $rawAd : [], $destination, $ctx, $key . '.ads.' . $j, $label . 'ad ' . ($j + 1) . ': ', $errors);
            if ($ad !== null) {
                $ads[] = $ad;
            }
        }

        return [
            'name'               => mb_substr($name, 0, 150),
            'audience_id'        => $audienceId,
            'destination'        => $destination,
            'optimization_goal'  => self::goalFor($objective, $destination),
            'budget_type'        => $budgetType,
            // For a lifetime budget this is its daily share, so the daily and monthly limits still apply.
            'daily_budget_minor' => max(0, self::dailyEquivalent($budgetType, $budget, $lifetime, $startsOn !== '' ? $startsOn . ' 00:00:00' : null, $endsOn !== '' ? $endsOn . ' 23:59:59' : null, time())),
            'lifetime_budget_minor' => $budgetType === 'lifetime' ? max(0, $lifetime) : 0,
            'bid_strategy'       => isset(self::BID_STRATEGIES[$bidStrategy]) ? $bidStrategy : 'LOWEST_COST_WITHOUT_CAP',
            'bid_amount_minor'   => $bidStrategy !== 'LOWEST_COST_WITHOUT_CAP' && $bidAmount > 0 ? $bidAmount : null,
            'starts_at'          => $startsOn !== '' ? $startsOn . ' 00:00:00' : null,
            'ends_at'            => $endsOn !== '' ? $endsOn . ' 23:59:59' : null,
            'placements'         => $placements,
            'promoted'           => $promoted,
            'ads'                => $ads,
        ];
    }

    /**
     * @param array<string, mixed>  $raw
     * @param array<string, mixed>  $ctx
     * @param array<string, string> $errors
     *
     * @return array<string, string>|null
     */
    private static function validateAd(array $raw, string $destination, array $ctx, string $key, string $label, array &$errors): ?array
    {
        $ad = [
            'name'         => mb_substr(trim(strip_tags((string) ($raw['name'] ?? ''))), 0, 150),
            'format'       => (string) ($raw['format'] ?? 'image'),
            'headline'     => trim(strip_tags((string) ($raw['headline'] ?? ''))),
            'primary_text' => trim(strip_tags((string) ($raw['primary_text'] ?? ''))),
            'description'  => trim(strip_tags((string) ($raw['description'] ?? ''))),
            'link_url'     => trim((string) ($raw['link_url'] ?? '')),
            'cta'          => (string) ($raw['cta'] ?? ''),
            'post_id'      => trim((string) ($raw['post_id'] ?? '')),
            'image_file'   => trim((string) ($raw['image_file'] ?? '')),
        ];

        if ($ad['name'] === '') {
            $errors[$key . '.name'] = $label . 'enter a name.';
        }
        if (! in_array($ad['format'], ['image', 'post'], true)) {
            $errors[$key . '.format'] = $label . 'choose an image or an existing post.';
        }
        if ($ad['format'] === 'post') {
            if (! preg_match('/^\d{5,32}_\d{5,32}$/', $ad['post_id'])) {
                $errors[$key . '.post_id'] = $label . 'enter the post id as <page id>_<post id>.';
            }
            $ad['image_file'] = '';
        } else {
            $ad['post_id'] = '';
            if (! ($ctx['image_ok'])($ad['image_file'])) {
                $errors[$key . '.image_file'] = $label . 'upload an image.';
            }
        }
        if ($ad['headline'] === '' || mb_strlen($ad['headline']) > 100) {
            $errors[$key . '.headline'] = $label . 'enter a headline (up to 100 characters).';
        }
        if ($ad['primary_text'] === '' || mb_strlen($ad['primary_text']) > 500) {
            $errors[$key . '.primary_text'] = $label . 'enter the main text (up to 500 characters).';
        }
        if (mb_strlen($ad['description']) > 150) {
            $errors[$key . '.description'] = $label . 'the description is too long (150 characters).';
        }
        if ($destination === 'website') {
            if (! filter_var($ad['link_url'], FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $ad['link_url']) || mb_strlen($ad['link_url']) > 500) {
                $errors[$key . '.link_url'] = $label . 'enter the website address (https://...).';
            }
        } else {
            $ad['link_url'] = '';
        }
        $ctas = self::DESTINATIONS[$destination]['ctas'] ?? [];
        if (! in_array($ad['cta'], $ctas, true)) {
            $ad['cta'] = $ctas[0] ?? 'LEARN_MORE';
        }

        return $ad;
    }

    /**
     * Advantage+ placements (Meta decides) or a manual list. Returns an error text when invalid.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|string
     */
    public static function placements(array $raw): array|string
    {
        if (($raw['mode'] ?? 'advantage') !== 'manual') {
            return ['mode' => 'advantage'];
        }

        $pick = static function (mixed $values, array $allowed): array {
            $out = [];
            foreach ((array) $values as $value) {
                if (in_array($value, $allowed, true) && ! in_array($value, $out, true)) {
                    $out[] = $value;
                }
            }

            return $out;
        };

        $platforms = $pick($raw['publisher_platforms'] ?? [], self::PLATFORMS);
        if ($platforms === []) {
            return 'choose at least one placement platform.';
        }
        if ($platforms === ['audience_network']) {
            return 'Audience Network cannot be used on its own.';
        }

        $out = ['mode' => 'manual', 'publisher_platforms' => $platforms];
        $devices = $pick($raw['device_platforms'] ?? [], self::DEVICES);
        if ($devices !== []) {
            $out['device_platforms'] = $devices;
        }
        if (in_array('facebook', $platforms, true)) {
            // Removed by Meta; keep the choice as Reels so it does not turn into "all positions".
            $fb = $pick(str_replace('video_feeds', 'facebook_reels', (array) ($raw['facebook_positions'] ?? [])), self::FACEBOOK_POSITIONS);
            if ($fb !== []) {
                $out['facebook_positions'] = $fb;
            }
        }
        if (in_array('instagram', $platforms, true)) {
            $ig = $pick($raw['instagram_positions'] ?? [], self::INSTAGRAM_POSITIONS);
            if ($ig !== []) {
                $out['instagram_positions'] = $ig;
            }
        }

        return $out;
    }

    /**
     * Meta targeting of an ad set: the saved audience plus manual placements.
     *
     * @param array<string, mixed> $targeting
     * @param array<string, mixed> $placements
     *
     * @return array<string, mixed>
     */
    public static function withPlacements(array $targeting, array $placements): array
    {
        if (($placements['mode'] ?? '') !== 'manual') {
            return $targeting;
        }
        foreach (['publisher_platforms', 'facebook_positions', 'instagram_positions', 'device_platforms'] as $field) {
            if (! empty($placements[$field])) {
                $targeting[$field] = $placements[$field];
            }
        }
        // Meta removed Facebook video feeds (Reels replaces it); drafts saved earlier may still have it.
        if (in_array('video_feeds', $targeting['facebook_positions'] ?? [], true)) {
            $positions                       = array_diff($targeting['facebook_positions'], ['video_feeds']);
            $positions[]                     = 'facebook_reels';
            $targeting['facebook_positions'] = array_values(array_unique($positions));
        }

        return $targeting;
    }

    /**
     * @return array<string, string> Campaign parameters, created PAUSED.
     */
    public static function campaignParams(string $name, string $objective, ?string $special): array
    {
        $categories = ($special !== null && isset(self::SPECIAL[$special])) ? [self::SPECIAL[$special]] : [];

        return [
            'name'                  => mb_substr($name, 0, 150),
            'objective'             => self::OBJECTIVES[$objective]['meta'] ?? 'OUTCOME_TRAFFIC',
            'status'                => 'PAUSED',
            'buying_type'           => 'AUCTION',
            'special_ad_categories' => json_encode($categories),
            // The budget is on each ad set; Meta must not move money between them.
            'is_adset_budget_sharing_enabled' => 'false',
        ];
    }

    /**
     * @param array<string, mixed> $set       ad_sets row
     * @param array<string, mixed> $targeting full Meta targeting (audience + placements)
     * @param array{page: string, whatsapp: string, pixel: string} $conn
     *
     * @return array<string, mixed> Ad set parameters, created PAUSED.
     */
    public static function adSetParams(array $set, string $metaCampaignId, array $targeting, array $conn): array
    {
        $destination = (string) $set['destination'];
        $promoted    = json_decode((string) ($set['promoted'] ?? ''), true) ?: [];
        $params      = [
            'name'              => mb_substr((string) $set['name'], 0, 150),
            'campaign_id'       => $metaCampaignId,
            'billing_event'     => 'IMPRESSIONS',
            'optimization_goal' => (string) $set['optimization_goal'],
            'bid_strategy'      => (string) ($set['bid_strategy'] ?? '') !== '' ? (string) $set['bid_strategy'] : 'LOWEST_COST_WITHOUT_CAP',
            'targeting'         => json_encode($targeting),
            'status'            => 'PAUSED',
        ];
        if (($set['budget_type'] ?? 'daily') === 'lifetime') {
            $params['lifetime_budget'] = (int) $set['lifetime_budget_minor'];
        } else {
            $params['daily_budget'] = (int) $set['daily_budget_minor'];
        }
        if ($params['bid_strategy'] !== 'LOWEST_COST_WITHOUT_CAP' && ! empty($set['bid_amount_minor'])) {
            $params['bid_amount'] = (int) $set['bid_amount_minor'];
        }
        $metaDestination = self::DESTINATIONS[$destination]['meta'] ?? '';
        if ($metaDestination !== '') {
            $params['destination_type'] = $metaDestination;
        }

        if ($destination === 'whatsapp') {
            $params['promoted_object'] = json_encode(['page_id' => $conn['page'], 'whatsapp_phone_number' => $conn['whatsapp']]);
        } elseif ((string) $set['optimization_goal'] === 'OFFSITE_CONVERSIONS') {
            $params['promoted_object'] = json_encode(['pixel_id' => $conn['pixel'], 'custom_event_type' => (string) ($promoted['custom_event_type'] ?? 'PURCHASE')]);
        } elseif ($destination !== 'website') {
            $params['promoted_object'] = json_encode(['page_id' => $conn['page']]);
        }

        if (! empty($set['starts_at'])) {
            $params['start_time'] = gmdate('c', AdsService::timestamp((string) $set['starts_at']));
        }
        if (! empty($set['ends_at'])) {
            $params['end_time'] = gmdate('c', AdsService::timestamp((string) $set['ends_at']));
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $ad  ad_creatives row
     * @param array<string, mixed> $set ad_sets row
     * @param array{page: string, whatsapp: string, instagram: string} $conn
     *
     * @return array<string, mixed> Ad creative parameters.
     */
    public static function creativeParams(array $ad, array $set, array $conn): array
    {
        $name = mb_substr((string) ($ad['name'] ?: $ad['headline']), 0, 100);
        if (($ad['ad_format'] ?? '') === 'post') {
            return ['name' => $name, 'object_story_id' => (string) $ad['post_external_id']];
        }

        $destination = (string) $set['destination'];
        $promoted    = json_decode((string) ($set['promoted'] ?? ''), true) ?: [];
        $link        = 'https://www.facebook.com/' . $conn['page'];
        $value       = [];
        if ($destination === 'website') {
            $link  = (string) $ad['link_url'];
            $value = ['link' => $link];
        } elseif ($destination === 'whatsapp') {
            $link  = 'https://api.whatsapp.com/send?phone=' . $conn['whatsapp'];
            $value = ['app_destination' => 'WHATSAPP'];
        } elseif ($destination === 'messenger') {
            $value = ['app_destination' => 'MESSENGER'];
        } elseif ($destination === 'instagram_direct') {
            $value = ['app_destination' => 'INSTAGRAM_DIRECT'];
        } elseif ($destination === 'lead_form') {
            // An instant form opens inside Meta: the link of such an ad is always https://fb.me/.
            $link  = 'https://fb.me/';
            $value = ['lead_gen_form_id' => (string) ($promoted['lead_form_id'] ?? '')];
        }

        $cta = ['type' => (string) $ad['cta']];
        if ($value !== []) {
            $cta['value'] = $value;
        }
        $linkData = [
            'link'           => $link,
            'message'        => (string) $ad['primary_text'],
            'name'           => (string) $ad['headline'],
            'image_hash'     => (string) $ad['image_hash'],
            'call_to_action' => $cta,
        ];
        if (! empty($ad['description'])) {
            $linkData['description'] = (string) $ad['description'];
        }
        $spec = ['page_id' => $conn['page'], 'link_data' => $linkData];
        if ($conn['instagram'] !== '') {
            $spec['instagram_user_id'] = $conn['instagram'];
        }

        return ['name' => $name, 'object_story_spec' => json_encode($spec)];
    }

    public static function currency(string $code): string
    {
        return preg_match('/^[A-Z]{3}$/', $code) ? $code : 'INR';
    }

    /* ---------- Internals ---------- */

    /** Ad images are kept per client database, so one client can never read another's files. */
    private function imageDir(): string
    {
        $dir = WRITEPATH . 'uploads/ad_images/' . md5(db_connect()->getDatabase()) . '/';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    private function ok(string $message, array $data = []): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message] + ($data !== [] ? ['data' => $data] : []);
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function err(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }
}

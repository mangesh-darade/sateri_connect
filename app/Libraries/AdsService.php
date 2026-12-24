<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdCampaignModel;
use App\Models\AdCreativeModel;
use App\Models\AdSetModel;
use Config\Services;
use DateTimeImmutable;
use Throwable;

/**
 * Creates, launches, pauses and ends Click-to-WhatsApp campaigns on Meta (Marketing API).
 *
 * Money rules (do not loosen): everything is created PAUSED first; launching needs the tenant's
 * daily-budget cap (AdsBudgetGuard) and a creative with no [placeholder] left; nothing is retried
 * blindly; AI never changes spend.
 *
 * Two modes, setting `ads_mode`: `mock` (default) fakes Meta with local ids so the whole flow can be
 * shown and tested; `live` calls Meta with the connection saved in Ads settings. The live path
 * has NOT been run against Meta yet (needs approved ads_management access and a test ad account).
 * Live v1 limits: targeting is countries, age and gender (cities and interests need Meta targeting
 * search); the ad must boost a published post (`post_external_id`).
 */
class AdsService
{
    public const CITY_PROBLEM = 'Cities are not sent to Meta by this quick wizard, so the ad would run in the whole country. Leave Cities empty, or pick a city audience made in Ads > Audiences (create the campaign again if it is already saved).';
    public const END_TOO_SOON = 'Meta needs at least 24 hours between the start (or now) and the end. Choose a later end date.';

    private AdCampaignModel $campaigns;
    private AdCreativeModel $creatives;
    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings  = $settings ?? service('settingsService');
        $this->campaigns = new AdCampaignModel();
        $this->creatives = new AdCreativeModel();
    }

    public function isLive(): bool
    {
        return strtolower((string) $this->settings->get('ads_mode', 'mock')) === 'live';
    }

    /**
     * Campaigns, newest first, with the totals synced from Meta (empty until `ads:sync` runs).
     *
     * @return list<array<string, mixed>>
     */
    public function listWithMetrics(int $limit = 100): array
    {
        return db_connect()->query(
            'SELECT c.id, c.name, c.status, c.builder, c.meta_campaign_id, c.submitted_by, c.is_mock, c.daily_budget_minor, c.currency, c.starts_at, c.ends_at, c.last_error, c.created_at,
                    COALESCE(SUM(m.spend_minor), 0) AS spend_minor,
                    COALESCE(SUM(m.conversations), 0) AS conversations
               FROM ad_campaigns c
               LEFT JOIN ad_metrics_daily m ON m.campaign_id = c.id
              GROUP BY c.id, c.name, c.status, c.builder, c.meta_campaign_id, c.is_mock, c.daily_budget_minor, c.currency, c.starts_at, c.ends_at, c.last_error, c.created_at
              ORDER BY c.id DESC
              LIMIT ' . max(1, min(500, $limit))
        )->getResultArray();
    }

    /**
     * Posts this app published on the connected Facebook Page, which Meta can run as an ad.
     * Meta accepts only the <page id>_<post id> form (videos and reels return another id).
     *
     * @return list<array{id: string, label: string}>
     */
    public function boostablePosts(): array
    {
        $page = (new AdsSettings($this->settings))->pageId();
        $db   = db_connect();
        if ($page === '' || ! $db->tableExists('social_post_targets')) {
            return [];
        }
        $rows = $db->query(
            "SELECT t.external_id, t.published_at, p.title, p.caption
               FROM social_post_targets t
               JOIN social_posts p ON p.id = t.post_id
               JOIN social_accounts a ON a.id = t.account_id
              WHERE a.platform = 'facebook' AND a.external_id = ? AND t.status = 'published' AND t.external_id LIKE ? ESCAPE '!'
              ORDER BY t.published_at DESC
              LIMIT 50",
            [$page, $page . '!_%']
        )->getResultArray();

        $out = [];
        foreach ($rows as $row) {
            $text  = trim((string) ($row['title'] ?: $row['caption']));
            $out[] = [
                'id'    => (string) $row['external_id'],
                'label' => date('d M Y', (int) strtotime((string) $row['published_at'])) . ' - ' . mb_substr($text !== '' ? $text : 'Post without text', 0, 80),
            ];
        }

        return $out;
    }

    /**
     * What the review screen shows before Launch.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function summary(int $campaignId): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        $creative = $this->selectedCreative($campaignId);
        $cap      = (new AdsBudgetGuard($this->settings))->capMinor();
        $audience = ! empty($c['audience_id']) ? (new AdsAudienceService($this->settings))->find((int) $c['audience_id']) : null;

        if (empty($c['meta_adset_id'])) {
            $c['ends_at'] = self::endOfDay($c['ends_at'] ?? null);
        }

        // Only the days that are left count when the start date has passed.
        $left                       = $c;
        $left['daily_budget_minor'] = $this->launchDaily($c);
        $today                      = AppDateTime::todayYmd() . ' 00:00:00';
        if (! empty($c['starts_at']) && (string) $c['starts_at'] < $today) {
            $left['starts_at'] = $today;
        }

        $postLabel = '';
        if (! empty($creative['post_external_id'])) {
            $postLabel = (string) $creative['post_external_id'];
            foreach ($this->boostablePosts() as $post) {
                if ($post['id'] === $postLabel) {
                    $postLabel = $post['label'];
                    break;
                }
            }
        }

        return $this->ok('OK', [
            'campaign'        => $c,
            'creative'        => $creative,
            'post_label'      => $postLabel,
            'audience_name'   => $audience !== null ? (string) $audience['name'] : '',
            'mode'            => $this->isLive() ? 'live' : 'mock',
            'daily_budget'    => $left['daily_budget_minor'],
            'cap_minor'       => $cap,
            'max_total_minor' => self::estimateMaxTotal($left),
            'problems'        => $this->launchProblems($c, $creative),
        ]);
    }

    /**
     * Create on Meta (paused) if needed, then activate. One call for the wizard's Launch button.
     * Needs `ads.activate`, which the controller checks.
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function launch(int $campaignId, ?int $userId): array
    {
        // One launch at a time for a campaign, so a double click or an AI retry cannot make two Meta campaigns.
        $db       = db_connect();
        $lockName = 'ad_launch_' . md5($db->getDatabase()) . '_' . $campaignId; // locks are server wide, so the client database is part of the name
        $got      = $db->query('SELECT GET_LOCK(?, 0) AS got', [$lockName])->getRowArray();
        if ((int) ($got['got'] ?? 0) !== 1) {
            return $this->err(409, 'This campaign is already being launched.');
        }

        // And one launch at a time for the client, so two campaigns cannot both use the last of the monthly limit.
        $clientLock = self::clientLock();
        $got        = $db->query('SELECT GET_LOCK(?, 5) AS got', [$clientLock])->getRowArray();
        if ((int) ($got['got'] ?? 0) !== 1) {
            $db->query('SELECT RELEASE_LOCK(?)', [$lockName]);

            return $this->err(409, 'Another campaign is being launched. Try again in a minute.');
        }

        // A big campaign makes many Meta calls in this one request; it must not be cut off half way.
        set_time_limit(900);
        ignore_user_abort(true);

        try {
            return $this->launchLocked($campaignId, $userId);
        } finally {
            $db->query('SELECT RELEASE_LOCK(?)', [$clientLock]);
            $db->query('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    /** Lock held while any campaign of this client is launched. */
    public static function clientLock(): string
    {
        return 'ad_launch_all_' . md5(db_connect()->getDatabase());
    }

    /** @param array<string, mixed> $c */
    private function launchDaily(array $c): int
    {
        if (($c['builder'] ?? 'simple') === 'advanced') {
            return (new AdsBuilderService($this->settings))->launchDaily($c);
        }

        return (int) $c['daily_budget_minor'];
    }

    /** An ad account typed by hand has no known currency: ask Meta before the limits are compared. */
    private function loadCurrency(): ?string
    {
        if (trim((string) $this->settings->get('ads_meta_currency', '')) !== '') {
            return null;
        }
        $conn = $this->connection(false);
        if ($conn === null) {
            return null;
        }
        $act = str_starts_with($conn['account'], 'act_') ? $conn['account'] : 'act_' . $conn['account'];
        $r   = $this->read($act, $conn['token'], ['fields' => 'currency']);
        $cur = (string) ($r['data']['currency'] ?? '');
        if (! $r['ok'] || preg_match('/^[A-Z]{3}$/', $cur) !== 1) {
            return 'The currency of your ad account could not be read from Meta. Check the connection in Ad settings.';
        }
        $this->settings->set('ads_meta_currency', $cur, 'ads', false);

        return null;
    }

    /** @return array{ok: bool, status: int, message: string, data?: array<string, mixed>} */
    private function launchLocked(int $campaignId, ?int $userId): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        if (in_array($c['status'], ['active', 'ended'], true)) {
            return $this->err(409, 'This campaign is already ' . $c['status'] . '.');
        }

        $live = $this->isLive();
        if ($live && ($currency = $this->loadCurrency()) !== null) {
            return $this->err(422, $currency);
        }

        // The wizard's end date means the whole of that day (drafts saved earlier hold 00:00 of it).
        $savedEnd = $c['ends_at'] ?? null;
        if (empty($c['meta_adset_id'])) {
            $c['ends_at'] = self::endOfDay($savedEnd);
        }

        $creative = $this->selectedCreative($campaignId);
        if ($problems = $this->launchProblems($c, $creative)) {
            return $this->err(422, $problems[0]);
        }
        if (($c['ends_at'] ?? null) !== $savedEnd) {
            $this->campaigns->update($campaignId, ['ends_at' => $c['ends_at']]);
        }

        // A lifetime budget is spread over the days left today, not the days left when it was saved.
        $daily = $this->launchDaily($c);
        if ($daily !== (int) $c['daily_budget_minor']) {
            $this->campaigns->update($campaignId, ['daily_budget_minor' => $daily]);
            $c['daily_budget_minor'] = $daily;
        }

        // The builder's ad sets check their own WhatsApp number; only the wizard always needs one.
        $conn = $live ? $this->connection(($c['builder'] ?? 'simple') !== 'advanced') : null;
        if ($live && $conn === null) {
            return $this->err(422, 'Connect your ad account in Ads settings first.');
        }

        // Keep the Page taken from Social Scheduler: a running ad must stay pausable when accounts change there.
        if ($conn !== null && (string) $this->settings->get('ads_meta_page_id', '') === '') {
            $instagram = (new AdsSettings($this->settings))->instagramId();
            $this->settings->set('ads_meta_ig_account_id', $instagram, 'ads', false);
            $this->settings->set('ads_meta_page_id', $conn['page'], 'ads', false);
        }

        if ($conn !== null) {
            // If the server stops half way, the campaign is seen as unfinished and not as an untouched draft.
            $this->campaigns->update($campaignId, ['status' => 'error', 'last_error' => 'The launch did not finish. Launch it again to continue.']);
        }
        $created = $conn !== null ? $this->createLive($c, $creative, $conn) : $this->createMock($c);
        if (! $created['ok']) {
            $this->campaigns->update($campaignId, ['status' => 'error', 'last_error' => mb_substr($created['message'], 0, 255)]);
            log_activity('launch_failed', 'ads', 'Ad campaign could not be launched', ['campaign_id' => $campaignId]);

            return $created;
        }

        $c = $this->campaigns->find($campaignId);
        if ($conn !== null) {
            $act = $this->setStatus($c, 'ACTIVE', $conn['token']);
            if (! $act['ok']) {
                $this->campaigns->update($campaignId, ['status' => 'paused', 'last_error' => mb_substr($act['message'], 0, 255)]);

                return $act;
            }
        }

        // approved_by keeps the approver when the approval workflow is on; otherwise it is the launcher.
        $this->campaigns->update($campaignId, ['status' => 'active', 'approved_by' => ! empty($c['approved_by']) ? (int) $c['approved_by'] : $userId, 'last_error' => null]);
        (new AdsApprovalService($this->settings))->record($campaignId, 'launched', $userId, '', ['daily_budget_minor' => (int) $c['daily_budget_minor'], 'mode' => $live ? 'live' : 'mock']);
        log_activity('launch', 'ads', 'Ad campaign launched', ['campaign_id' => $campaignId, 'daily_budget_minor' => (int) $c['daily_budget_minor'], 'mode' => $live ? 'live' : 'mock']);

        return $this->ok($live ? 'Campaign launched.' : 'Campaign launched in test mode (nothing was sent to Meta).', ['id' => $campaignId]);
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function pause(int $campaignId, ?int $userId = null): array
    {
        return $this->stop($campaignId, 'paused', 'Campaign paused.', 'pause', $userId);
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function end(int $campaignId, ?int $userId = null): array
    {
        return $this->stop($campaignId, 'ended', 'Campaign ended.', 'end', $userId);
    }

    /**
     * Pure helpers, kept public so they can be tested without Meta or a database.
     */

    /**
     * Upper bound of spend: daily budget x days. Meta may spend up to 25% above the daily budget on
     * a single day, so the total is never promised lower than this. Null when there is no end date.
     *
     * @param array<string, mixed> $campaign
     */
    public static function estimateMaxTotal(array $campaign): ?int
    {
        // Stored dates are wall-clock values, so "now" must be the app timezone's wall clock too.
        $start = strtotime((string) ($campaign['starts_at'] ?? '')) ?: strtotime((new DateTimeImmutable('now', AppDateTime::appZone()))->format('Y-m-d H:i:s'));
        $end   = strtotime((string) ($campaign['ends_at'] ?? ''));
        if (! $end || $end <= $start) {
            return null;
        }
        $days = (int) ceil(($end - $start) / 86400);

        return $days * (int) ($campaign['daily_budget_minor'] ?? 0);
    }

    /**
     * Meta targeting from a saved audience. Countries must be ISO codes (names are resolved by the caller).
     *
     * @param array<string, mixed> $audience
     * @param list<string>         $countryCodes
     *
     * @return array<string, mixed>
     */
    public static function buildTargeting(array $audience, array $countryCodes): array
    {
        $targeting = [
            'geo_locations' => ['countries' => array_values(array_unique($countryCodes))],
            'age_min'       => max(18, (int) ($audience['age_min'] ?? 18)),
            'age_max'       => min(65, (int) ($audience['age_max'] ?? 65)),
        ];
        $gender = (string) ($audience['gender'] ?? 'all');
        if ($gender === 'male') {
            $targeting['genders'] = [1];
        } elseif ($gender === 'female') {
            $targeting['genders'] = [2];
        }
        // Meta needs an explicit choice on a new ad set; the wizard never asks for Advantage+ audience.
        $targeting['targeting_automation'] = ['advantage_audience' => 0];

        return $targeting;
    }

    /**
     * Why the wizard's typed audience cannot be sent as shown on screen, or null when it can.
     *
     * @param array<string, mixed> $audience
     */
    public static function wizardAudienceProblem(array $audience, ?string $category): ?string
    {
        if (! empty($audience['cities'])) {
            return self::CITY_PROBLEM;
        }

        return AdsAudienceService::targetingProblem(self::buildTargeting($audience, []), $category);
    }

    /** Stored campaign dates are the day chosen on screen, in the app timezone (Settings), not in UTC. */
    public static function timestamp(string $wallTime): int
    {
        return (new DateTimeImmutable($wallTime, AppDateTime::appZone()))->getTimestamp();
    }

    /** An end date without a time (00:00) means until the end of that day. */
    public static function endOfDay(?string $endsAt): ?string
    {
        if ($endsAt !== null && str_ends_with($endsAt, ' 00:00:00')) {
            return substr($endsAt, 0, 10) . ' 23:59:59';
        }

        return $endsAt;
    }

    /** Meta wants more than 24 hours between the start (or now, when that has passed) and the end. */
    public static function endTooSoon(?string $startsAt, ?string $endsAt, int $now): bool
    {
        if (empty($endsAt)) {
            return false;
        }
        $start = empty($startsAt) ? $now : max($now, self::timestamp($startsAt));

        return self::timestamp($endsAt) - $start <= 86400;
    }

    /**
     * The text Meta writes for the person running the ads, or '' when it gives none. The technical
     * message and the response body are never returned.
     *
     * @param array<string, mixed> $body
     */
    public static function userMessage(array $body): string
    {
        return mb_substr(trim(strip_tags((string) ($body['error']['error_user_msg'] ?? ''))), 0, 220);
    }

    /**
     * @param array<string, mixed> $campaign
     * @param array<string, mixed> $targeting
     *
     * @return array<string, mixed> Ad set parameters, created PAUSED.
     */
    public static function buildAdSetParams(array $campaign, string $metaCampaignId, array $targeting, string $pageId, string $whatsappNumber): array
    {
        $params = [
            'name'              => mb_substr((string) $campaign['name'], 0, 150),
            'campaign_id'       => $metaCampaignId,
            'daily_budget'      => (int) $campaign['daily_budget_minor'],
            'billing_event'     => 'IMPRESSIONS',
            'optimization_goal' => 'CONVERSATIONS',
            'destination_type'  => 'WHATSAPP',
            'bid_strategy'      => 'LOWEST_COST_WITHOUT_CAP',
            'promoted_object'   => json_encode(['page_id' => $pageId, 'whatsapp_phone_number' => $whatsappNumber]),
            'targeting'         => json_encode($targeting),
            'status'            => 'PAUSED',
        ];
        if (! empty($campaign['starts_at'])) {
            $params['start_time'] = gmdate('c', self::timestamp((string) $campaign['starts_at']));
        }
        if (! empty($campaign['ends_at'])) {
            $params['end_time'] = gmdate('c', self::timestamp((string) $campaign['ends_at']));
        }

        return $params;
    }

    /**
     * Problems that stop a launch, most important first. Empty when it is safe to go on.
     *
     * @param array<string, mixed>      $campaign
     * @param array<string, mixed>|null $creative
     *
     * @return list<string>
     */
    private function launchProblems(array $campaign, ?array $creative): array
    {
        // Rules for every campaign: approval (when the client turned it on) and the monthly limit.
        $problems = [];
        $approval = AdsApprovalService::launchProblem($campaign, (new AdsApprovalService($this->settings))->required());
        if ($approval !== null) {
            $problems[] = $approval;
        }
        $guard = new AdsBudgetGuard($this->settings);
        if ($this->isLive() && empty($campaign['meta_campaign_id']) && ($campaign['currency'] ?? 'INR') !== $guard->currency()) {
            $problems[] = 'The budget of this campaign is in ' . $campaign['currency'] . ' but the ad account uses ' . $guard->currency() . '. '
                . (($campaign['builder'] ?? 'simple') === 'advanced' ? 'Open it, check the budgets and save it again.' : 'Create the campaign again.');
        }
        $monthly = $guard->monthlyProblem((int) $campaign['id'], $this->launchDaily($campaign), $campaign['starts_at'] ?? null, $campaign['ends_at'] ?? null);
        if ($monthly !== null) {
            $problems[] = $monthly;
        }

        if (($campaign['builder'] ?? 'simple') === 'advanced') {
            // Campaign builder: several ad sets and ads, each checked on its own.
            return array_merge($problems, (new AdsBuilderService($this->settings))->launchProblems($campaign, $this->isLive()));
        }

        $budget = $guard->check((int) $campaign['daily_budget_minor']);
        if (! $budget['ok']) {
            $problems[] = $budget['message'];
        }
        if (empty($campaign['meta_adset_id']) && self::endTooSoon($campaign['starts_at'] ?? null, $campaign['ends_at'] ?? null, time())) {
            $problems[] = self::END_TOO_SOON;
        }
        if ($creative === null) {
            $problems[] = 'Pick the ad text to run.';
        } elseif (preg_match('/\[[^\]]+\]/', $creative['headline'] . ' ' . $creative['primary_text'])) {
            $problems[] = 'Replace the [placeholder] text in your ad before launching.';
        }
        if (! empty($campaign['audience_id'])) {
            // A saved audience (Ads > Audiences) replaces the wizard's countries / cities.
            $audiences = new AdsAudienceService($this->settings);
            if ($audiences->targetingFor((int) $campaign['audience_id']) === null) {
                $problems[] = 'The saved audience of this campaign was archived or removed. Restore it (Ads > Audiences > Show archived) or create the campaign again.';
            } elseif ($mismatch = $audiences->launchProblem((int) $campaign['audience_id'], $campaign['special_category'] ?? null)) {
                $problems[] = $mismatch;
            }
        } else {
            $audience = json_decode((string) ($campaign['audience'] ?? ''), true);
            $audience = is_array($audience) ? $audience : [];
            if (empty($audience['countries']) && empty($audience['cities'])) {
                $problems[] = 'Choose where the ad should be shown.';
            } elseif ($problem = self::wizardAudienceProblem($audience, $campaign['special_category'] ?? null)) {
                $problems[] = $problem;
            }
        }
        if ($this->isLive() && $creative !== null && empty($creative['post_external_id'])) {
            $problems[] = 'Pick a published Facebook post in step 2, or use Advanced campaign to make an ad from a photo.';
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array{ok: bool, status: int, message: string}
     */
    private function createMock(array $c): array
    {
        if (empty($c['meta_campaign_id'])) {
            $this->campaigns->update((int) $c['id'], [
                'is_mock'          => 1,
                'meta_campaign_id' => 'mock_c_' . $c['id'],
                'meta_adset_id'    => 'mock_s_' . $c['id'],
                'meta_ad_id'       => 'mock_a_' . $c['id'],
            ]);
        }

        return $this->ok('OK');
    }

    /**
     * Each step is skipped when its id is already stored, so a failed launch continues where it stopped.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed>|null $creative null for the campaign builder, whose ads are read per ad set
     * @param array{account: string, page: string, whatsapp: string, token: string} $conn
     *
     * @return array{ok: bool, status: int, message: string}
     */
    private function createLive(array $c, ?array $creative, array $conn): array
    {
        $id  = (int) $c['id'];
        $act = str_starts_with($conn['account'], 'act_') ? $conn['account'] : 'act_' . $conn['account'];
        if (($c['builder'] ?? 'simple') === 'advanced') {
            return $this->createLiveAdvanced($c, $conn, $act);
        }

        if (empty($c['meta_campaign_id'])) {
            $special = isset(AdsBuilderService::SPECIAL[(string) $c['special_category']]) ? [AdsBuilderService::SPECIAL[(string) $c['special_category']]] : [];
            $r       = $this->graph('POST', $act . '/campaigns', $conn['token'], [
                'name'                  => mb_substr((string) $c['name'], 0, 150),
                'objective'             => 'OUTCOME_ENGAGEMENT',
                'status'                => 'PAUSED',
                'special_ad_categories' => json_encode($special),
                'is_adset_budget_sharing_enabled' => 'false',
            ]);
            if (! $r['ok']) {
                return $r;
            }
            $c['meta_campaign_id'] = (string) ($r['data']['id'] ?? '');
            $this->campaigns->update($id, ['is_mock' => 0, 'meta_campaign_id' => $c['meta_campaign_id'], 'ad_account_id' => $conn['account']]);
        }

        if (empty($c['meta_adset_id'])) {
            if (! empty($c['audience_id'])) {
                $targeting = (new AdsAudienceService($this->settings))->targetingFor((int) $c['audience_id']);
                if ($targeting === null) {
                    return $this->err(422, 'The saved audience of this campaign was archived or removed. Pick another audience.');
                }
            } else {
                $audience  = json_decode((string) $c['audience'], true) ?: [];
                $countries = $this->countryCodes((array) ($audience['countries'] ?? []));
                if ($countries === []) {
                    return $this->err(422, 'Choose at least one country for the ad.');
                }
                $targeting = self::buildTargeting($audience, $countries);
            }
            $r = $this->graph('POST', $act . '/adsets', $conn['token'], self::buildAdSetParams(
                $c,
                $c['meta_campaign_id'],
                $targeting,
                $conn['page'],
                $conn['whatsapp']
            ));
            if (! $r['ok']) {
                return $r;
            }
            $c['meta_adset_id'] = (string) ($r['data']['id'] ?? '');
            $this->campaigns->update($id, ['meta_adset_id' => $c['meta_adset_id']]);
        }

        if (empty($c['meta_ad_id'])) {
            $cr = $this->graph('POST', $act . '/adcreatives', $conn['token'], [
                'name'            => mb_substr((string) $c['name'], 0, 100),
                'object_story_id' => (string) $creative['post_external_id'],
            ]);
            if (! $cr['ok']) {
                return $cr;
            }
            $ad = $this->graph('POST', $act . '/ads', $conn['token'], [
                'name'     => mb_substr((string) $c['name'], 0, 100),
                'adset_id' => $c['meta_adset_id'],
                'creative' => json_encode(['creative_id' => (string) ($cr['data']['id'] ?? '')]),
                'status'   => 'PAUSED',
            ]);
            if (! $ad['ok']) {
                return $ad;
            }
            $this->campaigns->update($id, ['meta_ad_id' => (string) ($ad['data']['id'] ?? '')]);
        }

        return $this->ok('OK');
    }

    /**
     * Campaign builder: campaign, every ad set, every ad (image uploaded first), all PAUSED.
     * Each id is stored as soon as Meta returns it, so a failed launch continues where it stopped.
     *
     * @param array<string, mixed> $c
     * @param array{account: string, page: string, whatsapp: string, token: string} $conn
     *
     * @return array{ok: bool, status: int, message: string}
     */
    private function createLiveAdvanced(array $c, array $conn, string $act): array
    {
        $id      = (int) $c['id'];
        $builder = new AdsBuilderService($this->settings);
        $sets    = new AdSetModel();
        $extra   = [
            'page'      => $conn['page'],
            'whatsapp'  => $conn['whatsapp'],
            'pixel'     => trim((string) $this->settings->get('ads_meta_pixel_id', '')),
            'instagram' => (new AdsSettings($this->settings))->instagramId(),
        ];

        if (empty($c['meta_campaign_id'])) {
            $r = $this->graph('POST', $act . '/campaigns', $conn['token'], AdsBuilderService::campaignParams((string) $c['name'], (string) $c['objective'], $c['special_category'] ?? null));
            if (! $r['ok']) {
                return $r;
            }
            $c['meta_campaign_id'] = (string) ($r['data']['id'] ?? '');
            $this->campaigns->update($id, ['is_mock' => 0, 'meta_campaign_id' => $c['meta_campaign_id'], 'ad_account_id' => $conn['account']]);
        }

        $audiences = new AdsAudienceService($this->settings);
        foreach ($sets->where('campaign_id', $id)->orderBy('sort_order', 'ASC')->findAll() as $set) {
            if (empty($set['meta_adset_id'])) {
                $targeting = $audiences->targetingFor((int) $set['audience_id']);
                if ($targeting === null) {
                    return $this->err(422, 'Ad set "' . $set['name'] . '": its saved audience was archived or removed.');
                }
                $placements = json_decode((string) ($set['placements'] ?? ''), true) ?: [];
                $r          = $this->graph('POST', $act . '/adsets', $conn['token'], AdsBuilderService::adSetParams(
                    $set,
                    (string) $c['meta_campaign_id'],
                    AdsBuilderService::withPlacements($targeting, $placements),
                    $extra
                ));
                if (! $r['ok']) {
                    $sets->update((int) $set['id'], ['last_error' => mb_substr($r['message'], 0, 255)]);

                    return $this->err($r['status'], 'Ad set "' . $set['name'] . '": ' . $r['message']);
                }
                $set['meta_adset_id'] = (string) ($r['data']['id'] ?? '');
                $sets->update((int) $set['id'], ['meta_adset_id' => $set['meta_adset_id'], 'last_error' => null]);
            }

            foreach ($this->creatives->where('ad_set_id', (int) $set['id'])->findAll() as $ad) {
                if (! empty($ad['meta_ad_id'])) {
                    continue;
                }
                if (($ad['ad_format'] ?? '') === 'image' && empty($ad['image_hash'])) {
                    $path = $builder->imagePath((string) $ad['image_file']);
                    if ($path === null) {
                        return $this->err(422, 'The image of ad "' . $ad['name'] . '" is missing. Upload it again.');
                    }
                    $r = $this->graph('POST', $act . '/adimages', $conn['token'], ['bytes' => base64_encode((string) file_get_contents($path))]);
                    $images = is_array($r['data']['images'] ?? null) ? $r['data']['images'] : [];
                    $first  = reset($images);
                    if (! $r['ok'] || ! is_array($first) || empty($first['hash'])) {
                        return $r['ok'] ? $this->err(502, 'Meta did not accept the image of ad "' . $ad['name'] . '".') : $r;
                    }
                    $ad['image_hash'] = (string) $first['hash'];
                    $this->creatives->update((int) $ad['id'], ['image_hash' => $ad['image_hash']]);
                }
                if (empty($ad['meta_creative_id'])) {
                    $r = $this->graph('POST', $act . '/adcreatives', $conn['token'], AdsBuilderService::creativeParams($ad, $set, $extra));
                    if (! $r['ok']) {
                        return $this->err($r['status'], 'Ad "' . $ad['name'] . '": ' . $r['message']);
                    }
                    $ad['meta_creative_id'] = (string) ($r['data']['id'] ?? '');
                    $this->creatives->update((int) $ad['id'], ['meta_creative_id' => $ad['meta_creative_id']]);
                }
                $r = $this->graph('POST', $act . '/ads', $conn['token'], [
                    'name'     => mb_substr((string) ($ad['name'] ?: $ad['headline']), 0, 100),
                    'adset_id' => (string) $set['meta_adset_id'],
                    'creative' => json_encode(['creative_id' => (string) $ad['meta_creative_id']]),
                    'status'   => 'PAUSED',
                ]);
                if (! $r['ok']) {
                    return $this->err($r['status'], 'Ad "' . $ad['name'] . '": ' . $r['message']);
                }
                $this->creatives->update((int) $ad['id'], ['meta_ad_id' => (string) ($r['data']['id'] ?? '')]);
            }
        }

        return $this->ok('OK');
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array{ok: bool, status: int, message: string}
     */
    private function setStatus(array $c, string $status, string $token): array
    {
        $ids = [];
        if (($c['builder'] ?? 'simple') === 'advanced') {
            // Ads first, then ad sets, the campaign last, so nothing delivers half set up.
            foreach ($this->creatives->where('campaign_id', (int) $c['id'])->where('meta_ad_id IS NOT NULL')->findAll() as $ad) {
                $ids[] = (string) $ad['meta_ad_id'];
            }
            foreach ((new AdSetModel())->where('campaign_id', (int) $c['id'])->where('meta_adset_id IS NOT NULL')->findAll() as $set) {
                $ids[] = (string) $set['meta_adset_id'];
            }
            $ids[] = (string) ($c['meta_campaign_id'] ?? '');
        } else {
            foreach (['meta_ad_id', 'meta_adset_id', 'meta_campaign_id'] as $field) {
                $ids[] = (string) ($c[$field] ?? '');
            }
        }

        foreach ($ids as $metaId) {
            if ($metaId === '') {
                continue;
            }
            $r = $this->graph('POST', $metaId, $token, ['status' => $status]);
            if (! $r['ok']) {
                return $r;
            }
        }

        return $this->ok('OK');
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function stop(int $campaignId, string $newStatus, string $message, string $action, ?int $userId = null): array
    {
        $c = $this->campaigns->find($campaignId);
        if (! $c) {
            return $this->err(404, 'Campaign not found.');
        }
        if ($c['status'] === 'ended') {
            return $this->err(409, 'This campaign has already ended.');
        }

        if (! (int) $c['is_mock'] && ! empty($c['meta_campaign_id'])) {
            $conn = $this->connection(false);
            if ($conn === null) {
                return $this->err(422, 'Connect your ad account in Ads settings first.');
            }
            $r = $this->graph('POST', (string) $c['meta_campaign_id'], $conn['token'], ['status' => 'PAUSED']);
            if (! $r['ok']) {
                return $r;
            }
        }

        $this->campaigns->update($campaignId, ['status' => $newStatus]);
        (new AdsApprovalService($this->settings))->record($campaignId, $newStatus, $userId);
        log_activity($action, 'ads', 'Ad campaign ' . $newStatus, ['campaign_id' => $campaignId]);

        return $this->ok($message);
    }

    /** @return array<string, mixed>|null */
    private function selectedCreative(int $campaignId): ?array
    {
        $row = $this->creatives->where('campaign_id', $campaignId)->where('is_selected', 1)->first();

        return $row ?: null;
    }

    /**
     * Read from Meta (GET), for the sync job.
     *
     * @param array<string, mixed> $params
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    public function read(string $path, string $token, array $params = []): array
    {
        return $this->graph('GET', $path, $token, $params);
    }

    /**
     * @return array{account: string, page: string, whatsapp: string, token: string}|null
     */
    public function connection(bool $needWhatsapp = true): ?array
    {
        $conn = [
            'account'  => trim((string) $this->settings->get('ads_meta_ad_account_id', '')),
            'page'     => (new AdsSettings($this->settings))->pageId(),
            'whatsapp' => (new AdsSettings($this->settings))->whatsappNumber(),
            'token'    => trim((string) $this->settings->get('ads_meta_access_token', '')),
        ];
        $required = $needWhatsapp ? $conn : ['account' => $conn['account'], 'page' => $conn['page'], 'token' => $conn['token']];

        return in_array('', $required, true) ? null : $conn;
    }

    /**
     * @param list<string> $names ISO codes or country names
     *
     * @return list<string>
     */
    private function countryCodes(array $names): array
    {
        $codes = [];
        foreach ($names as $n) {
            $n = trim((string) $n);
            if (preg_match('/^[A-Za-z]{2}$/', $n)) {
                $codes[] = strtoupper($n);
                continue;
            }
            $row = db_connect()->table('countries')->select('iso2')->where('name', $n)->get()->getRowArray();
            if ($row) {
                $codes[] = strtoupper((string) $row['iso2']);
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * One Graph call. Raw provider errors are logged, never shown. Not retried: a failed step is shown
     * to the user and the launch can be run again to continue.
     *
     * @param array<string, mixed> $params
     *
     * @return array{ok: bool, status: int, message: string, data: array<string, mixed>}
     */
    protected function graph(string $method, string $path, string $token, array $params = []): array
    {
        try {
            $client   = Services::curlrequest(['timeout' => 60, 'http_errors' => false], null, null, false);
            $response = $client->request($method, \Config\MetaGraph::base() . '/' . ltrim($path, '/'), [
                'headers'                                  => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                strtoupper($method) === 'GET' ? 'query' : 'form_params' => $params,
            ]);
            $status = $response->getStatusCode();
            $body   = json_decode((string) $response->getBody(), true);
            $body   = is_array($body) ? $body : [];

            if ($status >= 200 && $status < 300 && ! isset($body['error'])) {
                return ['ok' => true, 'status' => $status, 'message' => 'OK', 'data' => $body];
            }

            $err = MetaApiErrorMapper::parseDecoded($body);
            log_message('error', 'AdsService::graph failed path=' . preg_replace('/\d{6,}/', '#', $path) . ' http=' . $status . ' code=' . (int) ($err['code'] ?? 0) . ' subcode=' . (int) ($err['subcode'] ?? 0));

            return ['ok' => false, 'status' => $status >= 400 ? $status : 502, 'message' => $this->friendly($body, $status), 'data' => []];
        } catch (Throwable $e) {
            log_message('error', 'AdsService::graph exception ' . $e::class);

            return ['ok' => false, 'status' => 502, 'message' => 'Could not reach Meta. Please try again.', 'data' => []];
        }
    }

    /**
     * Plain-language reason for common Meta ad errors. Meta's own error_user_msg is shown when it gives
     * one; anything else gets a generic message.
     *
     * @param array<string, mixed> $body
     */
    private function friendly(array $body, int $status): string
    {
        $code = (int) ($body['error']['code'] ?? 0);
        if ($status === 401 || $code === 190) {
            return 'The Meta access token is invalid or expired. Reconnect your ad account in Ads settings.';
        }
        if (self::userMessage($body) !== '') {
            return 'Meta says: ' . self::userMessage($body);
        }

        return match (true) {
            $status === 403, $code === 10, $code === 200, $code === 294 => 'Your Meta account does not have permission to run ads. Check ad account access in Ads settings.',
            $code === 2635, $code === 1487851 => 'Meta rejected this ad. Review the text and the audience and try again.',
            $code === 4, $code === 17, $code === 32, $code === 613 => 'Meta rate limit reached. Try again in a few minutes.',
            default => 'Meta could not create the ad. Check your ad account settings and try again.',
        };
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

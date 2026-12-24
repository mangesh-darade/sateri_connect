<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AdAudienceModel;
use Throwable;

/**
 * Ads > Audience manager: saved audiences, Meta targeting search and the Meta targeting JSON.
 *
 * Locations, interests, behaviors and languages are only taken from Meta's targeting search
 * (`/search`), so every saved item carries the real Meta key. Free text is never sent as a key.
 * Search needs the Meta access token saved in Ad settings; without it the search says so
 * (no made-up results). Reads never spend money.
 *
 * Supported location types: country, region, city (optional radius 17-80 km), zip (PIN code), geo_market,
 * and pin: a point on the map (latitude/longitude) with a radius of 1-80 km, sent to Meta as a custom
 * location. Localities that Meta has no key for can be reached with a pin, their PIN code or a city radius.
 *
 * Housing, employment and credit audiences get stricter rules here (age 18-65, all genders, no PIN
 * codes, city radius at least 25 km, no interest exclusions). Meta checks again when the ad is created.
 */
class AdsAudienceService
{
    /** Special categories with restricted targeting. Same values as AdsPlannerService::SPECIAL_CATEGORIES. */
    public const RESTRICTED = ['credit', 'employment', 'housing'];

    public const LOCATION_TYPES = ['country', 'region', 'city', 'zip', 'geo_market'];

    private const SEARCH_TYPES = ['location', 'interest', 'behavior', 'locale', 'work_position', 'work_employer', 'industry'];

    /** Work targeting lists (Meta job titles, employers, industries); Meta allows up to 200 of each. */
    public const WORK_LISTS = ['work_positions', 'work_employers', 'industries'];

    private const LIMITS = ['region' => 200, 'city' => 250, 'zip' => 2500, 'country' => 50, 'geo_market' => 50, 'pin' => 200];

    /** Map pin (Meta custom location): radius limits in km. Not a Meta search type, so not in LOCATION_TYPES. */
    public const PIN_RADIUS_MIN = 1;
    public const PIN_RADIUS_MAX = 80;

    private AdAudienceModel $audiences;
    private SettingsService $settings;

    public function __construct(?SettingsService $settings = null)
    {
        $this->settings  = $settings ?? service('settingsService');
        $this->audiences = new AdAudienceModel();
    }

    /**
     * @return list<array<string, mixed>> newest first, with `spec` decoded
     */
    public function list(bool $withArchived = false): array
    {
        $builder = $this->audiences->orderBy('id', 'DESC');
        if (! $withArchived) {
            $builder->where('status', 'active');
        }
        $rows = $builder->findAll(500);
        foreach ($rows as $i => $row) {
            $rows[$i]['spec'] = json_decode((string) $row['spec'], true) ?: [];
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->audiences->find($id);
        if (! $row) {
            return null;
        }
        $row['spec'] = json_decode((string) $row['spec'], true) ?: [];

        return $row;
    }

    /**
     * Meta targeting JSON of an active saved audience, for creating the ad set. Null when not usable.
     *
     * @return array<string, mixed>|null
     */
    public function targetingFor(int $id): ?array
    {
        $row = $this->audiences->find($id);
        if (! $row || $row['status'] !== 'active') {
            return null;
        }
        $targeting = json_decode((string) $row['targeting'], true);
        if (! is_array($targeting) || $targeting === []) {
            return null;
        }
        // Meta needs an explicit choice on a new ad set; audiences saved without one did not choose Advantage+.
        $targeting['targeting_automation'] ??= ['advantage_audience' => 0];

        return $targeting;
    }

    /**
     * Creates (id 0) or updates a saved audience.
     *
     * @param array<string, mixed> $in name, audience_type, special_category, spec (array or JSON)
     *
     * @return array{ok: bool, status: int, message: string, data?: array{id: int}, errors?: array<string, string>}
     */
    public function save(int $id, array $in, ?int $userId): array
    {
        $old = $id > 0 ? $this->audiences->find($id) : null;
        if ($id > 0 && ! $old) {
            return $this->err(404, 'Audience not found.');
        }

        $name = trim(mb_substr((string) ($in['name'] ?? ''), 0, 150));
        $type = in_array($in['audience_type'] ?? '', AdAudienceModel::TYPES, true) ? (string) $in['audience_type'] : 'saved';
        $cat  = in_array($in['special_category'] ?? '', AdsPlannerService::SPECIAL_CATEGORIES, true) ? (string) $in['special_category'] : null;
        $raw  = $in['spec'] ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        $spec   = self::sanitizeSpec(is_array($raw) ? $raw : []);
        $errors = self::validate($spec, $cat, $type === 'advantage');
        if ($name === '') {
            $errors = ['name' => 'Enter an audience name.'] + $errors;
        }
        if ($errors !== []) {
            return ['ok' => false, 'status' => 422, 'message' => reset($errors), 'errors' => $errors];
        }

        $row = [
            'name'             => $name,
            'audience_type'    => $type,
            'special_category' => $cat,
            'spec'             => json_encode($spec),
            'targeting'        => json_encode(self::buildTargeting($spec, $type === 'advantage')),
            'updated_by'       => $userId,
        ];

        // New targeting must be approved again, and must not change under a launch that is running.
        $retarget = $old && ($old['targeting'] !== $row['targeting'] || ($old['special_category'] ?: null) !== $cat);
        $approval = new AdsApprovalService($this->settings);
        $reset    = 0;
        $lock     = '';
        $db       = db_connect();
        if ($retarget) {
            $lock = AdsService::clientLock();
            $got  = $db->query('SELECT GET_LOCK(?, 5) AS got', [$lock])->getRowArray();
            if ((int) ($got['got'] ?? 0) !== 1) {
                return $this->err(409, 'A campaign is being launched right now. Try again in a minute.');
            }
            // A launch that stopped half way still has to create ad sets, with the targeting that was approved.
            if ($approval->required()) {
                foreach ($approval->campaignsUsing($id, ['error']) as $c) {
                    if (! empty($c['meta_campaign_id'])) {
                        $db->query('SELECT RELEASE_LOCK(?)', [$lock]);

                        return $this->err(409, 'Campaign "' . $c['name'] . '" was approved with this audience and its launch is not finished. Copy the audience and change the copy.');
                    }
                }
            }
        }

        try {
            if ($id > 0) {
                $db->transStart();
                $this->audiences->update($id, $row);
                if ($retarget) {
                    $reset = $approval->resetForAudience($id, $name, $userId);
                }
                $db->transComplete();
                if (! $db->transStatus()) {
                    return $this->err(500, 'The audience could not be saved. Please try again.');
                }
            } else {
                $row['status']     = 'active';
                $row['created_by'] = $userId;
                $id                = (int) $this->audiences->insert($row, true);
            }
        } catch (Throwable $e) {
            log_message('error', 'AdsAudienceService::save failed: ' . $e::class);

            return $this->err(500, 'The audience could not be saved. Please try again.');
        } finally {
            if ($lock !== '') {
                $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
        if ($id <= 0) {
            return $this->err(500, 'The audience could not be saved. Please try again.');
        }

        log_activity('save', 'ads', 'Ad audience saved', ['audience_id' => $id, 'special_category' => $cat, 'locations' => count($spec['include'])]);

        return ['ok' => true, 'status' => 200, 'message' => $reset > 0 ? 'Audience saved. ' . $reset . ' campaign(s) using it must be approved again.' : 'Audience saved.', 'data' => ['id' => $id]];
    }

    /** @return array{ok: bool, status: int, message: string, data?: array{id: int}} */
    public function duplicate(int $id, ?int $userId): array
    {
        $row = $this->find($id);
        if ($row === null) {
            return $this->err(404, 'Audience not found.');
        }

        return $this->save(0, [
            'name'             => mb_substr('Copy of ' . $row['name'], 0, 150),
            'audience_type'    => $row['audience_type'],
            'special_category' => $row['special_category'],
            'spec'             => $row['spec'],
        ], $userId);
    }

    /** @return array{ok: bool, status: int, message: string} */
    public function setStatus(int $id, string $status): array
    {
        if (! in_array($status, AdAudienceModel::STATUSES, true)) {
            return $this->err(422, 'Unknown status.');
        }
        if (! $this->audiences->find($id)) {
            return $this->err(404, 'Audience not found.');
        }
        $this->audiences->update($id, ['status' => $status]);
        log_activity($status === 'archived' ? 'archive' : 'restore', 'ads', 'Ad audience ' . $status, ['audience_id' => $id]);

        return ['ok' => true, 'status' => 200, 'message' => $status === 'archived' ? 'Audience archived.' : 'Audience restored.'];
    }

    /**
     * Meta targeting search. Results are cached for a day per client and query.
     *
     * @return array{ok: bool, status: int, message: string, data?: list<array<string, mixed>>}
     */
    public function search(string $type, string $q, string $countryCode = ''): array
    {
        $q           = trim(mb_substr($q, 0, 80));
        $countryCode = strtoupper(trim($countryCode));
        if (! in_array($type, self::SEARCH_TYPES, true)) {
            return $this->err(422, 'Unknown search type.');
        }
        if ($type !== 'behavior' && $type !== 'industry' && mb_strlen($q) < 2) {
            return $this->err(422, 'Type at least 2 characters.');
        }
        if ($countryCode !== '' && ! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            $countryCode = '';
        }

        $token = trim((string) $this->settings->get('ads_meta_access_token', ''));
        if ($token === '') {
            return $this->err(422, 'Save a Meta access token in Ad settings to search Meta locations and interests.');
        }

        $cacheKey = 'ads_ts_' . md5(db_connect()->getDatabase() . '|' . $type . '|' . mb_strtolower($q) . '|' . $countryCode);
        $cached   = cache($cacheKey);
        if (is_array($cached)) {
            return ['ok' => true, 'status' => 200, 'message' => 'OK', 'data' => $cached];
        }

        if ($type === 'location') {
            $params = ['type' => 'adgeolocation', 'q' => $q, 'limit' => 20, 'location_types' => json_encode(self::LOCATION_TYPES)];
            if ($countryCode !== '') {
                $params['country_code'] = $countryCode;
            }
        } elseif ($type === 'interest') {
            $params = ['type' => 'adinterest', 'q' => $q, 'limit' => 20];
        } elseif ($type === 'locale') {
            $params = ['type' => 'adlocale', 'q' => $q, 'limit' => 20];
        } elseif ($type === 'work_position') {
            $params = ['type' => 'adworkposition', 'q' => $q, 'limit' => 20];
        } elseif ($type === 'work_employer') {
            $params = ['type' => 'adworkemployer', 'q' => $q, 'limit' => 20];
        } elseif ($type === 'industry') {
            $params = ['type' => 'adTargetingCategory', 'class' => 'industries'];
        } else {
            $params = ['type' => 'adTargetingCategory', 'class' => 'behaviors'];
        }

        $res = (new AdsService($this->settings))->read('search', $token, $params);
        if (! $res['ok']) {
            return $this->err($res['status'], $res['message']);
        }

        $items = [];
        foreach ((array) ($res['data']['data'] ?? []) as $raw) {
            $item = self::mapSearchRow($type, is_array($raw) ? $raw : []);
            if ($item === null) {
                continue;
            }
            // Behaviors and industries come as one list (Meta ignores q), so filter here.
            if (($type === 'behavior' || $type === 'industry') && $q !== '' && mb_stripos($item['name'], $q) === false) {
                continue;
            }
            $items[] = $item;
        }
        $items = array_slice($items, 0, 50);
        cache()->save($cacheKey, $items, 86400);

        return ['ok' => true, 'status' => 200, 'message' => 'OK', 'data' => $items];
    }

    /**
     * Why a saved audience cannot be used with a campaign of this special category, or null when it can.
     * Housing, employment and credit audiences only go with a campaign of the same category.
     */
    public function launchProblem(int $audienceId, ?string $campaignCategory): ?string
    {
        $targeting = $this->targetingFor($audienceId);
        // Audiences saved before Meta removed interest exclusions still carry them; Meta refuses such an ad set.
        if (! empty($targeting['exclusions'])) {
            return 'This audience excludes interests, which Meta no longer allows. Open it in Ads > Audiences, remove them and save it.';
        }

        // Audiences saved before these rules were checked: stop before anything is created on Meta.
        return $this->categoryProblem($audienceId, $campaignCategory)
            ?? ($targeting !== null ? self::targetingProblem($targeting, $campaignCategory) : null);
    }

    public function categoryProblem(int $audienceId, ?string $campaignCategory): ?string
    {
        $row = $this->audiences->find($audienceId);
        if (! $row) {
            return null;
        }

        return self::categoryMismatch($campaignCategory, $row['special_category'] ?? null);
    }

    /* ---------- Pure helpers (tested without Meta or a database) ---------- */

    /**
     * Why Meta would refuse this targeting JSON for a campaign of this special category, or null.
     *
     * @param array<string, mixed> $targeting
     */
    public static function targetingProblem(array $targeting, ?string $category): ?string
    {
        $ageMin = (int) ($targeting['age_min'] ?? 18);
        $ageMax = (int) ($targeting['age_max'] ?? 65);
        if (in_array((string) $category, self::RESTRICTED, true)) {
            if ($ageMin !== 18 || $ageMax !== 65 || ! empty($targeting['genders'])) {
                return 'Housing, employment and credit ads must target ages 18 to 65 and all genders.';
            }
            if (! empty($targeting['excluded_geo_locations'])) {
                return 'Housing, employment and credit ads cannot exclude locations. Open the audience in Ads > Audiences, remove the excluded locations and save it.';
            }
        }
        if (! empty($targeting['targeting_automation']['advantage_audience']) && ($ageMin > 25 || $ageMax < 65)) {
            return 'Advantage+ audience needs "age from" 25 or lower and "age to" 65. Open the audience in Ads > Audiences, change it and save it.';
        }

        return null;
    }

    public static function categoryMismatch(?string $campaignCategory, ?string $audienceCategory): ?string
    {
        $campaignCategory = (string) $campaignCategory;
        $audienceCategory = (string) $audienceCategory;
        if ($campaignCategory === $audienceCategory) {
            return null;
        }
        if (in_array($campaignCategory, self::RESTRICTED, true) || in_array($audienceCategory, self::RESTRICTED, true)) {
            return 'The saved audience was built for a different special ad category than this campaign ('
                . ($campaignCategory !== '' ? $campaignCategory : 'none') . '). Pick an audience made for the same category.';
        }

        return null;
    }

    /**
     * One search result in the shape the screen and the spec use. Null for unusable rows.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|null
     */
    public static function mapSearchRow(string $type, array $raw): ?array
    {
        if ($type === 'location') {
            $kind = (string) ($raw['type'] ?? '');
            $key  = (string) ($raw['key'] ?? '');
            if (! in_array($kind, self::LOCATION_TYPES, true) || $key === '') {
                return null;
            }
            $parts = array_filter([(string) ($raw['region'] ?? ''), (string) ($raw['country_name'] ?? $raw['country_code'] ?? '')]);

            return [
                'key'          => $key,
                'name'         => (string) ($raw['name'] ?? $key),
                'type'         => $kind,
                'country_code' => (string) ($raw['country_code'] ?? ''),
                'region'       => (string) ($raw['region'] ?? ''),
                'label'        => (string) ($raw['name'] ?? $key) . ($parts !== [] && $kind !== 'country' ? ', ' . implode(', ', $parts) : ''),
            ];
        }

        $id   = (string) ($raw['id'] ?? $raw['key'] ?? '');
        $name = (string) ($raw['name'] ?? '');
        if ($id === '' || $name === '' || ! preg_match('/^\d{1,30}$/', $id)) {
            return null;
        }
        $item = ['id' => $id, 'name' => $name];
        if (isset($raw['path']) && is_array($raw['path'])) {
            $item['path'] = implode(' > ', array_map('strval', $raw['path']));
        }

        return $item;
    }

    /**
     * Keeps only known keys and well-formed items. Never trusts the browser for Meta keys' format.
     *
     * @param array<string, mixed> $raw
     *
     * @return array{include: list<array<string, mixed>>, exclude: list<array<string, mixed>>, age_min: int, age_max: int, gender: string, locales: list<array{id: string, name: string}>, interests: list<array{id: string, name: string}>, behaviors: list<array{id: string, name: string}>, exclude_interests: list<array{id: string, name: string}>, work_positions: list<array{id: string, name: string}>, work_employers: list<array{id: string, name: string}>, industries: list<array{id: string, name: string}>}
     */
    public static function sanitizeSpec(array $raw): array
    {
        $gender = (string) ($raw['gender'] ?? 'all');

        return [
            'include'           => self::cleanLocations((array) ($raw['include'] ?? []), true),
            'exclude'           => self::cleanLocations((array) ($raw['exclude'] ?? []), false),
            'age_min'           => (int) ($raw['age_min'] ?? 18),
            'age_max'           => (int) ($raw['age_max'] ?? 65),
            'gender'            => in_array($gender, ['all', 'male', 'female'], true) ? $gender : 'all',
            'locales'           => self::cleanItems((array) ($raw['locales'] ?? []), 50),
            'interests'         => self::cleanItems((array) ($raw['interests'] ?? []), 100),
            'behaviors'         => self::cleanItems((array) ($raw['behaviors'] ?? []), 100),
            'exclude_interests' => self::cleanItems((array) ($raw['exclude_interests'] ?? []), 100),
            'work_positions'    => self::cleanItems((array) ($raw['work_positions'] ?? []), 200),
            'work_employers'    => self::cleanItems((array) ($raw['work_employers'] ?? []), 200),
            'industries'        => self::cleanItems((array) ($raw['industries'] ?? []), 200),
        ];
    }

    /**
     * Field => message. Empty when the spec can be saved.
     *
     * @param array<string, mixed> $spec sanitized spec
     *
     * @return array<string, string>
     */
    public static function validate(array $spec, ?string $category, bool $advantage = false): array
    {
        $errors = [];
        if ($spec['include'] === []) {
            $errors['include'] = 'Add at least one location to include.';
        }
        if ($spec['age_min'] < 18 || $spec['age_max'] > 65 || $spec['age_min'] > $spec['age_max']) {
            $errors['age'] = 'Age must be between 18 and 65, and "from" cannot be above "to".';
        }
        if ($advantage && ($spec['age_min'] > 25 || $spec['age_max'] < 65)) {
            $errors['age'] = 'Advantage+ audience needs "age from" 25 or lower and "age to" 65 (Meta limit). Change the ages or the audience type.';
        }

        $counts = [];
        foreach ($spec['include'] as $loc) {
            $counts[$loc['type']] = ($counts[$loc['type']] ?? 0) + 1;
            if ($loc['type'] === 'city' && $loc['radius'] > 0 && ($loc['radius'] < 17 || $loc['radius'] > 80)) {
                $errors['radius'] = 'A city radius must be between 17 and 80 km (Meta limit).';
            }
            if ($loc['type'] === 'pin' && ($loc['radius'] < self::PIN_RADIUS_MIN || $loc['radius'] > self::PIN_RADIUS_MAX)) {
                $errors['radius'] = 'A map pin radius must be between 1 and 80 km (Meta limit).';
            }
        }
        foreach ($spec['exclude'] as $loc) {
            if ($loc['type'] === 'pin') {
                $errors['exclude'] = 'Map pins can only be used to include an area.';
            }
        }
        foreach ($counts as $kind => $n) {
            if ($n > (self::LIMITS[$kind] ?? 50)) {
                $errors['include'] = 'Too many ' . $kind . ' locations (Meta allows ' . self::LIMITS[$kind] . ').';
            }
        }

        if ($spec['exclude_interests'] !== []) {
            $errors['exclude_interests'] = 'Meta no longer allows excluding interests. Remove them and use excluded locations instead.';
        }

        $includeKeys = array_map(static fn ($l) => $l['type'] . ':' . $l['key'], $spec['include']);
        foreach ($spec['exclude'] as $loc) {
            if (in_array($loc['type'] . ':' . $loc['key'], $includeKeys, true)) {
                $errors['exclude'] = '"' . $loc['name'] . '" is both included and excluded.';
            }
        }

        if (in_array($category, self::RESTRICTED, true)) {
            if ($spec['age_min'] !== 18 || $spec['age_max'] !== 65) {
                $errors['age'] = 'Housing, employment and credit ads must target ages 18 to 65.';
            }
            if ($spec['gender'] !== 'all') {
                $errors['gender'] = 'Housing, employment and credit ads must target all genders.';
            }
            if ($spec['exclude'] !== []) {
                $errors['exclude'] = 'Housing, employment and credit ads cannot exclude locations (Meta rule).';
            }
            foreach (array_merge($spec['include'], $spec['exclude']) as $loc) {
                if ($loc['type'] === 'zip') {
                    $errors['include'] = 'PIN / postal codes cannot be used for housing, employment or credit ads.';
                }
                if (($loc['type'] === 'city' && $loc['radius'] > 0 && $loc['radius'] < 25) || ($loc['type'] === 'pin' && $loc['radius'] < 25)) {
                    $errors['radius'] = 'Housing, employment and credit ads need a radius of at least 25 km.';
                }
            }
            foreach (self::WORK_LISTS as $list) {
                if (($spec[$list] ?? []) !== []) {
                    $errors['work'] = 'Job title, employer and industry targeting cannot be used for housing, employment or credit ads.';
                }
            }
        }

        return $errors;
    }

    /**
     * One line saying who an audience is, for the campaign builder.
     *
     * @param array<string, mixed> $spec
     */
    public static function describe(array $spec, bool $advantage = false): string
    {
        $spec = self::sanitizeSpec($spec);
        $who  = ['male' => 'Men', 'female' => 'Women'][$spec['gender']] ?? 'Everyone';
        $text = $who . ' aged ' . $spec['age_min'] . ' to ' . $spec['age_max'] . ($spec['age_max'] >= 65 ? '+' : '');

        $places = array_column($spec['include'], 'name');
        if ($places !== []) {
            $more = count($places) - 5;
            $text .= ', in ' . implode(', ', array_slice($places, 0, 5)) . ($more > 0 ? ' and ' . $more . ' more' : '');
        }
        $excluded = array_column($spec['exclude'], 'name');
        if ($excluded !== []) {
            $text .= ', not in ' . implode(', ', array_slice($excluded, 0, 5));
        }
        $languages = array_column($spec['locales'], 'name');
        if ($languages !== []) {
            $text .= ', language ' . implode(' or ', array_slice($languages, 0, 5));
        }
        $like = array_column(array_merge($spec['interests'], $spec['behaviors'], $spec['work_positions'], $spec['work_employers'], $spec['industries']), 'name');
        if ($like !== []) {
            $text .= ', matching any of: ' . implode(', ', array_slice($like, 0, 8));
        }
        $text .= '.';

        return $advantage ? $text . ' Advantage+ audience: Meta may also show it to people outside this.' : $text;
    }

    /**
     * Meta targeting JSON from a sanitized spec.
     *
     * @param array<string, mixed> $spec
     *
     * @return array<string, mixed>
     */
    public static function buildTargeting(array $spec, bool $advantage = false): array
    {
        $targeting = [
            'geo_locations' => self::geo($spec['include'], true) + ['location_types' => ['home', 'recent']],
            'age_min'       => max(18, (int) $spec['age_min']),
            'age_max'       => min(65, (int) $spec['age_max']),
        ];
        $excluded = self::geo($spec['exclude'], false);
        if ($excluded !== []) {
            $targeting['excluded_geo_locations'] = $excluded;
        }
        if ($spec['gender'] === 'male') {
            $targeting['genders'] = [1];
        } elseif ($spec['gender'] === 'female') {
            $targeting['genders'] = [2];
        }
        if ($spec['locales'] !== []) {
            $targeting['locales'] = array_map(static fn ($l) => (int) $l['id'], $spec['locales']);
        }

        $flex = [];
        if ($spec['interests'] !== []) {
            $flex['interests'] = self::idName($spec['interests']);
        }
        if ($spec['behaviors'] !== []) {
            $flex['behaviors'] = self::idName($spec['behaviors']);
        }
        foreach (self::WORK_LISTS as $list) {
            if (($spec[$list] ?? []) !== []) {
                $flex[$list] = self::idName($spec[$list]);
            }
        }
        if ($flex !== []) {
            $targeting['flexible_spec'] = [$flex];
        }
        $targeting['targeting_automation'] = ['advantage_audience' => $advantage ? 1 : 0];

        return $targeting;
    }

    /**
     * @param list<array<string, mixed>> $locations
     *
     * @return array<string, mixed>
     */
    private static function geo(array $locations, bool $withRadius): array
    {
        $geo = [];
        foreach ($locations as $loc) {
            if ($loc['type'] === 'country') {
                $geo['countries'][] = $loc['key'];
            } elseif ($loc['type'] === 'region') {
                $geo['regions'][] = ['key' => $loc['key']];
            } elseif ($loc['type'] === 'city') {
                $city = ['key' => $loc['key']];
                if ($withRadius && $loc['radius'] > 0) {
                    $city['radius']        = $loc['radius'];
                    $city['distance_unit'] = 'kilometer';
                }
                $geo['cities'][] = $city;
            } elseif ($loc['type'] === 'zip') {
                $geo['zips'][] = ['key' => $loc['key']];
            } elseif ($loc['type'] === 'geo_market') {
                $geo['geo_markets'][] = ['key' => $loc['key']];
            } elseif ($loc['type'] === 'pin' && $withRadius) {
                $geo['custom_locations'][] = [
                    'latitude'      => $loc['latitude'],
                    'longitude'     => $loc['longitude'],
                    'radius'        => $loc['radius'],
                    'distance_unit' => 'kilometer',
                ];
            }
        }

        return $geo;
    }

    /**
     * @param list<mixed> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function cleanLocations(array $rows, bool $withRadius): array
    {
        $out  = [];
        $seen = [];
        foreach (array_slice($rows, 0, 3000) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $type = (string) ($row['type'] ?? '');
            $key  = trim((string) ($row['key'] ?? ''));
            if ($type === 'pin') {
                $pin = $withRadius ? self::cleanPin($row) : null;
                if ($pin !== null && ! isset($seen['pin:' . $pin['key']])) {
                    $seen['pin:' . $pin['key']] = true;
                    $out[]                      = $pin;
                }

                continue;
            }
            if (! in_array($type, self::LOCATION_TYPES, true)) {
                continue;
            }
            $valid = $type === 'country' ? preg_match('/^[A-Z]{2}$/', $key) : preg_match('/^[A-Za-z0-9:_-]{1,40}$/', $key);
            if (! $valid || isset($seen[$type . ':' . $key])) {
                continue;
            }
            $seen[$type . ':' . $key] = true;
            $out[]                    = [
                'key'          => $key,
                'type'         => $type,
                'name'         => mb_substr(trim((string) ($row['name'] ?? $key)), 0, 120),
                'country_code' => preg_match('/^[A-Z]{2}$/', (string) ($row['country_code'] ?? '')) ? (string) $row['country_code'] : '',
                'region'       => mb_substr(trim((string) ($row['region'] ?? '')), 0, 80),
                'radius'       => $withRadius && $type === 'city' ? max(0, (int) ($row['radius'] ?? 0)) : 0,
            ];
        }

        return $out;
    }

    /**
     * A map pin with a valid latitude, longitude and whole-km radius, else null. The key is the rounded point
     * (about 1 m), so the same pin is not added twice.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    public static function cleanPin(array $row): ?array
    {
        $lat = $row['latitude'] ?? null;
        $lng = $row['longitude'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        $lat = round((float) $lat, 5);
        $lng = round((float) $lng, 5);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }
        $radius = (int) round((float) ($row['radius'] ?? 0));
        $name   = mb_substr(trim(strip_tags((string) ($row['name'] ?? ''))), 0, 120);

        return [
            'key'          => sprintf('%.5f:%.5f', $lat, $lng),
            'type'         => 'pin',
            'name'         => $name !== '' ? $name : sprintf('%.5f, %.5f', $lat, $lng),
            'country_code' => preg_match('/^[A-Z]{2}$/', (string) ($row['country_code'] ?? '')) ? (string) $row['country_code'] : '',
            'region'       => '',
            'radius'       => $radius,
            'latitude'     => $lat,
            'longitude'    => $lng,
        ];
    }

    /**
     * @param list<mixed> $rows
     *
     * @return list<array{id: string, name: string}>
     */
    private static function cleanItems(array $rows, int $limit): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if (! preg_match('/^\d{1,30}$/', $id) || isset($out[$id])) {
                continue;
            }
            $out[$id] = ['id' => $id, 'name' => mb_substr(trim((string) ($row['name'] ?? $id)), 0, 120)];
        }

        return array_slice(array_values($out), 0, $limit);
    }

    /**
     * @param list<array{id: string, name: string}> $items
     *
     * @return list<array{id: string, name: string}>
     */
    private static function idName(array $items): array
    {
        return array_map(static fn ($i) => ['id' => $i['id'], 'name' => $i['name']], $items);
    }

    /** @return array{ok: bool, status: int, message: string} */
    private function err(int $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }
}

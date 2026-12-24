<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\SocialAccountModel;
use App\Models\SocialPostMetricModel;
use App\Models\SocialPostTargetModel;
use Config\MetaGraph;
use Config\Services;
use Throwable;

/**
 * Reads views, likes, comments, shares and reach back from Facebook, Instagram and YouTube
 * for posts published in the last 30 days, and stores one row per post target per run.
 * Needs pages_read_engagement / instagram_manage_insights on Meta and a YouTube read scope; a missing
 * permission only skips that post, it never breaks the run.
 */
class SocialInsightsService
{
    public const DAYS_TO_TRACK = 30;
    public const KEEP_DAYS     = 90;
    public const MAX_PER_RUN   = 300;

    private SocialPostTargetModel $targets;
    private SocialAccountModel $accounts;
    private SocialPostMetricModel $metrics;
    private SocialTokenService $tokens;

    public function __construct()
    {
        $this->targets  = model(SocialPostTargetModel::class);
        $this->accounts = model(SocialAccountModel::class);
        $this->metrics  = model(SocialPostMetricModel::class);
        $this->tokens   = new SocialTokenService();
    }

    /**
     * @return array{ok: bool, status: int, message: string, data: array{saved: int, skipped: int}}
     */
    public function run(): array
    {
        $count = ['saved' => 0, 'skipped' => 0];

        try {
            $since = date('Y-m-d H:i:s', time() - self::DAYS_TO_TRACK * 86400);
            $rows  = $this->targets
                ->select('social_post_targets.id, social_post_targets.external_id, social_post_targets.account_id, p.type, a.platform')
                ->join('social_posts p', 'p.id = social_post_targets.post_id')
                ->join('social_accounts a', 'a.id = social_post_targets.account_id')
                ->where('social_post_targets.status', 'published')
                ->where('social_post_targets.external_id !=', '')
                ->where('social_post_targets.published_at >=', $since)
                ->whereIn('a.platform', ['facebook', 'instagram', 'youtube'])
                ->where('a.status', 'active')
                ->orderBy('social_post_targets.published_at', 'DESC')
                ->findAll(self::MAX_PER_RUN);
            $rows = is_array($rows) ? $rows : [];

            $accountCache = [];
            $now          = date('Y-m-d H:i:s');
            foreach ($rows as $row) {
                $accountId = (int) $row['account_id'];
                if (! array_key_exists($accountId, $accountCache)) {
                    $account              = $this->accounts->find($accountId);
                    $accountCache[$accountId] = is_array($account) ? $this->tokens->prepare($account) : null;
                }
                $account = $accountCache[$accountId];
                if ($account === null) {
                    $count['skipped']++;
                    continue;
                }

                $numbers = $this->read((string) $row['platform'], (string) $account['access_token'], (string) $row['external_id'], (string) $row['type']);
                if ($numbers === null) {
                    $count['skipped']++;
                    continue;
                }
                $this->metrics->insert([
                    'target_id'   => (int) $row['id'],
                    'captured_at' => $now,
                    'views'       => $numbers['views'],
                    'likes'       => $numbers['likes'],
                    'comments'    => $numbers['comments'],
                    'shares'      => $numbers['shares'],
                    'reach'       => $numbers['reach'],
                ]);
                $count['saved']++;
            }

            $this->metrics->where('captured_at <', date('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400))->delete();
        } catch (Throwable $e) {
            log_message('error', 'SocialInsightsService::run ' . $e::class . ': ' . $e->getMessage());

            return ['ok' => false, 'status' => 500, 'message' => 'Could not read the post numbers.', 'data' => $count];
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Done', 'data' => $count];
    }

    /**
     * Latest saved numbers for the given post targets, one query.
     *
     * @param list<int> $targetIds
     * @return array<int, array<string, mixed>> target_id => row
     */
    public function latestFor(array $targetIds): array
    {
        $targetIds = array_values(array_unique(array_filter(array_map('intval', $targetIds))));
        if ($targetIds === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($targetIds), '?'));
        $sql   = 'SELECT m.target_id, m.captured_at, m.views, m.likes, m.comments, m.shares, m.reach FROM social_post_metrics m'
            . ' JOIN (SELECT MAX(id) AS last_id FROM social_post_metrics WHERE target_id IN (' . $marks . ') GROUP BY target_id) x ON x.last_id = m.id';
        $found = db_connect()->query($sql, $targetIds)->getResultArray();

        $byTarget = [];
        foreach ($found as $row) {
            $byTarget[(int) $row['target_id']] = $row;
        }

        return $byTarget;
    }

    /**
     * @return array{views: int, likes: int, comments: int, shares: int, reach: int}|null null when the platform gave no usable answer
     */
    private function read(string $platform, string $token, string $externalId, string $type): ?array
    {
        if ($token === '' || preg_match('/^[A-Za-z0-9_\-]{4,100}$/', $externalId) !== 1) {
            return null;
        }
        if ($platform === 'facebook') {
            return $this->readFacebook($token, $externalId, $type);
        }
        if ($platform === 'instagram') {
            return $this->readInstagram($token, $externalId);
        }

        return $this->readYouTube($token, $externalId);
    }

    /**
     * @return array{views: int, likes: int, comments: int, shares: int, reach: int}|null
     */
    private function readFacebook(string $token, string $id, string $type): ?array
    {
        $fields = in_array($type, ['reel', 'short'], true)
            ? 'likes.summary(true).limit(0),comments.summary(true).limit(0)'
            : 'reactions.summary(total_count).limit(0),comments.summary(true).limit(0)';
        $main = $this->httpGet(MetaGraph::base() . '/' . $id, ['fields' => $fields], $token);
        if ($main === null && str_starts_with($fields, 'reactions')) {
            // A normal post can also hold a video, and the Video node has likes but no reactions.
            $main = $this->httpGet(MetaGraph::base() . '/' . $id, ['fields' => 'likes.summary(true).limit(0),comments.summary(true).limit(0)'], $token);
        }
        if ($main === null) {
            return null;
        }
        $likes = (int) ($main['reactions']['summary']['total_count'] ?? $main['likes']['summary']['total_count'] ?? 0);

        // Photos have no share count, so this is asked on its own and may fail without losing the rest.
        $shares = 0;
        $extra  = $this->httpGet(MetaGraph::base() . '/' . $id, ['fields' => 'shares'], $token);
        if ($extra !== null) {
            $shares = (int) ($extra['shares']['count'] ?? 0);
        }

        return ['views' => 0, 'likes' => $likes, 'comments' => (int) ($main['comments']['summary']['total_count'] ?? 0), 'shares' => $shares, 'reach' => 0];
    }

    /**
     * @return array{views: int, likes: int, comments: int, shares: int, reach: int}|null
     */
    private function readInstagram(string $token, string $id): ?array
    {
        $main = $this->httpGet(MetaGraph::base() . '/' . $id, ['fields' => 'like_count,comments_count'], $token);
        if ($main === null) {
            return null;
        }

        $views = 0;
        $reach = 0;
        $share = 0;
        // Insights can be refused for old or story-like media, so this call is optional.
        $insights = $this->httpGet(MetaGraph::base() . '/' . $id . '/insights', ['metric' => 'reach,views,shares'], $token);
        if ($insights === null) {
            $insights = $this->httpGet(MetaGraph::base() . '/' . $id . '/insights', ['metric' => 'reach'], $token);
        }
        foreach ((array) ($insights['data'] ?? []) as $item) {
            $value = (int) ($item['values'][0]['value'] ?? $item['total_value']['value'] ?? 0);
            if (($item['name'] ?? '') === 'reach') {
                $reach = $value;
            } elseif (($item['name'] ?? '') === 'views') {
                $views = $value;
            } elseif (($item['name'] ?? '') === 'shares') {
                $share = $value;
            }
        }

        return ['views' => $views, 'likes' => (int) ($main['like_count'] ?? 0), 'comments' => (int) ($main['comments_count'] ?? 0), 'shares' => $share, 'reach' => $reach];
    }

    /**
     * @return array{views: int, likes: int, comments: int, shares: int, reach: int}|null
     */
    private function readYouTube(string $token, string $id): ?array
    {
        $body = $this->httpGet('https://www.googleapis.com/youtube/v3/videos', ['part' => 'statistics', 'id' => $id], $token);
        $stat = $body['items'][0]['statistics'] ?? null;
        if (! is_array($stat)) {
            return null;
        }

        return ['views' => (int) ($stat['viewCount'] ?? 0), 'likes' => (int) ($stat['likeCount'] ?? 0), 'comments' => (int) ($stat['commentCount'] ?? 0), 'shares' => 0, 'reach' => 0];
    }

    /**
     * @param array<string, string> $query
     * @return array<string, mixed>|null decoded JSON, or null on any error (the token and the body are never logged)
     */
    protected function httpGet(string $url, array $query, string $token): ?array
    {
        try {
            $client   = Services::curlrequest(['timeout' => 30, 'http_errors' => false], null, null, false);
            $response = $client->get($url, ['query' => $query, 'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']]);
            $status   = $response->getStatusCode();
            $body     = json_decode((string) $response->getBody(), true);
            if ($status < 200 || $status >= 300 || ! is_array($body) || isset($body['error'])) {
                log_message('info', 'SocialInsightsService http=' . $status . ' host=' . (string) parse_url($url, PHP_URL_HOST));

                return null;
            }

            return $body;
        } catch (Throwable $e) {
            log_message('error', 'SocialInsightsService::httpGet ' . $e::class);

            return null;
        }
    }
}

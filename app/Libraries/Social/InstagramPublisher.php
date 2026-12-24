<?php

declare(strict_types=1);

namespace App\Libraries\Social;

use App\Models\SocialPostTargetModel;
use Throwable;

/**
 * Instagram Business/Creator: image, Reel and Story via the Content Publishing API.
 * external_id is the Instagram user id. Instagram has no scheduling API, so the cron calls this at the due time.
 * A video can need minutes of processing: the container id is kept in social_post_targets.options (ig_container),
 * so a later run continues with the same container instead of uploading again.
 */
class InstagramPublisher extends MetaGraphPublisher
{
    private const POLL_TRIES   = 6;
    private const POLL_SECONDS = 5;

    public function platform(): string
    {
        return 'instagram';
    }

    public function publish(array $account, array $post, string $caption, ?string $mediaUrl): array
    {
        $igId  = (string) ($account['external_id'] ?? '');
        $token = (string) ($account['access_token'] ?? '');
        if ($igId === '' || $token === '') {
            return ['ok' => false, 'status' => 400, 'message' => 'Instagram account is not connected.'];
        }
        if ($mediaUrl === null || $mediaUrl === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Instagram posts need an image or video.'];
        }

        $type    = (string) ($post['type'] ?? 'post');
        $isVideo = in_array($type, ['reel', 'short'], true)
            || preg_match('/\.(mp4|mov|m4v)(\?|$)/i', $mediaUrl) === 1;

        $params = ['caption' => $caption];
        if ($type === 'story') {
            unset($params['caption']);
            $params['media_type'] = 'STORIES';
            $params[$isVideo ? 'video_url' : 'image_url'] = $mediaUrl;
        } elseif ($isVideo) {
            $params['media_type'] = 'REELS';
            $params['video_url']  = $mediaUrl;
        } else {
            $params['image_url'] = $mediaUrl;
        }

        // The media link is signed anew on every run, so the asset id stands for the file.
        $key     = sha1(json_encode([$igId, $type, $caption, (int) ($post['asset_id'] ?? 0)]));
        $saved   = $post['target_options']['ig_container'] ?? null;
        $saved   = is_array($saved) && ($saved['key'] ?? '') === $key && (string) ($saved['id'] ?? '') !== '' ? $saved : null;
        $resumed = $saved !== null;

        if ($resumed && (string) ($saved['media_id'] ?? '') !== '') {
            return $this->published((string) $saved['media_id'], $token);
        }
        if (! $resumed) {
            $container = $this->graph('POST', $igId . '/media', $token, $params);
            if (! $container['ok']) {
                return $this->fail($container);
            }
            $saved = ['key' => $key, 'id' => (string) ($container['body']['id'] ?? '')];
            if ($saved['id'] === '') {
                return ['ok' => false, 'status' => 502, 'message' => 'Instagram did not accept the media.'];
            }
            $this->keepContainer($account, $post, $saved);
        }
        $containerId = (string) $saved['id'];

        for ($i = 0; $i < self::POLL_TRIES; $i++) {
            $s = $this->graph('GET', $containerId, $token, ['fields' => 'status_code']);
            if (! $s['ok']) {
                if ($resumed && ($s['code'] ?? 0) === 100) {
                    // The container is gone. After a publish call it may be live already, so never upload it again.
                    if (! empty($saved['sent'])) {
                        return ['ok' => false, 'status' => 409, 'message' => 'This post may already be on Instagram. Check the Instagram account before posting it again.'];
                    }

                    return $this->startAgain($account, $post);
                }

                return $this->fail($s);
            }
            $code = (string) ($s['body']['status_code'] ?? '');
            if ($code === 'PUBLISHED') {
                // An earlier run published it but its answer was lost.
                return $this->published('', $token);
            }
            if ($code === 'FINISHED') {
                break;
            }
            if ($code === 'ERROR' || $code === 'EXPIRED') {
                if ($resumed) {
                    return $this->startAgain($account, $post);
                }
                $this->keepContainer($account, $post, null);

                return ['ok' => false, 'status' => 422, 'message' => 'Instagram could not process this media. Check format and length.'];
            }
            if ($i === self::POLL_TRIES - 1) {
                return ['ok' => false, 'status' => 202, 'message' => 'Instagram is still processing the media.', 'retry' => true];
            }
            $this->wait(self::POLL_SECONDS);
        }

        $saved['sent'] = 1;
        $this->keepContainer($account, $post, $saved);
        $pub = $this->graph('POST', $igId . '/media_publish', $token, ['creation_id' => $containerId]);
        if (! $pub['ok']) {
            return $this->fail($pub);
        }
        $saved['media_id'] = (string) ($pub['body']['id'] ?? '');
        $this->keepContainer($account, $post, $saved);

        return $this->published($saved['media_id'], $token);
    }

    /** @return array<string, mixed> */
    private function published(string $mediaId, string $token): array
    {
        $link = $mediaId !== '' ? $this->graph('GET', $mediaId, $token, ['fields' => 'permalink']) : ['ok' => false];

        return ['ok' => true, 'status' => 200, 'message' => 'Published', 'data' => [
            'external_id'  => $mediaId,
            'external_url' => $link['ok'] ? (string) ($link['body']['permalink'] ?? '') : '',
        ]];
    }

    /**
     * The kept container failed or expired without being published: forget it, the next run uploads the file again.
     *
     * @param array<string, mixed> $account
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function startAgain(array $account, array $post): array
    {
        $this->keepContainer($account, $post, null);

        return ['ok' => false, 'status' => 503, 'message' => 'Instagram could not process this media. It will be uploaded again.', 'retry' => true];
    }

    /**
     * Saves the container in the options JSON of this post's target (one row per post and account); null removes it.
     *
     * @param array<string, mixed>      $account
     * @param array<string, mixed>      $post
     * @param array<string, mixed>|null $container
     */
    protected function keepContainer(array $account, array $post, ?array $container): void
    {
        $options = is_array($post['target_options'] ?? null) ? $post['target_options'] : [];
        unset($options['ig_container']);
        if ($container !== null) {
            $options['ig_container'] = $container;
        }

        try {
            model(SocialPostTargetModel::class)->builder()
                ->where('post_id', (int) ($post['id'] ?? 0))
                ->where('account_id', (int) ($account['id'] ?? 0))
                ->update(['options' => $options !== [] ? json_encode($options) : null]);
        } catch (Throwable $e) {
            log_message('error', self::class . '::keepContainer post=' . ($post['id'] ?? 0) . ' ' . $e::class);
        }
    }

    protected function wait(int $seconds): void
    {
        sleep($seconds);
    }
}

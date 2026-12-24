<?php

declare(strict_types=1);

/**
 * Pure-logic checks for Facebook Page / Instagram: error texts, webhook fields of our own app, Instagram account
 * ownership, the kept Instagram container and test lead deletion. No database and no network.
 *
 * Run: php tests/PageChannelsUnitTest.php
 */

define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require FCPATH . '../app/Config/Paths.php';
$paths = new \Config\Paths();
require $paths->systemDirectory . '/Boot.php';
\CodeIgniter\Boot::bootSpark($paths);

use App\Libraries\FacebookLeadConnectService;
use App\Libraries\FacebookLeadService;
use App\Libraries\MetaApiErrorMapper;
use App\Libraries\MetaPageMessagingAPI;
use App\Libraries\Social\InstagramPublisher;
use App\Libraries\SocialInsightsService;
use App\Libraries\WhatsAppConsentService;

$pass = 0;
$fail = 0;

function pageCheck(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

/** A test double without its constructor (no settings, no database). */
function bare(string $class): object
{
    return (new ReflectionClass($class))->newInstanceWithoutConstructor();
}

function callOn(object $obj, string $method, array $args = []): mixed
{
    $m = new ReflectionMethod($obj, $method);
    $m->setAccessible(true);

    return $m->invoke($obj, ...$args);
}

echo "=== Page channels unit test ===\n\n";

// ---- WhatsApp error texts go by code
$h = static fn (string $raw, ?int $status = null, mixed $code = null): string => MetaApiErrorMapper::humanize($raw, $status, $code);
pageCheck('#100 invalid parameter is not "template variables"', ! str_contains($h('(#100) Invalid parameter', 400, '100'), 'variables') && ! str_contains($h('(#100) Invalid parameter', 400, '100'), 'Phone Number ID'));
pageCheck('#100 unsupported get request is the Phone Number ID', str_contains($h('Unsupported get request. Object does not exist', 400, '100'), 'Phone Number ID'));
pageCheck('132000 is template variables', str_contains($h('(#132000) Number of parameters does not match', 400, '132000'), 'template variables'));
pageCheck('132012 is a format problem, not a language problem', ! str_contains($h('Parameter format does not match format in the created template', 400, '132012'), 'language'));
pageCheck('131047 is the 24-hour window', str_contains($h('Re-engagement message', 400, '131047'), '24-hour'));
pageCheck('unknown code never shows the raw text', ! str_contains($h('Secret internal detail', 400, '999999'), 'Secret'));
pageCheck('raw text without a code keeps the queue code', WhatsAppConsentService::extractErrorCode($h('(#131026) Message undeliverable')) === '131026');
pageCheck('a mapped message with a marker is not mapped again', $h('Title: the parameter text [Meta #100]', 400) === 'Title: the parameter text [Meta #100]');
pageCheck('a message of this app stays readable', $h('Template name is required.') === 'Template name is required.');

// ---- Facebook / Instagram error texts
$p = static fn (string $raw, ?int $status = null, mixed $code = null): string => MetaApiErrorMapper::humanizePage($raw, $status, $code);
pageCheck('Page wording has no WhatsApp', ! str_contains($p('(#100) Param x must be y', 400, 100) . $p('odd', 400, 5555) . $p('x', 401), 'WhatsApp'));
pageCheck('subcode is read from the Page exception text', str_contains($p('Meta Page API 400: (#10) sent outside of allowed window [10]/2018278'), '24-hour'));
pageCheck('code 0 counts as no code', ! str_contains($p('boom', 500, 0), 'boom'));

$u = static fn (Throwable $e, string $c = 'whatsapp'): string => MetaApiErrorMapper::forUser($e, $c);
pageCheck('user text has no marker', $u(new RuntimeException('Outside the 24-hour window. [Meta #131047]', 400)) === 'Outside the 24-hour window.');
pageCheck('Messenger error is plain', ! str_contains($u(new RuntimeException('Meta Page API 400: (#551) raw words [551]'), 'messenger'), 'raw words'));
pageCheck('wallet message stays', $u(new RuntimeException('Insufficient wallet balance. Recharge to send.')) === 'Insufficient wallet balance. Recharge to send.');
pageCheck('external provider detail is hidden', ! str_contains($u(new RuntimeException('External WhatsApp API error: HTTP 400: raw words', 400)), 'raw words'));
pageCheck('cURL detail is hidden', ! str_contains($u(new RuntimeException('Meta WhatsApp API request failed: 28 : timed out host x')), 'host x'));
pageCheck('database and PHP errors are hidden', ! str_contains($u(new \CodeIgniter\Database\Exceptions\DatabaseException('Unknown column secret')) . $u(new TypeError('secret')), 'secret'));

// ---- subscribed_apps: only our own app's row
$rows = [
    ['id' => '111', 'name' => 'Other CRM', 'subscribed_fields' => ['leadgen', 'feed']],
    ['id' => '222', 'name' => 'Ours', 'subscribed_fields' => ['messages']],
];
pageCheck('fields of our app only', MetaPageMessagingAPI::fieldsOfApp($rows, '222') === ['messages']);
pageCheck('no app id means no fields', MetaPageMessagingAPI::fieldsOfApp($rows, '') === []);

final class PageApiFake extends MetaPageMessagingAPI
{
    /** @var array<string, array<string, mixed>> */
    public array $answers = [];

    public function setPage(string $id): void
    {
        $this->pageId          = $id;
        $this->pageAccessToken = 'x';
    }

    public function request(string $method, string $endpoint, ?array $data = null): array
    {
        return $this->answers[$endpoint] ?? [];
    }
}
$api = bare(PageApiFake::class);
$api->setPage('10001');
$api->answers = ['10001/subscribed_apps' => ['data' => $rows], 'app' => ['id' => '222']];
pageCheck('another app on leadgen does not count as subscribed', $api->isLeadgenSubscribed() === false);
$api->answers['app'] = ['id' => '111'];
pageCheck('our own leadgen row counts', $api->isLeadgenSubscribed() === true);
$api->answers['me'] = ['id' => '10001', 'instagram_business_account' => ['id' => '17841400000000001']];
pageCheck('linked Instagram id of the Page', $api->linkedInstagramId() === '17841400000000001');
$api->answers['me']['id'] = '99999';
pageCheck('a token that is not this Page proves nothing', $api->linkedInstagramId() === '');

// ---- Instagram ownership: a saved id routes only after Meta confirmed it
final class LeadServiceFake extends FacebookLeadService
{
    /** @var list<string> */
    public array $pages = [];
    public string $confirmed = '';
    public int $asked = 0;

    protected function pagesOfInstagram(string $instagramId): array
    {
        return $this->pages;
    }

    protected function confirmInstagram(string $pageId, string $instagramId): bool
    {
        $this->asked++;
        if ($pageId === 'fail') {
            throw new RuntimeException('offline');
        }

        return $pageId === $this->confirmed;
    }
}
$ig    = 'unit' . bin2hex(random_bytes(6)); // a fresh id, so an earlier run's cache is never read
$leads = new LeadServiceFake();
$owns  = static fn (): bool => callOn($leads, 'currentTenantOwnsInstagram', [$ig]);
pageCheck('no saved id: not owned, Meta is not asked', $owns() === false && $leads->asked === 0);
$leads->pages = ['pageA'];
pageCheck('typed id that Meta does not confirm: not owned', $owns() === false);
$leads->pages = ['fail'];
pageCheck('Meta not reachable: not owned', $owns() === false);
$leads->pages     = ['pageB'];
$leads->confirmed = 'pageB';
pageCheck('confirmed id: owned', $owns() === true);

// ---- Instagram container is kept and never published twice
final class InstagramFake extends InstagramPublisher
{
    /** @var list<string> */
    public array $calls = [];
    /** @var list<string> */
    public array $statuses = [];
    public bool $publishFails = false;
    public ?array $kept = null;

    protected function graph(string $method, string $path, string $token, array $params = []): array
    {
        $this->calls[] = $method . ' ' . $path;
        $ok = static fn (array $body): array => ['ok' => true, 'status' => 200, 'body' => $body, 'message' => '', 'retry' => false];
        if ($path === '5/media') {
            return $ok(['id' => 'c' . count($this->calls)]);
        }
        if ($path === '5/media_publish') {
            return $this->publishFails ? ['ok' => false, 'status' => 502, 'body' => [], 'message' => 'timeout', 'retry' => true] : $ok(['id' => 'm1']);
        }
        if ($path === 'm1') {
            return $ok(['permalink' => 'https://example.test/p']);
        }
        $status = count($this->statuses) > 1 ? array_shift($this->statuses) : $this->statuses[0];
        if ($status === 'GONE') {
            return ['ok' => false, 'status' => 400, 'body' => [], 'message' => 'gone', 'retry' => false, 'code' => 100];
        }

        return $ok(['status_code' => $status]);
    }

    protected function keepContainer(array $account, array $post, ?array $container): void
    {
        $this->kept = $container;
    }

    protected function wait(int $seconds): void
    {
    }

    /** One run of the publisher with whatever the last run kept. */
    public function go(array $statuses, string $caption = 'Hi'): array
    {
        $this->calls    = [];
        $this->statuses = $statuses;
        $post           = ['id' => 1, 'asset_id' => 7, 'type' => 'reel', 'target_options' => $this->kept !== null ? ['ig_container' => $this->kept] : []];

        // the signed link is different on every run
        return $this->publish(['id' => 2, 'external_id' => '5', 'access_token' => 't'], $post, $caption, 'https://example.test/' . random_int(1, 9999999) . '.mp4');
    }
}
$igp = new InstagramFake();
$r   = $igp->go(['IN_PROGRESS']);
pageCheck('slow video: retry later, container kept', ! $r['ok'] && $r['retry'] === true && ($igp->kept['id'] ?? '') === 'c1');
$r = $igp->go(['FINISHED']);
pageCheck('next run publishes the same container without a new upload', $r['ok'] && ! in_array('POST 5/media', $igp->calls, true) && $r['data']['external_id'] === 'm1');
$r = $igp->go(['FINISHED']);
pageCheck('a run after a crash does not publish again', $r['ok'] && $igp->calls === ['GET m1']);

$igp = new InstagramFake();
$igp->publishFails = true;
$igp->go(['FINISHED']);
$r = $igp->go(['PUBLISHED']);
pageCheck('lost publish answer: seen as published', $r['ok'] && ! in_array('POST 5/media_publish', $igp->calls, true));
$r = $igp->go(['GONE']);
pageCheck('unknown state after a publish call: no new upload', ! $r['ok'] && empty($r['retry']) && $igp->kept !== null);

$igp = new InstagramFake();
$igp->go(['IN_PROGRESS']);
$r = $igp->go(['EXPIRED']);
pageCheck('expired container is dropped and uploaded again later', $r['retry'] === true && $igp->kept === null);
$igp->go(['IN_PROGRESS']);
$igp->go(['IN_PROGRESS'], 'New caption');
pageCheck('changed caption makes a new container', in_array('POST 5/media', $igp->calls, true));

// ---- test leads are deleted by their own id
final class ConnectFake extends FacebookLeadConnectService
{
    /** @var list<string> */
    public array $deleted = [];
    public bool $refuse = false;

    protected function graph(string $path, array $query, string $token): array
    {
        return ['data' => [['id' => '777001'], ['id' => 'bad/id']]];
    }

    protected function graphDelete(string $path, string $token): array
    {
        $this->deleted[] = $path;

        return $this->refuse ? ['error' => ['message' => 'no']] : ['success' => true];
    }
}
$connect = bare(ConnectFake::class);
callOn($connect, 'deleteTestLeads', ['555001', 't']);
pageCheck('old test lead deleted by lead id', $connect->deleted === ['777001']);
$connect->refuse = true;
$message = '';
try {
    callOn($connect, 'deleteTestLeads', ['555001', 't']);
} catch (RuntimeException $e) {
    $message = $e->getMessage();
}
pageCheck('a refused delete is reported', str_contains($message, 'could not be deleted'));

// ---- a video in a normal post: likes instead of reactions
final class InsightsFake extends SocialInsightsService
{
    protected function httpGet(string $url, array $query, string $token): ?array
    {
        if (str_starts_with($query['fields'], 'reactions')) {
            return null;
        }

        return ['likes' => ['summary' => ['total_count' => 4]], 'comments' => ['summary' => ['total_count' => 2]]];
    }
}
$m = new ReflectionMethod(SocialInsightsService::class, 'readFacebook');
$m->setAccessible(true);
$numbers = $m->invoke(bare(InsightsFake::class), 't', '12345', 'post');
pageCheck('video in a normal post keeps its likes and comments', ($numbers['likes'] ?? 0) === 4 && ($numbers['comments'] ?? 0) === 2);
pageCheck('Social login asks for Instagram insights', str_contains((string) (new ReflectionClassConstant(\App\Libraries\SocialAccountService::class, 'SCOPES'))->getValue(), 'instagram_manage_insights'));

echo "\nPassed: {$pass}  Failed: {$fail}\n";
exit($fail > 0 ? 1 : 0);

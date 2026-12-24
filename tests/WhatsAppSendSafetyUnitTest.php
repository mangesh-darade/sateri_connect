<?php

declare(strict_types=1);

/**
 * WhatsApp send safety: no duplicate sends, reactions, dropped senders, named variables, media errors,
 * registration PIN, template category, several attachments.
 * No database and no outside network: a stub on 127.0.0.1 plays the Graph API.
 *
 * Run: php tests/WhatsAppSendSafetyUnitTest.php
 */

if (PHP_SAPI === 'cli-server') {
    // Stub mode: count the hit, answer with the status in the path.
    file_put_contents((string) getenv('STUB_LOG'), $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
    preg_match('#/s(\d{3})(slow)?#', $_SERVER['REQUEST_URI'], $m);
    if (! empty($m[2])) {
        sleep(3);
    }
    http_response_code((int) ($m[1] ?? 200));
    header('Content-Type: application/json');
    echo ($m[1] ?? '') === '500' ? '{"error":{"message":"secret detail","code":131016}}' : '{"messages":[{"id":"wamid.1"}],"success":true}';

    return;
}

define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
chdir(FCPATH);
require FCPATH . '../app/Config/Paths.php';
$paths = new \Config\Paths();
require $paths->systemDirectory . '/Boot.php';
\CodeIgniter\Boot::bootSpark($paths);

use App\Libraries\MetaCloudAPI;
use App\Libraries\WhatsAppConsentService as Consent;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

final class SafetySettings extends \App\Libraries\SettingsService
{
    public function __construct()
    {
    }

    public function getMetaConfig(): array
    {
        return ['access_token' => 'stub', 'phone_number_id' => '1', 'waba_id' => '2', 'api_version' => 'v25.0'];
    }
}

final class SafetyApi extends MetaCloudAPI
{
    public string $mediaUrl = '';

    public function getMediaUrl(string $mediaId): array
    {
        return ['url' => $this->mediaUrl, 'mime_type' => 'image/jpeg'];
    }
}

echo "=== WhatsApp Send Safety Unit Test ===\n\n";

$free = static function (): int {
    $s = stream_socket_server('tcp://127.0.0.1:0');
    $p = (int) substr(strrchr((string) stream_socket_get_name($s, false), ':'), 1);
    fclose($s);

    return $p;
};
$port = $free();
$log  = tempnam(sys_get_temp_dir(), 'stub');
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, __FILE__], [1 => ['file', $log . '.out', 'w'], 2 => ['file', $log . '.out', 'a']], $pipes, null, ['STUB_LOG' => $log] + getenv());
for ($i = 0; $i < 50 && ! ($c = @fsockopen('127.0.0.1', $port)); $i++) {
    usleep(100000);
}
if (! empty($c)) {
    fclose($c);
}

$cfg = new \Config\WhatsApp();
$cfg->graphBaseUrl      = 'http://127.0.0.1:' . $port;
$cfg->maxRetries        = 2;
$cfg->retryDelaySeconds = 0;
$cfg->defaultTimeout    = 1;
$api = new SafetyApi(new SafetySettings(), $cfg);

$run = static function (string $method, string $endpoint, array $data = []) use ($api, $log): array {
    file_put_contents($log, '');
    $error = null;
    try {
        $api->request($method, $endpoint, $data);
    } catch (Throwable $e) {
        $error = $e;
    }
    clearstatcache();

    return ['hits' => count(file($log)), 'msg' => $error ? $error->getMessage() : '', 'code' => $error ? $error->getCode() : 0];
};

// --- Duplicate sends -----------------------------------------------------
$r = $run('POST', 's200/messages', ['type' => 'text']);
check('a normal send works', $r['hits'] === 1 && $r['msg'] === '');
$r = $run('POST', 's500/messages', ['type' => 'text']);
check('send + HTTP 500 is posted once', $r['hits'] === 1);
check('send + HTTP 500 says delivery is not confirmed', str_starts_with($r['msg'], Consent::UNCONFIRMED_PREFIX) && $r['code'] === 500);
check('provider detail is not shown', ! str_contains($r['msg'], 'secret detail'));
check('send + HTTP 500 is not retried by the queue', ! Consent::isRetryableError($r['msg']));
$r = $run('POST', 's429/messages', ['type' => 'text']);
check('send + HTTP 429 is repeated', $r['hits'] === 3);
check('send + HTTP 429 stays retryable for the queue', Consent::isRetryableError($r['msg']) && Consent::isRateLimitError($r['msg'], $r['code']));
$r = $run('GET', 's500/subscribed_apps');
check('a read is still repeated on HTTP 500', $r['hits'] === 3);
$r = $run('POST', 's200slow/messages', ['type' => 'text']);
check('send + timeout is posted once and not confirmed', $r['hits'] === 1 && str_starts_with($r['msg'], Consent::UNCONFIRMED_PREFIX));
sleep(3); // the one-at-a-time stub is still busy with the slow request

$dead = new \Config\WhatsApp();
$dead->graphBaseUrl = 'http://127.0.0.1:' . $free();
$msg = '';
try {
    (new SafetyApi(new SafetySettings(), $dead))->request('POST', '1/messages', ['type' => 'text']);
} catch (Throwable $e) {
    $msg = $e->getMessage();
}
check('no connection = clear "not sent" error, not retried', $msg === Consent::NOT_SENT_MESSAGE && ! Consent::isRetryableError($msg));

foreach ([
    'External WhatsApp API error: HTTP 502: Bad gateway',
    'External WhatsApp API request failed: 28 : timed out',
    'Meta Page API 503: Service unavailable [2]',
    '28 : Operation timed out',
    'Send failed during campaign start (not retried automatically).',
] as $old) {
    check('not resent: ' . $old, ! Consent::isRetryableError($old));
}
check('a rejected send can still be retried', Consent::isRetryableError('External WhatsApp API error: HTTP 429: slow down'));

$queue = (string) file_get_contents(__DIR__ . '/../app/Libraries/QueueService.php');
check('queue: a sent message is not requeued when recording it fails', str_contains($queue, 'if ($accepted) {'));
check('queue: interrupted sends fail before stuck rows are reclaimed', strpos($queue, '$this->failInterruptedSends();') < strpos($queue, '$this->queue->claimPending('));

// --- Media download ------------------------------------------------------
foreach (['200' => false, '401' => true, '404' => true] as $status => $mustFail) {
    $api->mediaUrl = 'http://127.0.0.1:' . $port . '/s' . $status;
    $failed = false;
    try {
        $api->downloadMedia('1');
    } catch (Throwable $e) {
        $failed = true;
    }
    check('media download HTTP ' . $status . ($mustFail ? ' fails' : ' works'), $failed === $mustFail);
}
proc_terminate($proc);
proc_close($proc);
@unlink($log);
@unlink($log . '.out');

// --- Named variables -----------------------------------------------------
$guard = (new ReflectionClass(\App\Libraries\WhatsAppTemplateSendGuard::class))->newInstanceWithoutConstructor();
$named = $guard->buildBodyComponents(['body' => 'Hi {{first_name}}, order {{order_id}}'], ['order_id' => 'A1', 'first_name' => 'Asha']);
check('named variables carry parameter_name', array_column($named[0]['parameters'], 'text', 'parameter_name') === ['first_name' => 'Asha', 'order_id' => 'A1']);
$numbered = $guard->buildBodyComponents(['body' => 'Hi {{1}}'], ['1' => 'Asha']);
check('numbered variables have no parameter_name', ! isset($numbered[0]['parameters'][0]['parameter_name']));

// --- Category ------------------------------------------------------------
check('category from Meta wins', MetaCloudAPI::createdCategory(['category' => 'marketing'], 'UTILITY') === 'MARKETING');
check('missing or odd category keeps the requested one', MetaCloudAPI::createdCategory([], 'UTILITY') === 'UTILITY'
    && MetaCloudAPI::createdCategory(['data' => ['category' => 'X']], 'UTILITY') === 'UTILITY');
$flag = [];
foreach (['Libraries/StandardTemplateOnboarding', 'Libraries/WhatsAppConsentService', 'Controllers/Templates', 'Commands/CreateTestTemplate', 'Commands/SafeUtilityTemplates', 'Commands/UtilityEnTemplates'] as $f) {
    if (str_contains((string) file_get_contents(__DIR__ . '/../app/' . $f . '.php'), 'allow_category_change')) {
        $flag[] = $f;
    }
}
check('allow_category_change is not sent', $flag === []);

// --- Registration PIN ----------------------------------------------------
$signup = (new ReflectionClass(\App\Libraries\MetaEmbeddedSignup::class))->newInstanceWithoutConstructor();
$pin    = new ReflectionMethod($signup, 'randomPin');
$pin->setAccessible(true);
$pins = [];
for ($i = 0; $i < 50; $i++) {
    $pins[] = $pin->invoke($signup);
}
check('PIN is 6 digits, random, never 000000', count(preg_grep('/^\d{6}$/', $pins)) === 50 && count(array_unique($pins)) > 40 && ! in_array('000000', $pins, true));

// --- Webhook -------------------------------------------------------------
$hook = (new ReflectionClass(\App\Controllers\Webhooks::class))->newInstanceWithoutConstructor();
$att  = new ReflectionMethod($hook, 'pageAttachments');
$att->setAccessible(true);
$list = $att->invoke($hook, ['attachments' => [
    ['type' => 'image', 'payload' => ['url' => 'https://a.test/1.jpg']],
    ['type' => 'video', 'payload' => ['url' => 'https://a.test/2.mp4']],
]]);
check('all attachments are read, in order', array_column($list, 'type') === ['image', 'video'] && $list[1]['url'] === 'https://a.test/2.mp4');
check('no attachments = empty list', $att->invoke($hook, ['text' => 'hi']) === []);

$src     = (string) file_get_contents(__DIR__ . '/../app/Controllers/Webhooks.php');
$inbound = substr($src, (int) strpos($src, 'function handleInboundMessage('));
check('a reaction stops before contacts, opt-in and bots', strpos($inbound, "=== 'reaction'") < strpos($inbound, 'findOrCreateForChannel'));
check('a sender without a number is logged', strpos($inbound, 'Inbound WhatsApp message dropped') < strpos($inbound, 'findOrCreateForChannel'));

// --- Message edit --------------------------------------------------------
$editApi = new class () {
    public int $sent = 0;

    public function editText(string $to, string $id, string $text): array
    {
        throw new RuntimeException(\App\Libraries\WhatsAppConsentService::UNCONFIRMED_PREFIX . ' timeout');
    }

    public function sendText(string $to, string $text): array
    {
        $this->sent++;

        return ['message_id' => 'x'];
    }
};
$revised = (new \App\Libraries\WhatsAppMessageReviser())->revise($editApi, '919700000001', 'wamid.1', 'hi', true, true);
check('an unconfirmed edit is not sent again as a new message', ! $revised['ok'] && $editApi->sent === 0);

echo "\n=== Result: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);

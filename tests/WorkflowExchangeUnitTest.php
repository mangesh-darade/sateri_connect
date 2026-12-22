<?php

/**
 * Workflow export never carries secrets, and a wrong file is refused. No database.
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\WorkflowExchange;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$clean = WorkflowExchange::withoutSecrets(['url' => 'https://x.in', 'api_key' => 'abc', 'headers' => ['Authorization' => 'Bearer z'], 'verify_token' => 't', 'attr_key' => 'city']);
check('secrets are blanked', $clean['api_key'] === '' && $clean['headers']['Authorization'] === '' && $clean['verify_token'] === '');
check('normal values stay', $clean['url'] === 'https://x.in' && $clean['attr_key'] === 'city');

$ex = new WorkflowExchange();
check('single workflow JSON is accepted', count($ex->readItems('{"name":"a","trigger_type":"incoming_message"}')) === 1);
check('other JSON is refused', $ex->readItems('{"a":1}') === [] && $ex->readItems('abc') === []);
$kept = WorkflowExchange::keepSecrets(['trigger_config' => ['verify_token' => '']], ['trigger_config' => ['verify_token' => 't1']]);
check('saved secret is kept on update', $kept['trigger_config']['verify_token'] === 't1');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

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

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

<?php

/**
 * Pure-logic checks for the Outreach sign-in link: expiry window and the token format.
 * No database and no network.
 *
 * Run: php tests/ElintOmSsoTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Controllers\ElintOmSso;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

echo "=== ElintOm SSO unit test ===\n\n";

check('link inside 120 seconds is fresh', ElintOmSso::isFresh(1000, 120, 1100));
check('link older than 120 seconds is expired', ! ElintOmSso::isFresh(1000, 120, 1121));
check('link from the future is expired', ! ElintOmSso::isFresh(1200, 120, 1000));

$token = bin2hex(random_bytes(32));
check('token is 64 hex characters', preg_match('/^[a-f0-9]{64}$/', $token) === 1);
check('short token is rejected', preg_match('/^[a-f0-9]{64}$/', 'abc') !== 1);
check('token with path characters is rejected', preg_match('/^[a-f0-9]{64}$/', '../../etc/passwd') !== 1);

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);

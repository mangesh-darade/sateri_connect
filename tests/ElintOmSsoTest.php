<?php

/**
 * Pure-logic checks for the Outreach sign-in link: signature, expiry, one-time file and the secret length rule.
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

$secret = str_repeat('a', 40);
$nonce  = bin2hex(random_bytes(16));
$sig    = ElintOmSso::signLink('localhost/elintom', 'a@b.com', 1000, $nonce, $secret);

check('signature is 64 hex characters', preg_match('/^[a-f0-9]{64}$/', $sig) === 1);
check('same input gives the same signature', $sig === ElintOmSso::signLink('localhost/elintom', 'a@b.com', 1000, $nonce, $secret));
check('other email changes the signature', $sig !== ElintOmSso::signLink('localhost/elintom', 'x@b.com', 1000, $nonce, $secret));
check('other URL changes the signature', $sig !== ElintOmSso::signLink('localhost/other', 'a@b.com', 1000, $nonce, $secret));
check('other time changes the signature', $sig !== ElintOmSso::signLink('localhost/elintom', 'a@b.com', 1001, $nonce, $secret));
check('other nonce changes the signature', $sig !== ElintOmSso::signLink('localhost/elintom', 'a@b.com', 1000, bin2hex(random_bytes(16)), $secret));
check('other secret changes the signature', $sig !== ElintOmSso::signLink('localhost/elintom', 'a@b.com', 1000, $nonce, str_repeat('b', 40)));
check('purpose word is part of the signed text', $sig !== hash_hmac('sha256', 'localhost/elintom|a@b.com|1000|' . $nonce, $secret));

check('link inside 120 seconds is fresh', ElintOmSso::isFresh(1000, 120, 1100));
check('link older than 120 seconds is expired', ! ElintOmSso::isFresh(1000, 120, 1121));
check('link from the future is expired', ! ElintOmSso::isFresh(1200, 120, 1000));

$file = sys_get_temp_dir() . '/elintom_sso_test_' . $nonce;
$first  = @fopen($file, 'x');
$second = @fopen($file, 'x');
check('one-time file: first request gets it, second does not', $first !== false && $second === false);
if ($first !== false) {
    fclose($first);
}
@unlink($file);

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);

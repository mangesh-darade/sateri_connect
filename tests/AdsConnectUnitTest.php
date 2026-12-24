<?php

/**
 * Pure-logic checks for AdsConnectService: permission gaps, token expiry, ad account status, ids.
 * No database and no network.
 *
 * Run: php tests/AdsConnectUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsConnectService as C;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$all = array_fill_keys(C::NEEDED_SCOPES, 'granted');
check('all scopes granted: nothing missing', C::missingScopes($all) === []);
check('declined scope counts as missing', C::missingScopes(['ads_management' => 'declined'] + $all) === ['ads_management']);
check('empty grant list: all missing', count(C::missingScopes([])) === count(C::NEEDED_SCOPES));

$now = strtotime('2026-12-22 12:00:00');
$t   = static fn (bool $valid, int $exp, int $data = 0): array => ['is_valid' => $valid, 'expires_at' => $exp, 'data_access_expires_at' => $data, 'scopes' => []];
check('invalid token fails', C::tokenCheck($t(false, 0), $now)['state'] === 'fail');
check('no expiry is ok', C::tokenCheck($t(true, 0), $now)['state'] === 'ok');
check('expired token fails', C::tokenCheck($t(true, $now - 60), $now)['state'] === 'fail');
check('expires in 3 days warns', C::tokenCheck($t(true, $now + 3 * 86400), $now)['state'] === 'warn');
check('expires in 50 days ok', C::tokenCheck($t(true, $now + 50 * 86400), $now)['state'] === 'ok');
check('earlier data access expiry wins', C::tokenCheck($t(true, $now + 50 * 86400, $now + 2 * 86400), $now)['state'] === 'warn');

check('scopes unknown warns', C::scopeCheck([], false)['state'] === 'warn');
check('missing ads_management fails', C::scopeCheck(['ads_management'], true)['state'] === 'fail');
check('missing only catalog-like scope warns', C::scopeCheck(['business_management'], true)['state'] === 'warn');
check('nothing missing ok', C::scopeCheck([], true)['state'] === 'ok');

check('active account ok', C::accountCheck(['account_status' => 1, 'name' => 'Test', 'currency' => 'INR', 'timezone_name' => 'Asia/Kolkata'])['state'] === 'ok');
$disabled = C::accountCheck(['account_status' => 2, 'name' => '<b>X</b>']);
check('disabled account fails', $disabled['state'] === 'fail' && str_contains($disabled['message'], 'Disabled'));
check('account name stripped of tags', ! str_contains($disabled['message'], '<b>'));
check('unknown status fails', C::accountCheck(['account_status' => 999])['state'] === 'fail');

check('digits become act_ id', C::accountId('123456789') === 'act_123456789');
check('act_ id kept', C::accountId('act_123456789') === 'act_123456789');
check('junk id rejected', C::accountId('act_12;drop') === '' && C::accountId('12') === '');

// BigDaddy: only a missing object is "not in the account"; other errors say what is wrong
$bd = 'App\\Libraries\\BigDaddyAdsService';
check('code 100 subcode 33 is a missing campaign', $bd::isMissingObject(['error' => ['code' => 100, 'error_subcode' => 33]], 400));
check('expired token is not a missing campaign', ! $bd::isMissingObject(['error' => ['code' => 190]], 400));
check('rate limit is not a missing campaign', ! $bd::isMissingObject(['error' => ['code' => 17]], 400));
check('expired token names the token', str_contains($bd::metaError(['error' => ['code' => 190]], 400)['message'], 'token'));
check('rate limit is 429', $bd::metaError(['error' => ['code' => 17]], 400)['status'] === 429);
check('permission code names ads_management', str_contains($bd::metaError(['error' => ['code' => 200]], 403)['message'], 'ads_management'));
$e = $bd::metaError(['error' => ['code' => 100, 'message' => 'raw technical', 'error_user_msg' => 'This campaign is deleted.']], 400);
check('error_user_msg shown, technical text not', $e['message'] === 'Meta says: This campaign is deleted.');
check('other errors do not blame ads_management', ! str_contains($bd::metaError(['error' => ['code' => 100]], 400)['message'], 'ads_management'));

// One Facebook login for Social Scheduler, Ads and Lead Ads
$login = static fn (string $token, string $app, int $exp): array => ['token' => $token, 'app_id' => $app, 'expires_at' => $exp];
check('saved login of the same app is used', C::loginUsable($login('tok', '111', $now + 86400), '111', $now));
check('saved login without end date is used', C::loginUsable($login('tok', '111', 0), '111', $now));
check('saved login of another app is not used', ! C::loginUsable($login('tok', '222', 0), '111', $now));
check('no saved token: not used', ! C::loginUsable($login('', '111', 0), '111', $now));
check('no app set up: not used', ! C::loginUsable($login('tok', '', 0), '', $now));
check('login ending within the hour is not used', ! C::loginUsable($login('tok', '111', $now + 600), '111', $now));
check('expired login is not used', ! C::loginUsable($login('tok', '111', $now - 60), '111', $now));
$loginScopes = explode(',', C::LOGIN_SCOPES);
check('one login asks every Ads permission', array_diff(C::NEEDED_SCOPES, $loginScopes) === []);
check('one login asks the Lead Ads and publishing permissions', array_diff(['pages_manage_ads', 'leads_retrieval', 'pages_manage_metadata', 'pages_manage_posts', 'instagram_content_publish', 'instagram_manage_insights'], $loginScopes) === []);
$groups = array_column(C::permissionGroups(C::LOGIN_SCOPES), 'ok', 'label');
check('all permissions granted: all three screens ready', $groups === ['Ads' => true, 'Social Scheduler' => true, 'Lead Ads' => true]);
$groups = array_column(C::permissionGroups('pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,instagram_manage_insights'), null, 'label');
check('publish-only login: Social ready, Ads and Lead Ads not', $groups['Social Scheduler']['ok'] && ! $groups['Ads']['ok'] && ! $groups['Lead Ads']['ok']);
check('missing permissions are named', in_array('leads_retrieval', $groups['Lead Ads']['missing'], true));
check('no permissions: nothing ready', array_filter(array_column(C::permissionGroups(''), 'ok')) === []);

echo PHP_EOL . "Passed: {$pass}, Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

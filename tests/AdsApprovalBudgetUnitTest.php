<?php

/**
 * Pure-logic checks for Ads Phase 4: approval rules, monthly limit, lifetime budget and bid strategy,
 * lead history filters. No database and no network.
 *
 * Run: php tests/AdsApprovalBudgetUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsApprovalService as A;
use App\Libraries\AdsBudgetGuard as G;
use App\Libraries\AdsBuilderService as B;
use App\Libraries\AdsLeadService as L;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

// Approval
check('draft can be submitted', A::canSubmit(['status' => 'draft']));
check('error before Meta can be submitted', A::canSubmit(['status' => 'error', 'meta_campaign_id' => null]));
check('error after Meta cannot be submitted', ! A::canSubmit(['status' => 'error', 'meta_campaign_id' => '123']));
check('pending cannot be submitted again', ! A::canSubmit(['status' => 'pending']));
check('no approval needed: no problem', A::launchProblem(['status' => 'draft'], false) === null);
check('approval on: draft blocked', A::launchProblem(['status' => 'draft'], true) !== null);
check('pending blocked even when approval off', A::launchProblem(['status' => 'pending'], false) !== null);
check('approval on: pending blocked', str_contains((string) A::launchProblem(['status' => 'pending'], true), 'waiting'));
check('approval on: approved allowed', A::launchProblem(['status' => 'approved'], true) === null);
check('approval on: paused allowed', A::launchProblem(['status' => 'paused'], true) === null);
check('approval on: half-launched error allowed', A::launchProblem(['status' => 'error', 'meta_campaign_id' => '9'], true) === null);

// Monthly projection
$now = strtotime('2026-12-22 10:00:00');
check('10 days left incl. today', G::monthlyProjection(0, 1000, $now, null, null) === 10 * 1000);
check('spent is added', G::monthlyProjection(5000, 1000, $now, null, null) === 5000 + 10000);
check('end date inside month stops early', G::monthlyProjection(0, 1000, $now, null, '2026-12-24 23:59:59') === 3000);
check('end date next month uses month end', G::monthlyProjection(0, 1000, $now, null, '2027-02-01 00:00:00') === 10000);
check('ended campaign adds nothing', G::monthlyProjection(700, 1000, $now, null, '2026-12-01 00:00:00') === 700);
check('starts next month adds nothing this month', G::monthlyProjection(700, 1000, $now, '2027-01-01 00:00:00', null) === 700);
check('starts on the 28th counts 4 days', G::monthlyProjection(0, 1000, $now, '2026-12-28 00:00:00', null) === 4000);

// Later-month campaigns are checked against their own month
check('this month counts from now', G::monthFrom($now, null) === $now && G::monthFrom($now, '2026-12-28 00:00:00') === $now && G::monthFrom($now, '2026-01-05 00:00:00') === $now);
$jan = G::monthFrom($now, '2027-01-10 00:00:00');
check('later start counts from the 1st of that month', $jan === strtotime('2027-01-01 00:00:00'));
check('later start costs its days in that month', G::monthlyProjection(0, 1000, $jan, '2027-01-10 00:00:00', null) === 22000);
check('running campaign costs the whole later month', G::monthlyProjection(0, 1000, $jan, '2026-12-01 00:00:00', null) === 31000);

// Limits and ad account must be in the same currency
check('same currency ok', G::currencyProblem('INR', 'INR') === null);
check('other currency refused', str_contains((string) G::currencyProblem('USD', 'INR'), 'USD'));
check('currency without decimals refused', G::currencyProblem('JPY', 'JPY') !== null);

check('a draft that already reached Meta is not editable', ! B::isEditable(['status' => 'approved', 'meta_campaign_id' => '9']));

// Lifetime budget share
check('daily stays daily', B::dailyEquivalent('daily', 5000, 0, null, null, $now) === 5000);
check('lifetime over 10 days', B::dailyEquivalent('lifetime', 0, 100000, '2027-01-01 00:00:00', '2027-01-10 23:59:59', $now) === 10000);
check('lifetime rounds up', B::dailyEquivalent('lifetime', 0, 100001, '2027-01-01 00:00:00', '2027-01-10 23:59:59', $now) === 10001);
check('lifetime with past start uses today', B::dailyEquivalent('lifetime', 0, 30000, '2026-01-01 00:00:00', '2026-12-24 23:59:59', $now) === 10000);

// Builder validation with lifetime and bids
$ctx = ['audiences' => [5 => ''], 'image_ok' => static fn (string $n): bool => true, 'has_pixel' => true];
$ad  = ['name' => 'A', 'format' => 'image', 'image_file' => 'x', 'headline' => 'H', 'primary_text' => 'P', 'link_url' => 'https://example.com', 'cta' => 'LEARN_MORE'];
$set = ['name' => 'S', 'audience_id' => 5, 'destination' => 'website', 'daily_budget' => '100', 'ads' => [$ad]];
$in  = ['name' => 'C', 'objective' => 'traffic', 'ad_sets' => [$set]];

$r = B::validate(['ad_sets' => [['budget_type' => 'lifetime', 'lifetime_budget' => '1000'] + $set]] + $in, $ctx);
check('lifetime without end date refused', isset($r['errors']['ad_sets.0.ends_on']));
$r = B::validate(['ad_sets' => [['budget_type' => 'lifetime', 'lifetime_budget' => '1000', 'starts_on' => '2030-01-01', 'ends_on' => '2030-01-10'] + $set]] + $in, $ctx);
check('lifetime with end date ok', $r['errors'] === []);
check('lifetime stored in minor units', $r['plan']['ad_sets'][0]['lifetime_budget_minor'] === 100000);
check('lifetime daily share used for limits', $r['plan']['daily_budget_minor'] === 10000);
$r = B::validate(['ad_sets' => [['bid_strategy' => 'COST_CAP'] + $set]] + $in, $ctx);
check('cost cap without amount refused', isset($r['errors']['ad_sets.0.bid_amount']));
$r = B::validate(['ad_sets' => [['bid_strategy' => 'COST_CAP', 'bid_amount' => '25'] + $set]] + $in, $ctx);
check('cost cap amount stored', $r['errors'] === [] && $r['plan']['ad_sets'][0]['bid_amount_minor'] === 2500);
check('unknown bid refused', isset(B::validate(['ad_sets' => [['bid_strategy' => 'MAGIC'] + $set]] + $in, $ctx)['errors']['ad_sets.0.bid_strategy']));

$row = ['name' => 'S', 'destination' => 'website', 'optimization_goal' => 'LANDING_PAGE_VIEWS', 'promoted' => '{}', 'starts_at' => null, 'ends_at' => '2030-01-10 23:59:59',
    'budget_type' => 'lifetime', 'daily_budget_minor' => 10000, 'lifetime_budget_minor' => 100000, 'bid_strategy' => 'COST_CAP', 'bid_amount_minor' => 2500];
$p = B::adSetParams($row, '1', [], ['page' => '1', 'whatsapp' => '', 'pixel' => '']);
check('lifetime sends lifetime_budget only', $p['lifetime_budget'] === 100000 && ! isset($p['daily_budget']));
check('cost cap sends bid_amount', $p['bid_strategy'] === 'COST_CAP' && $p['bid_amount'] === 2500);
$p = B::adSetParams(['budget_type' => 'daily', 'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP', 'bid_amount_minor' => 99] + $row, '1', [], ['page' => '1', 'whatsapp' => '', 'pixel' => '']);
check('no-cap sends no bid_amount and daily budget', ! isset($p['bid_amount']) && $p['daily_budget'] === 10000);
check('pending and approved stay editable', B::isEditable(['status' => 'pending']) && B::isEditable(['status' => 'approved']));

// Lead ids
check('meta id digits only', L::metaId('12345') === '12345' && L::metaId('12a45') === '' && L::metaId('') === '');

echo PHP_EOL . "Passed: {$pass}, Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

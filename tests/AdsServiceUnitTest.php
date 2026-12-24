<?php

/**
 * Pure-logic checks for AdsService: max-spend estimate, Meta targeting and ad set payloads.
 * No database and no network (the launch flow itself needs a tenant DB).
 *
 * Run: php tests/AdsServiceUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsService;
use App\Libraries\AppDateTime;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

check('no end date means no total estimate', AdsService::estimateMaxTotal(['starts_at' => '2026-11-01 00:00:00', 'daily_budget_minor' => 50000]) === null);
check('end before start means no estimate', AdsService::estimateMaxTotal(['starts_at' => '2026-11-05 00:00:00', 'ends_at' => '2026-11-01 00:00:00', 'daily_budget_minor' => 50000]) === null);
check('7 days x daily budget', AdsService::estimateMaxTotal(['starts_at' => '2026-11-01 00:00:00', 'ends_at' => '2026-11-08 00:00:00', 'daily_budget_minor' => 50000]) === 350000);
check('part day counts as a full day', AdsService::estimateMaxTotal(['starts_at' => '2026-11-01 00:00:00', 'ends_at' => '2026-11-01 06:00:00', 'daily_budget_minor' => 10000]) === 10000);

$t = AdsService::buildTargeting(['age_min' => 5, 'age_max' => 99, 'gender' => 'female'], ['IN', 'IN', 'US']);
check('targeting countries de-duplicated', $t['geo_locations']['countries'] === ['IN', 'US']);
check('targeting age clamped', $t['age_min'] === 18 && $t['age_max'] === 65);
check('female maps to Meta gender 2', $t['genders'] === [2]);
check('male maps to Meta gender 1', AdsService::buildTargeting(['gender' => 'male'], ['IN'])['genders'] === [1]);
check('all genders sends no gender filter', ! isset(AdsService::buildTargeting(['gender' => 'all'], ['IN'])['genders']));

$p = AdsService::buildAdSetParams(
    ['name' => 'Diwali', 'daily_budget_minor' => 50000, 'starts_at' => '2026-11-01 00:00:00', 'ends_at' => null],
    '123',
    $t,
    'PAGE1',
    '919999999999'
);
check('ad set is created PAUSED', $p['status'] === 'PAUSED');
check('ad set is a WhatsApp conversations ad', $p['destination_type'] === 'WHATSAPP' && $p['optimization_goal'] === 'CONVERSATIONS');
check('ad set daily budget is in minor units', $p['daily_budget'] === 50000);
check('promoted object carries page and number', json_decode($p['promoted_object'], true) === ['page_id' => 'PAGE1', 'whatsapp_phone_number' => '919999999999']);
check('start time set, no end time without end date', isset($p['start_time']) && ! isset($p['end_time']));

// Advantage+ audience is off, cities and special category rules of the wizard
check('wizard sends advantage_audience 0', AdsService::buildTargeting([], ['IN'])['targeting_automation'] === ['advantage_audience' => 0]);
check('wizard with a city is blocked', AdsService::wizardAudienceProblem(['countries' => ['IN'], 'cities' => ['Pune']], null) === AdsService::CITY_PROBLEM);
check('city message points to Audiences', str_contains(AdsService::CITY_PROBLEM, 'Ads > Audiences'));
check('wizard with countries only is fine', AdsService::wizardAudienceProblem(['countries' => ['IN'], 'cities' => [], 'age_min' => 25, 'age_max' => 45], '') === null);
check('wizard housing with age 25-45 blocked', AdsService::wizardAudienceProblem(['countries' => ['IN'], 'age_min' => 25, 'age_max' => 45], 'housing') !== null);
check('wizard credit for women only blocked', AdsService::wizardAudienceProblem(['countries' => ['IN'], 'gender' => 'female'], 'credit') !== null);
check('wizard employment 18-65 all genders is fine', AdsService::wizardAudienceProblem(['countries' => ['IN'], 'age_min' => 18, 'age_max' => 65, 'gender' => 'all'], 'employment') === null);

// Dates: the chosen day in the app timezone, the end day included
check('date-only end means end of that day', AdsService::endOfDay('2026-11-08 00:00:00') === '2026-11-08 23:59:59');
check('end with a time and no end stay', AdsService::endOfDay('2026-11-08 10:00:00') === '2026-11-08 10:00:00' && AdsService::endOfDay(null) === null);
check('end day counts in the most you can spend', AdsService::estimateMaxTotal(['starts_at' => '2026-11-01 00:00:00', 'ends_at' => '2026-11-08 23:59:59', 'daily_budget_minor' => 50000]) === 400000);
AppDateTime::setTimezoneOverride('Asia/Kolkata');
$d = AdsService::buildAdSetParams(['name' => 'D', 'daily_budget_minor' => 1, 'starts_at' => '2026-11-01 00:00:00', 'ends_at' => '2026-11-08 23:59:59'], '1', [], '1', '1');
check('start is midnight of the app timezone', $d['start_time'] === '2026-10-31T18:30:00+00:00');
check('end is end of day of the app timezone', $d['end_time'] === '2026-11-08T18:29:59+00:00');
$now = AdsService::timestamp('2026-11-07 12:00:00');
check('end less than 24 hours from now refused', AdsService::endTooSoon(null, '2026-11-07 23:59:59', $now));
check('past start counts from now', AdsService::endTooSoon('2026-11-01 00:00:00', '2026-11-07 23:59:59', $now));
check('end tomorrow night allowed', ! AdsService::endTooSoon(null, '2026-11-08 23:59:59', $now));
check('one future day is not more than 24 hours', AdsService::endTooSoon('2026-11-10 00:00:00', '2026-11-10 23:59:59', $now));
check('end before start refused', AdsService::endTooSoon('2026-11-10 00:00:00', '2026-11-09 23:59:59', $now));
check('no end date is allowed', ! AdsService::endTooSoon('2026-11-10 00:00:00', null, $now));
AppDateTime::setTimezoneOverride(null);

// Meta's own text for the user, never markup or the technical message
check('error_user_msg returned without markup', AdsService::userMessage(['error' => ['message' => 'raw', 'error_user_msg' => ' <b>Add a payment method.</b> ']]) === 'Add a payment method.');
check('no error_user_msg gives nothing', AdsService::userMessage(['error' => ['message' => 'raw technical']]) === '');

echo PHP_EOL . "$pass passed, $fail failed" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

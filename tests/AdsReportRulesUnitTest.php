<?php

/**
 * Pure-logic checks for Ads Phase 5: report question, Insights row mapping, totals, export table,
 * alert rule validation and evaluation. No database and no network.
 *
 * Run: php tests/AdsReportRulesUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsReportService as R;
use App\Libraries\AdsRuleService as U;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

// Report question
$q = R::query([], '2026-12-22');
check('default: last 30 days, campaign, no breakdown', $q === ['from' => '2026-11-23', 'to' => '2026-12-22', 'level' => 'campaign', 'breakdown' => '']);
$q = R::query(['from' => '2026-12-20', 'to' => '2026-12-01', 'level' => 'ad', 'breakdown' => 'age,gender'], '2026-12-22');
check('from after to becomes one day', $q['from'] === '2026-12-01' && $q['to'] === '2026-12-01' && $q['level'] === 'ad' && $q['breakdown'] === 'age,gender');
$q = R::query(['to' => '2027-05-01', 'level' => 'x', 'breakdown' => 'hourly_stats'], '2026-12-22');
check('future end, bad level and breakdown fixed', $q['to'] === '2026-12-22' && $q['level'] === 'campaign' && $q['breakdown'] === '');
$q = R::query(['from' => '2020-01-01', 'to' => '2026-12-22'], '2026-12-22');
check('range capped at 400 days', $q['from'] === '2025-11-18');
$q = R::query(['from' => "2026-12-01' OR 1=1"], '2026-12-22');
check('bad date ignored', $q['from'] === '2026-11-23');

// Row mapping
$row = R::mapRow([
    'campaign_id' => '120', 'campaign_name' => 'Diwali leads', 'account_currency' => 'INR',
    'spend' => '1500.50', 'impressions' => '20000', 'reach' => '12000', 'frequency' => '1.6667', 'clicks' => '400', 'inline_link_clicks' => '350',
    'actions' => [['action_type' => 'link_click', 'value' => '350'], ['action_type' => 'lead', 'value' => '25'], ['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => '9']],
    'age' => '25-34', 'gender' => 'female',
], 'campaign', 'age,gender');
check('spend in minor units', $row['spend_minor'] === 150050);
check('ctr, cpc, cpm worked out', $row['ctr'] === 2.0 && $row['cpc_minor'] === 375 && $row['cpm_minor'] === 7503);
check('leads, cost per lead, chats', $row['leads'] === 25 && $row['cpl_minor'] === 6002 && $row['chats'] === 9);
check('breakdown segment', $row['segment'] === '25-34 / Female');
check('frequency rounded', $row['frequency'] === 1.67);
$empty = R::mapRow(['campaign_id' => '9'], 'campaign', '');
check('row without numbers: no division by zero', $empty['ctr'] === null && $empty['cpc_minor'] === null && $empty['cpl_minor'] === null && $empty['name'] === '9');

// Totals
$t = R::totals([$row, $row]);
check('totals add spend and leads', $t['spend_minor'] === 300100 && $t['leads'] === 50 && $t['cpl_minor'] === 6002);
check('reach is not in the totals', ! isset($t['reach']));
check('no rows: empty totals', R::totals([])['ctr'] === null);

// Export
[$headers, $lines] = R::exportTable([$row], 'campaign', 'age,gender');
check('export has the breakdown column', $headers[1] === 'Age and gender' && count($headers) === count($lines[0]));
check('export money as plain number', $lines[0][3] === '1500.50');

// Rule validation
[$r, $e] = U::clean(['name' => 'High CPL', 'metric' => 'cost_per_lead', 'operator' => 'gt', 'threshold' => '200', 'period_days' => '7', 'meta_campaign_id' => '']);
check('valid rule', $e === [] && $r['threshold'] === 200.0 && $r['meta_campaign_id'] === null);
[$r, $e] = U::clean(['name' => '', 'metric' => 'delete_ads', 'operator' => 'eq', 'threshold' => '-5', 'period_days' => '2', 'meta_campaign_id' => 'abc']);
check('bad rule: every field refused', isset($e['name'], $e['metric'], $e['operator'], $e['threshold'], $e['period_days'], $e['meta_campaign_id']));
[$r, $e] = U::clean(['name' => 'CTR', 'metric' => 'ctr', 'operator' => 'lt', 'threshold' => '150', 'period_days' => '3']);
check('percent above 100 refused', isset($e['threshold']));
[$r, $e] = U::clean(['name' => '<b>Spend</b>', 'metric' => 'spend', 'operator' => 'gt', 'threshold' => '1,000', 'period_days' => '1']);
check('name without tags, comma number ok', $e === [] && $r['name'] === 'Spend' && $r['threshold'] === 1000.0);

// Rule evaluation
$numbers = ['spend_minor' => 500000, 'impressions' => 100000, 'clicks' => 1000, 'leads' => 10];
check('cost per lead in minor units', U::metricValue('cost_per_lead', $numbers) === 50000.0);
check('ctr in percent', U::metricValue('ctr', $numbers) === 1.0);
check('no leads: cost per lead unknown', U::metricValue('cost_per_lead', ['spend_minor' => 100, 'leads' => 0]) === null);
$rule = ['name' => 'High CPL', 'metric' => 'cost_per_lead', 'operator' => 'gt', 'threshold' => 200, 'period_days' => 7];
check('threshold of money rule in minor units', U::thresholdUnits($rule) === 20000.0);
check('500 per lead is above 200', U::isHit(50000.0, 'gt', 20000.0));
check('below rule', U::isHit(0.5, 'lt', 1.0) && ! U::isHit(1.0, 'lt', 1.0));
$msg = U::message($rule, ['campaign_name' => 'Diwali', 'campaign_id' => '1', 'currency' => 'INR'], 50000.0);
check('message has value, limit and says nothing changed', str_contains($msg, 'INR 500.00') && str_contains($msg, 'INR 200.00') && str_contains($msg, 'Nothing was changed'));

echo PHP_EOL . "Passed: {$pass}, Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

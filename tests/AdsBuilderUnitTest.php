<?php

/**
 * Pure-logic checks for AdsBuilderService: objective / destination rules, validation, placements and
 * the Meta parameters (everything created PAUSED). No database and no network.
 *
 * Run: php tests/AdsBuilderUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsBuilderService as B;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$ctx = [
    'audiences' => [5 => '', 6 => 'housing'],
    'image_ok'  => static fn (string $n): bool => $n === 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg',
    'has_pixel' => true,
];
$ad = ['name' => 'Ad 1', 'format' => 'image', 'image_file' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.jpg', 'headline' => 'Hello', 'primary_text' => 'Text', 'link_url' => 'https://example.com', 'cta' => 'SHOP_NOW'];
$set = ['name' => 'Set 1', 'audience_id' => 5, 'destination' => 'website', 'daily_budget' => '500', 'ads' => [$ad]];
$in  = ['name' => 'Camp', 'objective' => 'traffic', 'ad_sets' => [$set]];

$r = B::validate($in, $ctx);
check('valid traffic campaign has no errors', $r['errors'] === []);
check('budget summed in minor units', $r['plan']['daily_budget_minor'] === 50000);
check('traffic + website optimises landing page views', $r['plan']['ad_sets'][0]['optimization_goal'] === 'LANDING_PAGE_VIEWS');
check('no end date keeps campaign open', $r['plan']['ends_at'] === null);

$two = $in;
$two['ad_sets'][] = ['daily_budget' => '250', 'ends_on' => '2027-01-10'] + $set;
$two['ad_sets'][0]['ends_on'] = '2027-01-05';
$r2 = B::validate($two, $ctx);
check('two ad sets: budgets add up', $r2['plan']['daily_budget_minor'] === 75000);
check('campaign end = last ad set end', $r2['plan']['ends_at'] === '2027-01-10 23:59:59');

check('unknown objective refused', isset(B::validate(['objective' => 'app'] + $in, $ctx)['errors']['objective']));
check('destination not allowed for objective', isset(B::validate(['objective' => 'awareness'] + $in, $ctx)['errors']['ad_sets.0.destination']));
check('unknown audience refused', isset(B::validate(['ad_sets' => [['audience_id' => 99] + $set]] + $in, $ctx)['errors']['ad_sets.0.audience_id']));
check('housing audience on a normal campaign refused', isset(B::validate(['ad_sets' => [['audience_id' => 6] + $set]] + $in, $ctx)['errors']['ad_sets.0.audience_id']));
check('housing audience on a housing campaign ok', ! isset(B::validate(['special_category' => 'housing', 'ad_sets' => [['audience_id' => 6] + $set]] + $in, $ctx)['errors']['ad_sets.0.audience_id']));
check('zero budget refused', isset(B::validate(['ad_sets' => [['daily_budget' => '0'] + $set]] + $in, $ctx)['errors']['ad_sets.0.daily_budget']));
check('end before start refused', isset(B::validate(['ad_sets' => [['starts_on' => '2027-01-05', 'ends_on' => '2027-01-01'] + $set]] + $in, $ctx)['errors']['ad_sets.0.ends_on']));
check('missing image refused', isset(B::validate(['ad_sets' => [['ads' => [['image_file' => 'x.jpg'] + $ad]] + $set]] + $in, $ctx)['errors']['ad_sets.0.ads.0.image_file']));
check('website ad needs https link', isset(B::validate(['ad_sets' => [['ads' => [['link_url' => 'javascript:alert(1)'] + $ad]] + $set]] + $in, $ctx)['errors']['ad_sets.0.ads.0.link_url']));
check('post format needs page_post id', isset(B::validate(['ad_sets' => [['ads' => [['format' => 'post', 'post_id' => '123'] + $ad]] + $set]] + $in, $ctx)['errors']['ad_sets.0.ads.0.post_id']));
check('too many ad sets refused', isset(B::validate(['ad_sets' => array_fill(0, 11, $set)] + $in, $ctx)['errors']['ad_sets']));
check('too many ads refused', isset(B::validate(['ad_sets' => [['ads' => array_fill(0, 7, $ad)] + $set]] + $in, $ctx)['errors']['ad_sets.0.ads']));

$wa = B::validate(['objective' => 'engagement', 'ad_sets' => [['destination' => 'whatsapp'] + $set]] + $in, $ctx);
check('whatsapp ad gets WhatsApp CTA', $wa['plan']['ad_sets'][0]['ads'][0]['cta'] === 'WHATSAPP_MESSAGE');
check('whatsapp ad drops website link', $wa['plan']['ad_sets'][0]['ads'][0]['link_url'] === '');
check('engagement + whatsapp optimises conversations', $wa['plan']['ad_sets'][0]['optimization_goal'] === 'CONVERSATIONS');

$sales = B::validate(['objective' => 'sales'] + $in, ['has_pixel' => false] + $ctx);
check('sales without pixel refused', isset($sales['errors']['ad_sets.0.conversion_event']));
check('sales goal offsite conversions', B::goalFor('sales', 'website') === 'OFFSITE_CONVERSIONS');
check('awareness goal reach', B::goalFor('awareness', 'none') === 'REACH');
check('lead form goal lead generation', B::goalFor('leads', 'lead_form') === 'LEAD_GENERATION');
check('lead form id must be digits', isset(B::validate(['objective' => 'leads', 'ad_sets' => [['destination' => 'lead_form', 'lead_form_id' => 'abc'] + $set]] + $in, $ctx)['errors']['ad_sets.0.lead_form_id']));

check('advantage placements by default', B::placements([]) === ['mode' => 'advantage']);
check('manual with no platform refused', is_string(B::placements(['mode' => 'manual'])));
check('audience network alone refused', is_string(B::placements(['mode' => 'manual', 'publisher_platforms' => ['audience_network']])));
$p = B::placements(['mode' => 'manual', 'publisher_platforms' => ['instagram', 'bogus'], 'facebook_positions' => ['feed'], 'instagram_positions' => ['reels', 'x']]);
check('manual keeps only known values', $p['publisher_platforms'] === ['instagram'] && $p['instagram_positions'] === ['reels']);
check('facebook positions dropped when facebook not chosen', ! isset($p['facebook_positions']));
$t = B::withPlacements(['geo_locations' => ['countries' => ['IN']]], $p);
check('placements merged into targeting', $t['publisher_platforms'] === ['instagram'] && isset($t['geo_locations']));
check('advantage leaves targeting alone', B::withPlacements(['a' => 1], ['mode' => 'advantage']) === ['a' => 1]);

$cp = B::campaignParams('C', 'leads', 'social_issues');
check('campaign created PAUSED', $cp['status'] === 'PAUSED');
check('leads maps to OUTCOME_LEADS', $cp['objective'] === 'OUTCOME_LEADS');
check('social issues maps to ISSUES_ELECTIONS_POLITICS', $cp['special_ad_categories'] === '["ISSUES_ELECTIONS_POLITICS"]');
check('no special category sends empty list', B::campaignParams('C', 'traffic', null)['special_ad_categories'] === '[]');
check('credit maps to financial products', B::campaignParams('C', 'leads', 'credit')['special_ad_categories'] === '["FINANCIAL_PRODUCTS_SERVICES"]');
check('ad set budgets are not shared', $cp['is_adset_budget_sharing_enabled'] === 'false');
$old = B::withPlacements([], ['mode' => 'manual', 'publisher_platforms' => ['facebook'], 'facebook_positions' => ['feed', 'video_feeds', 'facebook_reels']]);
check('removed video feeds becomes reels once', $old['facebook_positions'] === ['feed', 'facebook_reels']);
$saved = B::placements(['mode' => 'manual', 'publisher_platforms' => ['facebook'], 'facebook_positions' => ['video_feeds']]);
check('video feeds alone does not become all positions', $saved['facebook_positions'] === ['facebook_reels']);

$conn = ['page' => '111111', 'whatsapp' => '919999999999', 'pixel' => '222222', 'instagram' => '333333'];
$row  = ['name' => 'S', 'destination' => 'whatsapp', 'optimization_goal' => 'CONVERSATIONS', 'daily_budget_minor' => 50000, 'promoted' => '{}', 'starts_at' => null, 'ends_at' => null];
$sp   = B::adSetParams($row, '999', ['geo_locations' => []], $conn);
check('ad set created PAUSED', $sp['status'] === 'PAUSED');
check('whatsapp ad set promotes page and number', $sp['promoted_object'] === '{"page_id":"111111","whatsapp_phone_number":"919999999999"}' && $sp['destination_type'] === 'WHATSAPP');
$sp = B::adSetParams(['destination' => 'website', 'optimization_goal' => 'OFFSITE_CONVERSIONS', 'promoted' => '{"custom_event_type":"LEAD"}'] + $row, '999', [], $conn);
check('sales ad set promotes pixel and event', $sp['promoted_object'] === '{"pixel_id":"222222","custom_event_type":"LEAD"}');
$sp = B::adSetParams(['destination' => 'none', 'optimization_goal' => 'REACH'] + $row, '999', [], $conn);
check('awareness ad set has no destination type', ! isset($sp['destination_type']));

$adRow = ['name' => 'A', 'ad_format' => 'image', 'headline' => 'H', 'primary_text' => 'P', 'description' => '', 'link_url' => 'https://example.com', 'cta' => 'SHOP_NOW', 'image_hash' => 'abc', 'post_external_id' => null];
$cr    = B::creativeParams($adRow, ['destination' => 'website', 'promoted' => '{}'], $conn);
$spec  = json_decode($cr['object_story_spec'], true);
check('image creative uses link data with hash', $spec['link_data']['image_hash'] === 'abc' && $spec['link_data']['link'] === 'https://example.com');
check('instagram account added to creative', $spec['instagram_user_id'] === '333333');
$cr = B::creativeParams(['ad_format' => 'post', 'post_external_id' => '111111_222222'] + $adRow, ['destination' => 'website', 'promoted' => '{}'], $conn);
check('post creative uses object_story_id', $cr['object_story_id'] === '111111_222222' && ! isset($cr['object_story_spec']));
$cr   = B::creativeParams(['cta' => 'SIGN_UP'] + $adRow, ['destination' => 'lead_form', 'promoted' => '{"lead_form_id":"55555"}'], $conn);
$spec = json_decode($cr['object_story_spec'], true);
check('lead form creative carries form id', $spec['link_data']['call_to_action']['value']['lead_gen_form_id'] === '55555');

check('lead form ad links to fb.me', $spec['link_data']['link'] === 'https://fb.me/');
App\Libraries\AppDateTime::setTimezoneOverride('Asia/Kolkata');
$sp = B::adSetParams(['starts_at' => '2027-01-05 00:00:00', 'ends_at' => '2027-01-10 23:59:59'] + $row, '999', [], $conn);
check('ad set dates use the app timezone', $sp['start_time'] === '2027-01-04T18:30:00+00:00' && $sp['end_time'] === '2027-01-10T18:29:59+00:00');
App\Libraries\AppDateTime::setTimezoneOverride(null);

check('draft is editable', B::isEditable(['status' => 'draft']));
check('error after Meta create not editable', ! B::isEditable(['status' => 'error', 'meta_campaign_id' => '123']));
check('active not editable', ! B::isEditable(['status' => 'active']));
check('test launch is editable', B::isEditable(['status' => 'active', 'is_mock' => 1, 'meta_campaign_id' => 'mock_c_1']));
check('real Meta id stays locked even if flagged mock', ! B::isEditable(['status' => 'active', 'is_mock' => 1, 'meta_campaign_id' => '123']));
check('ended test campaign not editable', ! B::isEditable(['status' => 'ended', 'is_mock' => 1, 'meta_campaign_id' => 'mock_c_1']));
check('currency fallback INR', B::currency('rupees') === 'INR' && B::currency('USD') === 'USD');

echo PHP_EOL . "Passed: {$pass}, Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

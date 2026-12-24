<?php

/**
 * Pure-logic checks for AdsAudienceService: spec cleaning, validation (incl. special ad categories),
 * Meta targeting JSON and search row mapping. No database and no network.
 *
 * Run: php tests/AdsAudienceUnitTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\AdsAudienceService as S;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$pune   = ['key' => '1035921', 'type' => 'city', 'name' => 'Pune', 'region' => 'Maharashtra', 'country_code' => 'IN', 'radius' => 25];
$pin    = ['key' => 'IN:411028', 'type' => 'zip', 'name' => '411028', 'country_code' => 'IN'];
$state  = ['key' => '1735', 'type' => 'region', 'name' => 'Maharashtra', 'country_code' => 'IN'];
$india  = ['key' => 'IN', 'type' => 'country', 'name' => 'India'];
$exPin  = ['key' => 'IN:412207', 'type' => 'zip', 'name' => '412207'];
$interest = ['id' => '6003107902433', 'name' => 'Real estate'];

// sanitizeSpec
$spec = S::sanitizeSpec([
    'include'   => [$pune, $pin, $pin, ['key' => 'Hadapsar', 'type' => 'neighborhood'], ['key' => '<script>', 'type' => 'city'], 'junk', $india],
    'exclude'   => [$exPin, $pune + ['radius' => 50]],
    'gender'    => 'robot',
    'interests' => [$interest, ['id' => 'abc', 'name' => 'x'], $interest],
    'age_min'   => '25',
]);
check('duplicate PIN dropped, unknown type and bad key dropped', count($spec['include']) === 3);
check('unknown gender becomes all', $spec['gender'] === 'all');
check('non-numeric interest id dropped, duplicates removed', count($spec['interests']) === 1);
check('radius ignored on excluded locations', $spec['exclude'][1]['radius'] === 0);
check('age cast to int', $spec['age_min'] === 25 && $spec['age_max'] === 65);

// validate
check('valid spec has no errors', S::validate(S::sanitizeSpec(['include' => [$pune, $pin]]), null) === []);
check('no locations is an error', isset(S::validate(S::sanitizeSpec([]), null)['include']));
check('age from above to is an error', isset(S::validate(S::sanitizeSpec(['include' => [$india], 'age_min' => 40, 'age_max' => 30]), null)['age']));
check('city radius 10 km is below Meta minimum', isset(S::validate(S::sanitizeSpec(['include' => [['radius' => 10] + $pune]]), null)['radius']));
check('city radius 90 km is above Meta maximum', isset(S::validate(S::sanitizeSpec(['include' => [['radius' => 90] + $pune]]), null)['radius']));
check('city without radius is fine', S::validate(S::sanitizeSpec(['include' => [['radius' => 0] + $pune]]), null) === []);
check('same place included and excluded is an error', isset(S::validate(S::sanitizeSpec(['include' => [$pin], 'exclude' => [$pin]]), null)['exclude']));

// special ad categories
$housing = S::validate(S::sanitizeSpec(['include' => [$pune, $pin], 'gender' => 'female', 'age_min' => 30, 'exclude_interests' => [$interest]]), 'housing');
check('housing: PIN code refused', isset($housing['include']));
check('housing: gender refused', isset($housing['gender']));
check('housing: age other than 18-65 refused', isset($housing['age']));
check('housing: interest exclusions refused', isset($housing['exclude_interests']));
check('housing: city radius 17 km refused (needs 25)', isset(S::validate(S::sanitizeSpec(['include' => [['radius' => 17] + $pune]]), 'housing')['radius']));
check('housing: city with 25 km and region is fine', S::validate(S::sanitizeSpec(['include' => [$pune, $state]]), 'housing') === []);
check('social issues has no extra targeting rule', S::validate(S::sanitizeSpec(['include' => [$pin], 'gender' => 'male']), 'social_issues') === []);

// one line for the campaign builder
$line = S::describe(['include' => [$pune], 'gender' => 'female', 'age_min' => 25, 'age_max' => 65, 'interests' => [$interest]]);
check('audience line says who and where', $line === 'Women aged 25 to 65+, in ' . $pune['name'] . ', matching any of: Real estate.');
check('empty audience spec still describes', S::describe([]) === 'Everyone aged 18 to 65+.');
check('advantage audience says it can go wider', str_contains(S::describe([], true), 'outside this'));

// buildTargeting
$t = S::buildTargeting(S::sanitizeSpec([
    'include'           => [$pune, $pin, $state, $india],
    'exclude'           => [$exPin],
    'gender'            => 'female',
    'locales'           => [['id' => '46', 'name' => 'Marathi']],
    'interests'         => [$interest],
    'exclude_interests' => [['id' => '600', 'name' => 'Rent']],
]));
check('city with radius in km', $t['geo_locations']['cities'] === [['key' => '1035921', 'radius' => 25, 'distance_unit' => 'kilometer']]);
check('PIN code as zips key', $t['geo_locations']['zips'] === [['key' => 'IN:411028']]);
check('region and country', $t['geo_locations']['regions'] === [['key' => '1735']] && $t['geo_locations']['countries'] === ['IN']);
check('home and recent location types', $t['geo_locations']['location_types'] === ['home', 'recent']);
check('excluded PIN in excluded_geo_locations', $t['excluded_geo_locations']['zips'] === [['key' => 'IN:412207']]);
check('women = gender 2', $t['genders'] === [2]);
check('locales are ints', $t['locales'] === [46]);
check('interests in flexible_spec', $t['flexible_spec'][0]['interests'] === [['id' => '6003107902433', 'name' => 'Real estate']]);
check('interest exclusions are not sent to Meta', ! isset($t['exclusions']));
check('interest exclusions refused on save', isset(S::validate(S::sanitizeSpec(['include' => [$india], 'exclude_interests' => [$interest]]), null)['exclude_interests']));
check('advantage audience off by default', $t['targeting_automation']['advantage_audience'] === 0);
check('advantage audience on', S::buildTargeting(S::sanitizeSpec(['include' => [$india]]), true)['targeting_automation']['advantage_audience'] === 1);
check('all genders sends no genders key', ! isset(S::buildTargeting(S::sanitizeSpec(['include' => [$india]]))['genders']));
check('no excluded locations sends no excluded key', ! isset(S::buildTargeting(S::sanitizeSpec(['include' => [$india]]))['excluded_geo_locations']));

// mapSearchRow
$row = S::mapSearchRow('location', ['key' => '1035921', 'name' => 'Pune', 'type' => 'city', 'country_code' => 'IN', 'country_name' => 'India', 'region' => 'Maharashtra']);
check('location row mapped with label', $row !== null && $row['label'] === 'Pune, Maharashtra, India');
check('unsupported location type skipped', S::mapSearchRow('location', ['key' => '5', 'name' => 'X', 'type' => 'neighborhood']) === null);
check('interest row with path', S::mapSearchRow('interest', ['id' => '6003', 'name' => 'Real estate', 'path' => ['Interests', 'Real estate']])['path'] === 'Interests > Real estate');
check('locale uses key as id', S::mapSearchRow('locale', ['key' => 46, 'name' => 'Marathi'])['id'] === '46');
check('row without id skipped', S::mapSearchRow('interest', ['name' => 'X']) === null);

// categoryMismatch
check('same category is fine', S::categoryMismatch('housing', 'housing') === null);
check('no category on both is fine', S::categoryMismatch(null, '') === null);
check('housing campaign with normal audience refused', S::categoryMismatch('housing', null) !== null);
check('housing audience on normal campaign refused', S::categoryMismatch(null, 'housing') !== null);
check('social issues vs none is fine (no targeting rule)', S::categoryMismatch('social_issues', null) === null);

// Map pins (Meta custom_locations)
$pinSpec = S::sanitizeSpec(['include' => [
    ['type' => 'pin', 'latitude' => '18.5150123', 'longitude' => '73.9270456', 'radius' => 3, 'name' => '<b>Magarpatta</b>'],
    ['type' => 'pin', 'latitude' => 18.515012, 'longitude' => 73.927046, 'radius' => 5],
    ['type' => 'pin', 'latitude' => 95, 'longitude' => 73, 'radius' => 5],
    ['type' => 'pin', 'latitude' => 'abc', 'longitude' => 73, 'radius' => 5],
], 'exclude' => [['type' => 'pin', 'latitude' => 18.6, 'longitude' => 73.8, 'radius' => 2]]]);
check('pin kept, duplicate and bad points dropped', count($pinSpec['include']) === 1);
check('pin rounded to 5 decimals', $pinSpec['include'][0]['latitude'] === 18.51501 && $pinSpec['include'][0]['longitude'] === 73.92705);
check('pin name stripped of tags', $pinSpec['include'][0]['name'] === 'Magarpatta');
check('pin not kept in exclude', $pinSpec['exclude'] === []);
check('pin 3 km valid', S::validate($pinSpec, null) === []);
$t = S::buildTargeting($pinSpec);
check('pin sent as custom_locations in km', ($t['geo_locations']['custom_locations'][0] ?? []) === ['latitude' => 18.51501, 'longitude' => 73.92705, 'radius' => 3, 'distance_unit' => 'kilometer']);
$big = $pinSpec;
$big['include'][0]['radius'] = 81;
check('pin radius over 80 refused', isset(S::validate($big, null)['radius']));
$zero = $pinSpec;
$zero['include'][0]['radius'] = 0;
check('pin radius 0 refused', isset(S::validate($zero, null)['radius']));
check('housing pin under 25 km refused', isset(S::validate($pinSpec, 'housing')['radius']));

// Job titles, employers, industries
$work = S::sanitizeSpec(['include' => [['type' => 'country', 'key' => 'IN', 'name' => 'India']],
    'work_positions' => [['id' => '105553', 'name' => 'Software Engineer'], ['id' => 'x1', 'name' => 'Bad']],
    'work_employers' => [['id' => '200', 'name' => 'Infosys']],
    'industries'     => [['id' => '6012903', 'name' => 'IT and technical services']]]);
check('work lists kept, bad id dropped', count($work['work_positions']) === 1 && count($work['work_employers']) === 1 && count($work['industries']) === 1);
$t = S::buildTargeting($work);
check('work lists sent in flexible_spec', isset($t['flexible_spec'][0]['work_positions'], $t['flexible_spec'][0]['work_employers'], $t['flexible_spec'][0]['industries']));
check('old spec without work lists still builds', isset(S::buildTargeting(S::sanitizeSpec(['include' => [['type' => 'country', 'key' => 'IN']]]))['geo_locations']));
check('employment audience with job titles refused', isset(S::validate($work, 'employment')['work']));
check('normal audience with job titles ok', S::validate($work, null) === []);
check('industry search row mapped', S::mapSearchRow('industry', ['id' => '6012903', 'name' => 'IT', 'path' => ['Industries', 'IT']]) === ['id' => '6012903', 'name' => 'IT', 'path' => 'Industries > IT']);

// Advantage+ audience age limits and excluded locations (Meta refuses these)
$adv = static fn (int $min, int $max): array => S::sanitizeSpec(['include' => [$india], 'age_min' => $min, 'age_max' => $max]);
check('advantage: 18-65 and 25-65 ok', S::validate($adv(18, 65), null, true) === [] && S::validate($adv(25, 65), null, true) === []);
check('advantage: age to below 65 refused', isset(S::validate($adv(18, 60), null, true)['age']));
check('advantage: age from above 25 refused', isset(S::validate($adv(30, 65), null, true)['age']));
check('normal audience keeps any age range', S::validate($adv(30, 50), null) === []);
$ex = S::sanitizeSpec(['include' => [$state], 'exclude' => [$exPin]]);
check('special category: excluded location refused', isset(S::validate($ex, 'housing')['exclude']) && isset(S::validate($ex, 'credit')['exclude']) && isset(S::validate($ex, 'employment')['exclude']));
check('normal audience can exclude locations', S::validate($ex, null) === []);
check('saved targeting with exclusions blocked for housing', S::targetingProblem(S::buildTargeting($ex), 'housing') !== null);
check('saved targeting with old ages blocked for credit', S::targetingProblem(S::buildTargeting($adv(30, 50)), 'credit') !== null);
check('saved advantage audience with age to 60 blocked', S::targetingProblem(S::buildTargeting($adv(18, 60), true), null) !== null);
check('same ages without advantage are fine', S::targetingProblem(S::buildTargeting($adv(18, 60)), null) === null);

echo PHP_EOL . "Passed: {$pass}, Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

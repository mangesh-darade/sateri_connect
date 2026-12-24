<?php

/**
 * Smart form fields always include a mobile number and do not repeat keys.
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\SmartFormService;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$fields = SmartFormService::normalizeFields([
    ['label' => 'City', 'type' => 'text', 'key' => 'City Name', 'required' => true],
    ['label' => 'Again', 'type' => 'text', 'key' => 'city_name'],
]);

$keys = array_column($fields, 'key');
check('mobile is added when missing', in_array('mobile', $keys, true));
check('text key is slug', in_array('city_name', $keys, true));
check('duplicate key is dropped', count(array_keys($keys, 'city_name', true)) === 1);

$typed = SmartFormService::normalizeFields([
    ['label' => 'Person', 'type' => 'name', 'key' => 'ignored'],
    ['label' => 'Phone', 'type' => 'mobile', 'key' => 'ignored'],
]);
check('name type uses name key', $typed[0]['key'] === 'name' || $typed[1]['key'] === 'name');
check('mobile type stays required', (static function (array $rows): bool {
    foreach ($rows as $row) {
        if ($row['type'] === 'mobile') {
            return $row['required'] === true;
        }
    }

    return false;
})($typed));

$drop = SmartFormService::normalizeFields([
    ['label' => 'Course', 'type' => 'select', 'options' => '[{"key":"php","value":"PHP 8"},{"key":"","value":"Java"},{"key":"php","value":"again"}]'],
    ['label' => 'Course', 'type' => 'select', 'options' => ['A']],
    ['label' => 'Mobile', 'type' => 'text'],
]);
check('dropdown options are key value with unique keys', $drop[1]['options'] === [['key' => 'php', 'value' => 'PHP 8'], ['key' => 'Java', 'value' => 'Java']]);
check('same label gets its own key', count(array_unique(array_column($drop, 'key'))) === count($drop) && count($drop) === 4);
check('text field cannot take the mobile key', $drop[3]['key'] === 'mobile_text');

$demo = SmartFormService::template('demo_booking');
check('demo template keeps all 13 fields with widths', count($demo['fields']) === 13 && $demo['fields'][1]['width'] === 'half' && count(array_unique(array_column($demo['fields'], 'key'))) === 13);
check('bad colour is dropped', SmartFormService::normalizeSettings(['color' => 'red;x:y', 'button_text' => ' Go ']) === ['button_text' => 'Go']);

check('custom css cannot close its style tag', ! str_contains(SmartFormService::normalizeSettings(['css' => 'a{}</style><script>'])['css'], '<'));

$slot = SmartFormService::normalizeFields([
    ['label' => 'When', 'type' => 'slot', 'options' => ['2:00 PM', '10:00', 'later', '25:00']],
    ['label' => 'Also', 'type' => 'slot'],
])[1];
check('slot times are cleaned and sorted', array_column($slot['options'], 'key') === ['10:00', '14:00'] && $slot['days'] === [1, 2, 3, 4, 5]);
check('a form has one calendar', count(array_keys(array_column(SmartFormService::normalizeFields([['type' => 'slot'], ['type' => 'slot', 'label' => 'B']]), 'type'), 'slot', true)) === 1);

$now  = new DateTimeImmutable('2026-12-22 09:00', new DateTimeZone('Asia/Kolkata'));
$pick = static function (string $value, string $zone = '') use ($slot, $now): string {
    try {
        return SmartFormService::slotText($slot, $value, $zone, 'Asia/Kolkata', $now);
    } catch (RuntimeException $e) {
        return '';
    }
};
check('open slot is accepted', $pick('2026-12-23 10:00') === 'December 23, 2026 at 10:00 AM (IST)');
check('visitor timezone is added', str_ends_with($pick('2026-12-23 10:00', 'Asia/Dubai'), 'visitor time Dec 23, 08:30 AM Asia/Dubai'));
check('today, weekend, unknown time, far date and junk are refused', $pick('2026-12-22 10:00') . $pick('2026-12-26 10:00') . $pick('2026-12-23 11:00') . $pick('2027-06-01 10:00') . $pick('2026-12-32 10:00') . $pick('tomorrow') === '');

check('system contact keys are not writable by a form', SmartFormService::normalizeFields([['label' => 'Source', 'type' => 'text']])[1]['key'] === 'form_source');

$saved = ['name' => '919999999999', 'mobile' => '919999999999', 'email' => 'old@x.in', 'custom_fields' => '{"city":"Pune"}'];
$change = SmartFormService::fillEmpty($saved, ['name' => 'Asha', 'email' => 'new@x.in', 'country' => ''], ['city' => 'Mumbai', 'stores' => '2']);
check('a saved contact gets only its empty values', $change === ['name' => 'Asha', 'custom_fields' => ['city' => 'Pune', 'stores' => '2']]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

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

check('system contact keys are not writable by a form', SmartFormService::normalizeFields([['label' => 'Source', 'type' => 'text']])[1]['key'] === 'form_source');

$saved = ['name' => '919999999999', 'mobile' => '919999999999', 'email' => 'old@x.in', 'custom_fields' => '{"city":"Pune"}'];
$change = SmartFormService::fillEmpty($saved, ['name' => 'Asha', 'email' => 'new@x.in', 'country' => ''], ['city' => 'Mumbai', 'stores' => '2']);
check('a saved contact gets only its empty values', $change === ['name' => 'Asha', 'custom_fields' => ['city' => 'Pune', 'stores' => '2']]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

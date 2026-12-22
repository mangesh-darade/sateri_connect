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
check('demo template keeps all 12 fields with widths', count($demo['fields']) === 12 && $demo['fields'][0]['width'] === 'half' && count(array_unique(array_column($demo['fields'], 'key'))) === 12);
check('bad colour is dropped', SmartFormService::normalizeSettings(['color' => 'red;x:y', 'button_text' => ' Go ']) === ['button_text' => 'Go']);

check('custom css cannot close its style tag', ! str_contains(SmartFormService::normalizeSettings(['css' => 'a{}</style><script>'])['css'], '<'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

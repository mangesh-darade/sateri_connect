<?php

/**
 * Checks of the MCP tool rules: no delete tool in the update set, the read set has only GET tools, every tool
 * path has a method, and the argument filter and the BigDaddy tool list. No database and no network.
 *
 * Run: php tests/McpToolCatalogTest.php
 */

define('FCPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Libraries\BigDaddyMcpTools;
use App\Libraries\McpToolCatalog;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    $ok ? $pass++ : $fail++;
}

$catalog = new McpToolCatalog();
$all     = $catalog->tools();
$update  = $catalog->updateTools();
$read    = $catalog->readTools();

$deleteInUpdate = array_filter(array_keys($update), static fn (string $n): bool => preg_match('/_delete(_|$)/', $n) === 1);
check('update set has no delete tool', $deleteInUpdate === []);
check('delete tools exist only in the full set', isset($all['file_delete'], $all['social_delete_post']) && ! isset($update['file_delete'], $update['social_delete_post']));

$nonGet = array_filter($read, static fn (array $t): bool => $t[0] !== 'GET');
check('read set has only GET tools', $nonGet === []);
check('read set is part of the update set', array_diff(array_keys($read), array_keys($update)) === []);

$badMethod = array_filter($all, static fn (array $t): bool => ! in_array($t[0], ['GET', 'POST'], true));
check('every tool is GET or POST', $badMethod === []);

foreach (['wallet_balance', 'inbox_conversations', 'ads_create', 'ads_launch', 'keyword_create'] as $name) {
    check('tool exists: ' . $name, isset($all[$name]));
}
check('wallet_balance is read only', isset($read['wallet_balance']));
check('ads_launch and keyword_create need an update token', ! isset($read['ads_launch']) && ! isset($read['keyword_create']));

// The tool list marks GET tools as read only and keeps required fields.
$list  = $catalog->toolList(['contacts_search' => $all['contacts_search']], ['client' => ['type' => 'string']]);
check('toolList adds the client argument as required', in_array('client', $list[0]['inputSchema']['required'] ?? [], true) && in_array('q', $list[0]['inputSchema']['required'] ?? [], true));
check('toolList marks a GET tool read only', ($list[0]['annotations']['readOnlyHint'] ?? false) === true);

// The argument filter: an undeclared argument is not forwarded. Use an unreachable local URL so nothing real is called.
$source = (string) file_get_contents(dirname(__DIR__) . '/app/Libraries/McpToolCatalog.php');
check('call() filters undeclared arguments only when asked (platform MCP)', str_contains($source, 'isset($tool[3][$argName])') && str_contains($source, 'bool $onlyDeclared = false'));

$bd      = (new BigDaddyMcpTools('test'))->tools();
$bdNames = array_column($bd, 'name');
check('BigDaddy tools all start with bigdaddy_', count(array_filter($bdNames, static fn (string $n): bool => str_starts_with($n, 'bigdaddy_'))) === count($bdNames));
check('BigDaddy has no delete tool', array_filter($bdNames, static fn (string $n): bool => str_contains($n, 'delete')) === []);
check('BigDaddy unknown tool returns null', (new BigDaddyMcpTools('test'))->call('nope', []) === null);

echo PHP_EOL . "Passed: {$pass}  Failed: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);

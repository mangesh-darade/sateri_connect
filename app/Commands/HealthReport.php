<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\SecurityChecks;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Prints the security checks of one client installation. Exit code 1 when a check fails.
 *
 *   php spark health:report
 *   php spark health:report -tenant acme
 */
class HealthReport extends BaseCommand
{
    protected $group       = 'Sateri';
    protected $name        = 'health:report';
    protected $description = 'Security checks of this installation (environment, app secret, unsigned webhooks, default admin).';
    protected $usage       = 'health:report [-tenant <key>]';

    public function run(array $params)
    {
        $tenant = (string) (CLI::getOption('tenant') ?? '');
        if ($tenant !== '') {
            \App\Libraries\TenantResolver::ensureFromPublicKey($tenant);
        }

        $failed = 0;
        foreach ((new SecurityChecks())->run() as $check) {
            $mark = $check['ok'] ? 'OK  ' : 'FAIL';
            CLI::write($mark . ' ' . $check['label'] . ' - ' . $check['detail'], $check['ok'] ? 'green' : 'red');
            $failed += $check['ok'] ? 0 : 1;
        }
        CLI::write($failed === 0 ? 'All checks passed.' : $failed . ' check(s) failed.', $failed === 0 ? 'green' : 'red');

        return $failed === 0 ? EXIT_SUCCESS : EXIT_ERROR;
    }
}

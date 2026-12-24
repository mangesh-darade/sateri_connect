<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\EachTenant;
use App\Libraries\AdsRuleService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Every hour: checks the ad rules (Ads > Rules) against the stored Meta numbers and sends the alerts.
 * Rules only notify; nothing on Meta is changed.
 *
 *   php spark ads:rules              every active client
 *   php spark ads:rules -tenant acme one client
 */
class AdsRules extends BaseCommand
{
    use EachTenant;

    protected $group       = 'Ads';
    protected $name        = 'ads:rules';
    protected $description = 'Check ad rules and send alerts (never changes an ad).';
    protected $usage       = 'ads:rules [-tenant <key>]';
    protected $options     = ['-tenant' => 'Only this client key (default: all active clients)'];

    public function run(array $params)
    {
        $this->eachTenant(static function (string $key): void {
            $r = (new AdsRuleService())->run();
            if ($r['alerts'] > 0) {
                CLI::write(($key !== '' ? $key . ': ' : '') . $r['rules'] . ' rule(s), ' . $r['alerts'] . ' alert(s)');
            }
        });

        return EXIT_SUCCESS;
    }
}

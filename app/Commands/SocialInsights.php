<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\EachTenant;
use App\Libraries\SocialInsightsService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Every 6 hours: read views, likes, comments, shares and reach of recently published social posts.
 *
 *   php spark social:insights              every active client
 *   php spark social:insights -tenant acme one client
 */
class SocialInsights extends BaseCommand
{
    use EachTenant;

    protected $group       = 'Social';
    protected $name        = 'social:insights';
    protected $description = 'Read post numbers (views, likes, comments, shares, reach) from Facebook, Instagram and YouTube.';
    protected $usage       = 'social:insights [-tenant <key>]';
    protected $options     = ['-tenant' => 'Only this client key (default: all active clients)'];

    public function run(array $params)
    {
        $this->eachTenant(static function (string $key): void {
            // Built after the tenant switch so it reads this client's posts.
            $r = (new SocialInsightsService())->run();
            CLI::write(($key !== '' ? $key . ': ' : '') . $r['data']['saved'] . ' saved, ' . $r['data']['skipped'] . ' skipped' . ($r['ok'] ? '' : ' (' . $r['message'] . ')'));
        });

        return EXIT_SUCCESS;
    }
}

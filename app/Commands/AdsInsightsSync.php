<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\EachTenant;
use App\Libraries\MetaInsightsService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Every 6 hours: yesterday's and today's spend, clicks and leads per ad from Meta (for the Lead cost report).
 *
 *   php spark ads:insights-sync              every active client with an ad account saved
 *   php spark ads:insights-sync -tenant acme one client
 *   php spark ads:insights-sync -days 30     read the last 30 days (first run)
 */
class AdsInsightsSync extends BaseCommand
{
    use EachTenant;

    protected $group       = 'Ads';
    protected $name        = 'ads:insights-sync';
    protected $description = 'Sync daily ad spend, clicks and leads per ad from Meta Insights.';
    protected $usage       = 'ads:insights-sync [-tenant <key>] [-days <n>]';
    protected $options     = ['-tenant' => 'Only this client key (default: all active clients)', '-days' => 'Days to read, 1-90 (default 2)'];

    public function run(array $params)
    {
        $days = (int) (CLI::getOption('days') ?? 2);

        $this->eachTenant(static function (string $key) use ($days): void {
            $r = (new MetaInsightsService())->sync($days);
            if ($r['rows'] > 0 || ! $r['ok']) {
                CLI::write(($key !== '' ? $key . ': ' : '') . $r['rows'] . ' row(s)' . ($r['ok'] ? '' : ' - ' . $r['message']));
            }
        });

        return EXIT_SUCCESS;
    }
}

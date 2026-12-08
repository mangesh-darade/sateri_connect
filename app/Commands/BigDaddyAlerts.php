<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\BigDaddyClientService;
use App\Libraries\BigDaddyReportService;
use App\Libraries\BigDaddyService;
use App\Libraries\MasterTenantRepository;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Services;
use Throwable;

/**
 * BigDaddy client alerts. Cron, once a day:
 *
 *   php spark bigdaddy:alerts [days]
 *
 * Checks every client's alert limits (and the default setup) and sends one email with all alerts to the address
 * saved on the BigDaddy Client report page. Nothing is sent when there are no alerts.
 */
class BigDaddyAlerts extends BaseCommand
{
    protected $group       = 'Platform';
    protected $name        = 'bigdaddy:alerts';
    protected $description = 'Email BigDaddy client alerts (ad spend above limit, sessions below limit).';
    protected $usage       = 'bigdaddy:alerts [days]';
    protected $arguments   = ['days' => 'Period in days: 7, 14, 30 or 90 (default 7)'];

    public function run(array $params)
    {
        $days = (int) ($params[0] ?? 7);
        if (! in_array($days, [7, 14, 30, 90], true)) {
            $days = 7;
        }

        try {
            $email   = (new MasterTenantRepository())->getPlatformSetting('bd_alert_email');
            $clients = new BigDaddyClientService();
            $targets = [['id' => '', 'name' => 'Default setup']];
            foreach ($clients->all() as $client) {
                $targets[] = $client;
            }

            $lines = [];
            foreach ($targets as $target) {
                $service = new BigDaddyService(null, $target['id']);
                $report  = (new BigDaddyReportService())->build($service, $clients->limits($target['id']), $days);
                foreach ($report['alerts'] as $alert) {
                    $lines[] = $target['name'] . ': ' . $alert;
                }
            }
        } catch (Throwable $e) {
            CLI::error('Alert check failed: ' . get_class($e));

            return;
        }

        if ($lines === []) {
            CLI::write('No alerts.', 'green');

            return;
        }
        foreach ($lines as $line) {
            CLI::write($line, 'yellow');
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            CLI::write('No alert email saved on the Client report page, so nothing was sent.', 'red');

            return;
        }

        try {
            $mailer = Services::email();
            $mailer->setTo($email);
            $mailer->setSubject('BigDaddy alerts: ' . count($lines));
            $mailer->setMessage("BigDaddy found these problems (last " . $days . " days):\n\n" . implode("\n", $lines));
            if ($mailer->send(false)) {
                CLI::write('Alert email sent.', 'green');
            } else {
                CLI::error('The email could not be sent. Check the email settings.');
            }
        } catch (Throwable $e) {
            CLI::error('The email could not be sent: ' . get_class($e));
        }
    }
}

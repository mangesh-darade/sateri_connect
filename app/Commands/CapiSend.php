<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\EachTenant;
use App\Libraries\MetaConversionsService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Every 5 minutes: send the queued Lead and Purchase events of Click-to-WhatsApp chats to the Meta Conversions API.
 *
 *   php spark capi:send              every active client
 *   php spark capi:send -tenant acme one client
 */
class CapiSend extends BaseCommand
{
    use EachTenant;

    protected $group       = 'Ads';
    protected $name        = 'capi:send';
    protected $description = 'Send queued Lead and Purchase events to the Meta Conversions API.';
    protected $usage       = 'capi:send [-tenant <key>]';
    protected $options     = ['-tenant' => 'Only this client key (default: all active clients)'];

    public function run(array $params)
    {
        $this->eachTenant(static function (string $key): void {
            // Built after the tenant switch so it reads this client's settings and events.
            $r = (new MetaConversionsService())->sendDue();
            if ($r['sent'] > 0 || $r['failed'] > 0) {
                CLI::write(($key !== '' ? $key . ': ' : '') . $r['sent'] . ' sent, ' . $r['failed'] . ' failed');
            }
        });

        return EXIT_SUCCESS;
    }
}

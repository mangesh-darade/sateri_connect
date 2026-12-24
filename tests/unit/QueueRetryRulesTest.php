<?php

use App\Libraries\ChannelSender;
use App\Libraries\WhatsAppConsentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class QueueRetryRulesTest extends CIUnitTestCase
{
    public function testErrorsThatCanNeverSucceedAreNotRetried(): void
    {
        foreach ([
            'Outside the 24-hour messaging window. Only template messages can be sent.',
            'Contact has no valid mobile number.',
            WhatsAppConsentService::POLICY_PREFIX . ' template is not approved',
            ChannelSender::BLOCKED_PREFIX . ' template messages are not available on instagram.',
            '(#131026) Message undeliverable',
            '(#131047) Re-engagement message',
            '(#131051) Unsupported message type',
            // The customer may already have it.
            'cURL error 28: Operation timed out',
            WhatsAppConsentService::UNCONFIRMED_MESSAGE,
        ] as $message) {
            $this->assertFalse(WhatsAppConsentService::isRetryableError($message), $message);
        }
    }

    public function testTemporaryErrorsAreRetried(): void
    {
        $this->assertTrue(WhatsAppConsentService::isRetryableError('WhatsApp API rate limit reached. Wait a moment and try again.'));
        $this->assertTrue(WhatsAppConsentService::isRetryableError('(#2) Service temporarily unavailable'));
    }

    public function testBackoffGrowsExponentially(): void
    {
        $first  = WhatsAppConsentService::retryDelaySeconds('timeout', 1);
        $second = WhatsAppConsentService::retryDelaySeconds('timeout', 2);
        $third  = WhatsAppConsentService::retryDelaySeconds('timeout', 3);

        $this->assertSame($first * 2, $second);
        $this->assertSame($first * 4, $third);
        $this->assertLessThanOrEqual(1800, WhatsAppConsentService::retryDelaySeconds('timeout', 20));
    }
}

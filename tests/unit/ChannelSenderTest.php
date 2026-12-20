<?php

use App\Libraries\ChannelSender;
use App\Libraries\MetaPageMessagingAPI;
use App\Libraries\SettingsService;
use App\Libraries\WhatsAppConsentService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Instagram / Messenger sending for the queue and the keyword bot. No Meta call is made: the Page API is mocked.
 *
 * @internal
 */
final class ChannelSenderTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('whatsapp');
    }

    /** @return array<string, mixed> */
    private function contact(string $channel = 'instagram'): array
    {
        return [
            'id'            => 7,
            'channel'       => $channel,
            'external_id'   => 'IGSID123',
            'mobile'        => null,
            'last_reply_at' => date('Y-m-d H:i:s'),
        ];
    }

    private function sender(?MetaPageMessagingAPI $api = null, bool $instagram = true, bool $messenger = true, bool $configured = true): ChannelSender
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('isInstagramInboxEnabled')->willReturn($instagram);
        $settings->method('isMessengerInboxEnabled')->willReturn($messenger);

        if ($api === null) {
            $api = $this->createMock(MetaPageMessagingAPI::class);
        }
        $api->method('isConfigured')->willReturn($configured);

        return new ChannelSender($settings, $api);
    }

    public function testInstagramTextGoesToPageApiWithTheIgsid(): void
    {
        $api = $this->createMock(MetaPageMessagingAPI::class);
        $api->expects($this->once())->method('sendText')->with('IGSID123', 'Hello', 'instagram')->willReturn(['message_id' => 'mid.1']);

        $result = $this->sender($api)->send($this->contact(), 'text', ['text' => 'Hello']);

        $this->assertSame('mid.1', $result['message_id']);
    }

    public function testMessengerImageUsesAttachmentWithPublicLink(): void
    {
        $api = $this->createMock(MetaPageMessagingAPI::class);
        $api->expects($this->once())->method('sendAttachment')->with('IGSID123', 'image', 'https://example.com/a.jpg', 'Look')->willReturn(['message_id' => 'mid.2']);

        $this->sender($api)->send($this->contact('messenger'), 'image', ['link' => 'https://example.com/a.jpg', 'caption' => 'Look']);
    }

    public function testDocumentIsSentAsFileAttachment(): void
    {
        $api = $this->createMock(MetaPageMessagingAPI::class);
        $api->expects($this->once())->method('sendAttachment')->with('IGSID123', 'file', 'https://example.com/a.pdf', null)->willReturn([]);

        $this->sender($api)->send($this->contact(), 'document', ['link' => 'https://example.com/a.pdf']);
    }

    public function testTemplateIsBlockedAndNeverRetried(): void
    {
        try {
            $this->sender()->send($this->contact(), 'template', ['template_name' => 'x']);
            $this->fail('A template must be blocked on Instagram.');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith(ChannelSender::BLOCKED_PREFIX, $e->getMessage());
            $this->assertFalse(WhatsAppConsentService::isRetryableError($e->getMessage()));
        }
    }

    public function testMediaWithoutHttpsLinkIsBlocked(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(ChannelSender::BLOCKED_PREFIX);
        $this->sender()->send($this->contact(), 'image', ['link' => 'http://example.com/a.jpg']);
    }

    public function testDisabledInboxIsBlocked(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Instagram inbox is disabled');
        $this->sender(null, false)->send($this->contact(), 'text', ['text' => 'Hi']);
    }

    public function testPageNotConfiguredIsBlocked(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Page ID and Page Access Token');
        $this->sender(null, true, true, false)->send($this->contact(), 'text', ['text' => 'Hi']);
    }

    public function testOutsideTheDayWindowIsNotRetried(): void
    {
        $contact                  = $this->contact();
        $contact['last_reply_at'] = date('Y-m-d H:i:s', strtotime('-3 days'));
        $contact['id']            = 0; // no database lookup for older messages

        try {
            $this->sender()->send($contact, 'text', ['text' => 'Hi']);
            $this->fail('Outside the window must fail.');
        } catch (RuntimeException $e) {
            $this->assertFalse(WhatsAppConsentService::isRetryableError($e->getMessage()));
        }
    }

    public function testWhatsAppContactIsNotHandledHere(): void
    {
        $this->expectException(RuntimeException::class);
        $this->sender()->send($this->contact('whatsapp'), 'text', ['text' => 'Hi']);
    }

    public function testChannelDefaultsToWhatsApp(): void
    {
        $this->assertSame('whatsapp', ChannelSender::channelOf(['id' => 1]));
        $this->assertTrue(ChannelSender::isPageChannel('messenger'));
        $this->assertFalse(ChannelSender::isPageChannel('whatsapp'));
    }
}

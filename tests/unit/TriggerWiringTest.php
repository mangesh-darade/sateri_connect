<?php

use App\Libraries\AutomationEngine;
use App\Libraries\CampaignReplies;
use App\Libraries\TagTrigger;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * campaign_replied and tag_added fire from real code paths; the tag chain is capped.
 *
 * @internal
 */
final class TriggerWiringTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        $this->setDepth(0);
        Services::resetSingle('automationEngine');
        parent::tearDown();
    }

    private function setDepth(int $depth): void
    {
        $p = new ReflectionProperty(AutomationEngine::class, 'depth');
        $p->setAccessible(true);
        $p->setValue(null, $depth);
    }

    public function testTagAddedFiresOncePerNewTag(): void
    {
        $engine = $this->createMock(AutomationEngine::class);
        $engine->expects($this->exactly(2))->method('processTrigger')
            ->with('tag_added', $this->callback(static fn (array $c): bool => $c['contact_id'] === 9 && $c['_trigger_depth'] === 1));
        Services::injectMock('automationEngine', $engine);

        TagTrigger::fire(9, [3, 4, 3], 'api');
    }

    public function testTagChainStopsAtDepthThree(): void
    {
        $engine = $this->createMock(AutomationEngine::class);
        $engine->expects($this->never())->method('processTrigger');
        Services::injectMock('automationEngine', $engine);

        $this->setDepth(AutomationEngine::MAX_TRIGGER_DEPTH);
        TagTrigger::fire(9, [3], 'automation');
    }

    public function testNothingFiresWithoutNewTags(): void
    {
        $engine = $this->createMock(AutomationEngine::class);
        $engine->expects($this->never())->method('processTrigger');
        Services::injectMock('automationEngine', $engine);

        TagTrigger::fire(9, [], 'panel');
    }

    public function testCampaignRepliedFiresOnceForTheCampaignInTheWindow(): void
    {
        $engine = $this->createMock(AutomationEngine::class);
        $engine->expects($this->once())->method('processTrigger')
            ->with('campaign_replied', $this->callback(static fn (array $c): bool => $c['campaign_id'] === 55 && $c['contact_id'] === 4001));
        Services::injectMock('automationEngine', $engine);

        $replies = new class () extends CampaignReplies {
            protected function latestCampaignId(int $contactId): ?int
            {
                return 55;
            }
        };

        $contactId = 4001;
        cache()->delete('camp_replied_' . sha1('default:55:4001'));
        $this->assertTrue($replies->onInbound($contactId, ['message_id' => 1]));
        $this->assertFalse($replies->onInbound($contactId, ['message_id' => 2]), 'a second reply does not fire again');
        cache()->delete('camp_replied_' . sha1('default:55:4001'));
    }

    public function testNoCampaignMessageMeansNoTrigger(): void
    {
        $engine = $this->createMock(AutomationEngine::class);
        $engine->expects($this->never())->method('processTrigger');
        Services::injectMock('automationEngine', $engine);

        $replies = new class () extends CampaignReplies {
            protected function latestCampaignId(int $contactId): ?int
            {
                return null;
            }
        };

        $this->assertFalse($replies->onInbound(1, []));
    }

    public function testIncomingWebhookBodyBecomesContext(): void
    {
        $controller = new App\Controllers\AutomationWebhook();
        $m          = new ReflectionMethod($controller, 'buildContext');
        $m->setAccessible(true);

        $context = $m->invoke($controller, ['order_id' => 'A1', 'amount' => 250, 'bad key!' => 'x', 'contact_id' => 99, '_stop_automation' => true, 'automation_id' => 5]);

        $this->assertSame('A1', $context['order_id']);
        $this->assertSame(250, $context['amount']);
        $this->assertArrayNotHasKey('bad key!', $context);
        $this->assertSame('incoming_webhook', $context['source']);
        $this->assertArrayNotHasKey('contact_id', $context, 'the caller cannot pick the contact');
        $this->assertArrayNotHasKey('_stop_automation', $context);
        $this->assertArrayNotHasKey('automation_id', $context);
        $this->assertSame('A1', $context['webhook']['order_id']);
    }
}

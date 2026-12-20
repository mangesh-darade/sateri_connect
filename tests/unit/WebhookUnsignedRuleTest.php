<?php

use App\Controllers\Webhooks;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unsigned Meta webhooks are refused unless webhook.allowUnsigned is set, and never in production.
 *
 * @internal
 */
final class WebhookUnsignedRuleTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['webhook.allowUnsigned'], $_ENV['webhook.allowUnsigned']);
        putenv('webhook.allowUnsigned');
        parent::tearDown();
    }

    private function allowed(): bool
    {
        $controller = new Webhooks();
        $method     = new ReflectionMethod($controller, 'allowUnsignedWebhooks');
        $method->setAccessible(true);

        return (bool) $method->invoke($controller);
    }

    public function testDefaultIsRefusedEvenOutsideProduction(): void
    {
        $this->assertNotSame('production', ENVIRONMENT);
        $this->assertFalse($this->allowed());
    }

    public function testExplicitSettingAllowsItOutsideProduction(): void
    {
        $_SERVER['webhook.allowUnsigned'] = 'true';
        $this->assertTrue($this->allowed());
    }

    public function testFalseSettingRefuses(): void
    {
        $_SERVER['webhook.allowUnsigned'] = 'false';
        $this->assertFalse($this->allowed());
    }
}

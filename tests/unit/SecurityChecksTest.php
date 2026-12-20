<?php

use App\Libraries\SecurityChecks;
use App\Libraries\SettingsService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SecurityChecksTest extends CIUnitTestCase
{
    private function checks(array $values, string $provider = 'meta'): SecurityChecks
    {
        $settings = $this->createMock(SettingsService::class);
        $settings->method('getWhatsAppProvider')->willReturn($provider);
        $settings->method('get')->willReturnCallback(static fn (string $key, mixed $default = null) => $values[$key] ?? $default);

        return new SecurityChecks($settings);
    }

    public function testEmptyAppSecretFails(): void
    {
        $rows = array_column($this->checks([])->run(), null, 'key');
        $this->assertFalse($rows['app_secret']['ok']);
    }

    public function testSavedAppSecretPassesForTheActiveProvider(): void
    {
        $rows = array_column($this->checks(['meta_webhook_secret' => 'abc'])->run(), null, 'key');
        $this->assertTrue($rows['app_secret']['ok']);

        $rows = array_column($this->checks(['meta_webhook_secret' => 'abc'], 'cheerio')->run(), null, 'key');
        $this->assertFalse($rows['app_secret']['ok'], 'External uses its own secret');
    }

    public function testEnvironmentCheckFailsOutsideProduction(): void
    {
        $rows = array_column($this->checks([])->run(), null, 'key');
        $this->assertSame(ENVIRONMENT === 'production', $rows['environment']['ok']);
    }

    public function testUnsignedSettingFailsTheCheckOutsideProduction(): void
    {
        $rows = array_column($this->checks(['webhook_allow_unsigned' => '1'])->run(), null, 'key');
        $this->assertSame(ENVIRONMENT === 'production', $rows['unsigned_webhooks']['ok']);

        $rows = array_column($this->checks(['webhook_allow_unsigned' => '0'])->run(), null, 'key');
        $this->assertTrue($rows['unsigned_webhooks']['ok']);
    }
}

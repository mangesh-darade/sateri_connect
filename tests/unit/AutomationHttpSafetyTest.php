<?php

use App\Libraries\AutomationEngine;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * SSRF rules of the automation HTTP step. IP literals only: no DNS lookups in tests.
 *
 * @internal
 */
final class AutomationHttpSafetyTest extends CIUnitTestCase
{
    private function engine(): AutomationEngine
    {
        return (new ReflectionClass(AutomationEngine::class))->newInstanceWithoutConstructor();
    }

    private function call(string $method, mixed ...$args): mixed
    {
        $m = new ReflectionMethod(AutomationEngine::class, $method);
        $m->setAccessible(true);

        return $m->invoke($this->engine(), ...$args);
    }

    public function testPrivateLoopbackLinkLocalAndMetadataAreBlocked(): void
    {
        foreach ([
            'https://10.0.0.5/x', 'https://172.16.3.4/x', 'https://192.168.1.10/x', 'https://127.0.0.1/x',
            'https://169.254.169.254/latest/meta-data', 'https://0.0.0.0/x', 'https://[::1]/x',
            'https://[fc00::1]/x', 'https://[fe80::1]/x',
        ] as $url) {
            $this->assertNull($this->call('publicHostIps', $url), $url);
        }
    }

    public function testPublicAddressIsAllowed(): void
    {
        $this->assertSame(['93.184.216.34'], $this->call('publicHostIps', 'https://93.184.216.34/hook'));
    }

    public function testPlaceholderInHostIsRejected(): void
    {
        $this->assertNull($this->call('safeHttpUrl', 'https://{{host}}/hook', ['host' => '93.184.216.34']));
        $this->assertNull($this->call('safeHttpUrl', 'https://93.184.216.34{{x}}/hook', ['x' => '@evil.test']));
        $this->assertNull($this->call('safeHttpUrl', 'https://user:pass@93.184.216.34/hook', []));
    }

    public function testPlaceholdersInPathAndQueryAreEncoded(): void
    {
        $url = $this->call('safeHttpUrl', 'https://93.184.216.34/c/{{name}}?q={{q}}', ['name' => 'a b', 'q' => 'x&y=#z']);
        $this->assertSame('https://93.184.216.34/c/a%20b?q=x%26y%3D%23z', $url);
    }

    public function testPlainHttpNeedsTheSetting(): void
    {
        $this->assertNull($this->call('safeHttpUrl', 'http://93.184.216.34/hook', []));
    }

    public function testLimits(): void
    {
        $this->assertSame(15, AutomationEngine::HTTP_MAX_TIMEOUT);
        $this->assertSame(1048576, AutomationEngine::HTTP_MAX_BODY_BYTES);
    }
}

<?php

use App\Libraries\LocalMediaUrl;
use App\Libraries\MediaPolicy;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SignedMediaUrlTest extends CIUnitTestCase
{
    private function parts(string $url): array
    {
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [basename((string) parse_url($url, PHP_URL_PATH)), (int) $query['exp'], (string) $query['sig']];
    }

    public function testFreshSignedLinkIsValid(): void
    {
        [$file, $exp, $sig] = $this->parts(LocalMediaUrl::signedPublicUrl('abc123.jpg'));

        $this->assertSame('abc123.jpg', $file);
        $this->assertTrue(LocalMediaUrl::publicLinkValid($file, $exp, $sig));
    }

    public function testLinkExpiresAfterOneHour(): void
    {
        $now = 1_800_000_000;
        [$file, $exp, $sig] = $this->parts(LocalMediaUrl::signedPublicUrl('abc123.jpg', 3600, $now));

        $this->assertSame($now + 3600, $exp);
        $this->assertTrue(LocalMediaUrl::publicLinkValid($file, $exp, $sig, $now + 3599));
        $this->assertFalse(LocalMediaUrl::publicLinkValid($file, $exp, $sig, $now + 3601));
    }

    public function testTamperingIsRejected(): void
    {
        [$file, $exp, $sig] = $this->parts(LocalMediaUrl::signedPublicUrl('abc123.jpg'));

        $this->assertFalse(LocalMediaUrl::publicLinkValid('other.jpg', $exp, $sig), 'other file');
        $this->assertFalse(LocalMediaUrl::publicLinkValid($file, $exp + 3600, $sig), 'longer expiry');
        $this->assertFalse(LocalMediaUrl::publicLinkValid($file, $exp, strrev($sig)), 'wrong signature');
        $this->assertFalse(LocalMediaUrl::publicLinkValid($file, $exp, ''), 'no signature');
        $this->assertFalse(LocalMediaUrl::publicLinkValid('../abc123.jpg', $exp, $sig), 'path traversal');
    }

    public function testOneMimeListForEveryChannel(): void
    {
        $this->assertNull(MediaPolicy::check('image/png', 1000));
        $this->assertNull(MediaPolicy::check('application/pdf; charset=binary', 1000));
        $this->assertStringContainsString('not allowed', (string) MediaPolicy::check('text/html', 10));
        $this->assertStringContainsString('not allowed', (string) MediaPolicy::check('image/svg+xml', 10));
        $this->assertStringContainsString('16MB', (string) MediaPolicy::check('video/mp4', 17 * 1024 * 1024));
        $this->assertSame('video', MediaPolicy::typeOf('video/mp4'));
        $this->assertSame('document', MediaPolicy::typeOf('application/pdf'));
    }
}

<?php

declare(strict_types=1);

/**
 * Pure-logic checks for incoming email (MIME parsing, quoted text, addresses). No database, no AWS.
 *
 * Run:
 *   php tests/EmailInboundUnitTest.php
 */

define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR);
chdir(FCPATH);

require FCPATH . '../app/Config/Paths.php';
$paths = new \Config\Paths();
require $paths->systemDirectory . '/Boot.php';
\CodeIgniter\Boot::bootSpark($paths);

$pass = 0;
$fail = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $pass, $fail;

    if ($condition) {
        $pass++;
        echo "[PASS] {$label}\n";

        return;
    }

    $fail++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

$service = new \App\Libraries\EmailInboundService();

$raw = "From: =?UTF-8?B?UmFtZXNoIEt1bWFy?= <Ramesh@Example.com>\r\n"
    . "Subject: =?UTF-8?Q?Re:_Diwali_offer?=\r\n"
    . "Message-ID: <abc123@mail.example.com>\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: multipart/mixed; boundary=\"outer\"\r\n\r\n"
    . "preamble\r\n"
    . "--outer\r\n"
    . "Content-Type: multipart/alternative; boundary=\"inner\"\r\n\r\n"
    . "--inner\r\n"
    . "Content-Type: text/plain; charset=\"UTF-8\"\r\n"
    . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
    . "Yes, I want 2 boxes. Price =E2=82=B9500?\r\n\r\n"
    . "On Mon, 29 Dec 2026 at 10:00, Shop <reply+c12@reply.shop.com>\r\n"
    . "wrote:\r\n"
    . "> Diwali offer for you\r\n"
    . "--inner\r\n"
    . "Content-Type: text/html; charset=\"UTF-8\"\r\n\r\n"
    . "<p>Yes, I want 2 boxes.</p>\r\n"
    . "--inner--\r\n"
    . "--outer\r\n"
    . "Content-Type: application/pdf; name=\"order.pdf\"\r\n"
    . "Content-Disposition: attachment; filename=\"order.pdf\"\r\n"
    . "Content-Transfer-Encoding: base64\r\n\r\n"
    . base64_encode("%PDF-1.4 test") . "\r\n"
    . "--outer--\r\n";

$parsed = $service->parse($raw);
check('subject decoded', ($parsed['headers']['subject'] ?? '') === 'Re: Diwali offer', $parsed['headers']['subject'] ?? '');
check('plain text found and decoded', str_contains($parsed['text'], "₹500"), $parsed['text']);
check('html part found', str_contains($parsed['html'], '<p>Yes'));
check('one attachment', count($parsed['attachments']) === 1 && $parsed['attachments'][0]['name'] === 'order.pdf');
check('attachment decoded', ($parsed['attachments'][0]['data'] ?? '') === '%PDF-1.4 test');

$reply = $service->stripQuoted(str_replace("\r\n", "\n", $parsed['text']));
check('quoted part removed (two-line "wrote:")', $reply === 'Yes, I want 2 boxes. Price ₹500?', $reply);
check('outlook block removed', $service->stripQuoted("Thanks\n\nFrom: Shop <a@b.com>\nSent: Monday\nOld text") === 'Thanks');
check('one-line wrote at end removed', $service->stripQuoted("Ok\nOn Mon, 1 Jan, Shop wrote:") === 'Ok');
check('text without quote kept', $service->stripQuoted("Line one\nLine two") === "Line one\nLine two");

[$name, $email] = $service->splitAddress('=?UTF-8?B?UmFtZXNoIEt1bWFy?= <Ramesh@Example.com>');
check('address name decoded', $name === 'Ramesh Kumar', $name);
check('address email lower-cased', $email === 'ramesh@example.com', $email);
check('bare address', $service->splitAddress('a@b.co')[1] === 'a@b.co');
check('invalid address gives empty', $service->splitAddress('not an email')[1] === '');

$htmlText = $service->htmlToText('<style>x{}</style><p>Hi &amp; there</p><blockquote>old</blockquote>Bye');
check('html to text drops style and quote', str_contains($htmlText, 'Hi & there') && str_contains($htmlText, 'Bye') && ! str_contains($htmlText, 'x{}') && ! str_contains($htmlText, 'old'), $htmlText);
check('campaign id from reply address', \App\Libraries\SesInboundService::campaignIdFromAddress('reply+c45@reply.shop.com') === 45);
check('no campaign id on plain reply address', \App\Libraries\SesInboundService::campaignIdFromAddress('reply@reply.shop.com') === null);

$single = "Content-Type: text/plain; charset=ISO-8859-1\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode("Caf\xE9 ok") . "\r\n";
check('latin-1 single part converted', $service->parse($single)['text'] === 'Café ok', $service->parse($single)['text']);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

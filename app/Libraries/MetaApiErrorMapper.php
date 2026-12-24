<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\Exceptions\DatabaseException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Convert Meta Graph / WhatsApp Cloud API errors into operator-friendly messages.
 */
final class MetaApiErrorMapper
{
    /** WhatsApp Cloud API codes: https://developers.facebook.com/docs/whatsapp/cloud-api/support/error-codes/ */
    private const WHATSAPP_CODES = [
        '1'      => 'WhatsApp is temporarily unavailable. Please try again shortly.',
        '2'      => 'WhatsApp is temporarily unavailable. Please try again shortly.',
        '3'      => 'This WhatsApp Business Account does not have permission for the requested operation.',
        '4'      => 'WhatsApp API rate limit reached. Wait a moment and try again.',
        '10'     => 'This WhatsApp Business Account does not have permission for the requested operation.',
        '33'     => 'Phone Number ID is invalid for this WhatsApp Business Account or access token.',
        '102'    => 'WhatsApp access token is invalid or expired for this account. Reconnect WhatsApp in Settings.',
        '190'    => 'WhatsApp access token is invalid or expired for this account. Reconnect WhatsApp in Settings.',
        '368'    => 'This WhatsApp Business Account is restricted by Meta for a policy violation. Check it in WhatsApp Manager.',
        '80007'  => 'WhatsApp API rate limit reached. Wait a moment and try again.',
        '130429' => 'WhatsApp API rate limit reached. Wait a moment and try again.',
        '130472' => 'WhatsApp did not deliver this marketing message to this customer.',
        '130497' => 'This WhatsApp Business Account cannot message customers in this country.',
        '131000' => 'WhatsApp could not send this message. Please try again.',
        '131005' => 'This WhatsApp Business Account does not have permission for the requested operation.',
        '131008' => 'WhatsApp rejected this request because a required value is missing.',
        '131009' => 'WhatsApp rejected this request because one of its values is not valid.',
        '131016' => 'WhatsApp is temporarily unavailable. Please try again shortly.',
        '131021' => 'The sender and the recipient are the same WhatsApp number.',
        '131026' => 'This message cannot be delivered. The number may not be on WhatsApp or may use an old WhatsApp version.',
        '131030' => 'This number is not in the allowed test recipients of the WhatsApp test number.',
        '131031' => 'This WhatsApp Business Account is restricted by Meta. Check it in WhatsApp Manager.',
        '131042' => 'There is a payment problem on this WhatsApp Business Account. Check billing in WhatsApp Manager.',
        '131045' => 'This WhatsApp number is not registered. Register it in Settings before sending.',
        '131047' => 'Outside the 24-hour window. Send an approved template message instead.',
        '131048' => 'WhatsApp is limiting messages from this number because of its quality. Check the quality rating in WhatsApp Manager.',
        '131049' => 'WhatsApp did not deliver this marketing message to protect the customer from too many messages.',
        '131050' => 'This customer has stopped marketing messages from your business on WhatsApp.',
        '131051' => 'WhatsApp does not support this message type.',
        '131052' => 'WhatsApp could not download the media sent by the customer.',
        '131053' => 'WhatsApp could not process this media file. Check its format and size.',
        '131056' => 'Too many messages were sent to this customer in a short time. Wait a moment and try again.',
        '131057' => 'This WhatsApp Business Account is in maintenance mode. Please try again later.',
        '132000' => 'Required template variables are missing or invalid. Fill every variable before sending.',
        '132001' => 'Selected WhatsApp template was not found on this WhatsApp Business Account. Sync templates and try again.',
        '132005' => 'The template text is too long after filling the variables. Use shorter values.',
        '132007' => 'The template content was rejected because it breaks a WhatsApp policy.',
        '132012' => 'A template variable or header has the wrong format. Check the values and try again.',
        '132015' => 'Selected WhatsApp template is paused by Meta because of low quality.',
        '132016' => 'Selected WhatsApp template is not approved for this WhatsApp Business Account. Meta disabled it for low quality.',
        '133010' => 'This WhatsApp number is not registered. Register it in Settings before sending.',
    ];

    /** Graph, Messenger and Instagram codes: https://developers.facebook.com/docs/messenger-platform/error-codes/ */
    private const PAGE_CODES = [
        '1'    => 'Facebook / Instagram is temporarily unavailable. Please try again shortly.',
        '2'    => 'Facebook / Instagram is temporarily unavailable. Please try again shortly.',
        '3'    => 'The connected Page does not have permission for this action. Reconnect it and allow all the requested permissions.',
        '4'    => 'Facebook / Instagram rate limit reached. Wait a moment and try again.',
        '10'   => 'The connected Page does not have permission for this action. Reconnect it and allow all the requested permissions.',
        '17'   => 'Facebook / Instagram rate limit reached. Wait a moment and try again.',
        '32'   => 'Facebook / Instagram rate limit reached. Wait a moment and try again.',
        '100'  => 'Facebook / Instagram rejected this request because one of its values is not valid.',
        '102'  => 'The Facebook Page access token is invalid or expired. Reconnect the Page in Settings.',
        '190'  => 'The Facebook Page access token is invalid or expired. Reconnect the Page in Settings.',
        '368'  => 'Facebook / Instagram has restricted this action for a policy violation. Check the Page in Meta Business Suite.',
        '551'  => 'This person is not available on Messenger or Instagram right now.',
        '613'  => 'Facebook / Instagram rate limit reached. Wait a moment and try again.',
        '2022' => 'Facebook has temporarily disabled messages from this Page. Check the Page in Meta Business Suite.',
    ];

    /** Subcodes that say more than the code itself. */
    private const PAGE_SUBCODES = [
        '2018278' => 'Outside the 24-hour messaging window for this channel.',
        '2534022' => 'Outside the 24-hour messaging window for this channel.',
        '2018065' => 'Outside the 24-hour messaging window for this channel.',
        '2018108' => 'This person cannot receive messages right now.',
        '1545041' => 'This person is not available on Messenger or Instagram right now.',
        '2018300' => 'Another app is handling this conversation right now.',
        '2534037' => 'Another app is handling this conversation right now.',
        '2018001' => 'This person was not found for the connected Page. The chat may belong to another Page.',
        '2534014' => 'This person was not found for the connected Instagram account. The chat may belong to another account.',
        '2018008' => 'Facebook / Instagram could not fetch the file from this site. The site address must be public HTTPS.',
        '2018047' => 'Facebook / Instagram could not process this file. Check its format.',
        '2018109' => 'This file is too large for Messenger or Instagram.',
        '2018294' => 'Facebook / Instagram could not process this video. Check its format and length.',
        '2534013' => 'This Page is not linked to an Instagram account.',
        '2534041' => 'The Instagram account has turned off message access. Allow access to messages in the Instagram app settings.',
    ];

    /**
     * WhatsApp wording. The code decides; the text is only read when there is no code.
     * A message that already carries the [Meta #code] marker was mapped before and stays as it is.
     */
    public static function humanize(string $raw, ?int $httpStatus = null, mixed $errorCode = null): string
    {
        if (preg_match('/\[Meta #\d{1,7}\]/', $raw) === 1) {
            return $raw;
        }

        $lower  = strtolower($raw);
        $code   = self::cleanCode($errorCode);
        $marker = '';
        if ($code === '' && preg_match('/\(#(\d{1,7})\)/', $raw, $m) === 1) {
            // The queue decides on retries from the code, so it must survive the mapping.
            $code   = $m[1];
            $marker = ' [Meta #' . $code . ']';
        }

        if (str_contains($lower, "text['body']") || str_contains($lower, 'text.body') || str_contains($lower, 'body is required')) {
            return 'Text message body cannot be empty.' . $marker;
        }
        if ($code === '100') {
            return (str_contains($lower, 'phone number id') || str_contains($lower, 'unsupported get request') || str_contains($lower, 'unsupported post request')
                ? self::WHATSAPP_CODES['33']
                : 'WhatsApp rejected this request because one of its values is not valid. Check the details and try again.') . $marker;
        }
        if (isset(self::WHATSAPP_CODES[$code])) {
            return self::WHATSAPP_CODES[$code] . $marker;
        }
        if ($code !== '' && (int) $code >= 200 && (int) $code <= 299) {
            return self::WHATSAPP_CODES['10'] . $marker;
        }

        if ($httpStatus === 401 || str_contains($lower, 'session has expired') || str_contains($lower, 'invalid oauth')) {
            return self::WHATSAPP_CODES['190'] . $marker;
        }
        if ($httpStatus === 403) {
            return self::WHATSAPP_CODES['10'] . $marker;
        }
        if ($httpStatus === 429) {
            return self::WHATSAPP_CODES['4'] . $marker;
        }
        if ($code !== '') {
            return self::whatsAppFallback() . $marker;
        }

        // No code: only clear phrases are mapped.
        if (str_contains($lower, 'rate limit') || str_contains($lower, 'too many')) {
            return self::WHATSAPP_CODES['4'];
        }
        if (str_contains($lower, 'permission')) {
            return self::WHATSAPP_CODES['10'];
        }
        if (str_contains($lower, 'template name does not exist') || str_contains($lower, 'template not found')) {
            return self::WHATSAPP_CODES['132001'];
        }
        if (str_contains($lower, 'not approved') || str_contains($lower, 'template is paused')) {
            return 'Selected WhatsApp template is not approved for this WhatsApp Business Account.';
        }
        if (str_contains($lower, 'number of parameters does not match') || str_contains($lower, 'required components')) {
            return self::WHATSAPP_CODES['132000'];
        }
        if (str_contains($lower, 'unsupported get request')) {
            return self::WHATSAPP_CODES['33'];
        }

        return self::looksRaw($raw) ? self::whatsAppFallback() : $raw;
    }

    /**
     * Facebook Page, Messenger and Instagram wording.
     * Also reads the "Meta Page API 400: text [code]/subcode" text of MetaPageMessagingAPI.
     */
    public static function humanizePage(string $raw, ?int $httpStatus = null, mixed $errorCode = null, mixed $subcode = null): string
    {
        $lower = strtolower($raw);
        $code  = self::cleanCode($errorCode);
        $sub   = self::cleanCode($subcode);
        if ($code === '' && preg_match('/\[(\d{1,7})\](?:\/(\d{1,8}))?\s*$/', $raw, $m) === 1) {
            $code = $m[1];
            $sub  = $sub !== '' ? $sub : ($m[2] ?? '');
        } elseif ($code === '' && preg_match('/\(#(\d{1,7})\)/', $raw, $m) === 1) {
            $code = $m[1];
        }
        if ($httpStatus === null && preg_match('/^Meta Page API (?:HTTP )?(\d{3})\b/', $raw, $m) === 1) {
            $httpStatus = (int) $m[1];
        }

        if (isset(self::PAGE_SUBCODES[$sub])) {
            return self::PAGE_SUBCODES[$sub];
        }
        if (isset(self::PAGE_CODES[$code])) {
            return self::PAGE_CODES[$code];
        }
        if ($code !== '' && (int) $code >= 200 && (int) $code <= 299) {
            return self::PAGE_CODES['10'];
        }
        if ($httpStatus === 401 || str_contains($lower, 'session has expired') || str_contains($lower, 'invalid oauth')) {
            return self::PAGE_CODES['190'];
        }
        if ($httpStatus === 403) {
            return self::PAGE_CODES['10'];
        }
        if ($httpStatus === 429) {
            return self::PAGE_CODES['4'];
        }
        if ($httpStatus !== null && $httpStatus >= 500) {
            return self::PAGE_CODES['2'];
        }

        return $code !== '' || $httpStatus !== null || self::looksRaw($raw)
            ? 'Facebook / Instagram could not complete this request. Please try again.'
            : $raw;
    }

    /**
     * Plain text of a failed send for the inbox and the API. The caller logs the exception itself.
     * The app's own messages (wallet balance, missing settings) stay readable; provider and database text never goes out.
     */
    public static function forUser(Throwable $e, string $channel = 'whatsapp'): string
    {
        if ($e instanceof DatabaseException || ! ($e instanceof RuntimeException || $e instanceof InvalidArgumentException)) {
            return 'The message could not be sent. Please try again.';
        }

        $raw = trim($e->getMessage());
        if (in_array($channel, ['instagram', 'messenger'], true)) {
            return self::humanizePage($raw);
        }

        $text = trim((string) preg_replace('/\s*\[Meta #\d{1,7}\]/', '', self::humanize($raw, (int) $e->getCode() ?: null)));

        return preg_match('/^(External WhatsApp API|Meta WhatsApp API) (error|request failed)/', $text) === 1
            ? self::whatsAppFallback()
            : $text;
    }

    private static function whatsAppFallback(): string
    {
        return 'WhatsApp could not complete this request. Please try again, or check the WhatsApp settings.';
    }

    private static function cleanCode(mixed $code): string
    {
        $code = is_scalar($code) ? trim((string) $code) : '';

        return $code === '0' ? '' : $code;
    }

    /** Provider text (Graph, cURL, HTML or JSON bodies) as opposed to a sentence written by this app. */
    private static function looksRaw(string $raw): bool
    {
        return trim($raw) === ''
            || preg_match('/\(#\d+\)|graph api|graph\.facebook|oauth|fbtrace|curl|unknown error|unsupported (get|post|delete) request|invalid parameter|^param |Meta (Page|WhatsApp) (API|Messaging)( API)? (\d|HTTP|error|request failed)|SQLSTATE|<html|<!doctype|^\s*\{"/i', $raw) === 1;
    }

    /**
     * @param array<string, mixed> $decoded
     * @return array{message: string, code: ?string, subcode: ?string, type: ?string}
     */
    public static function parseDecoded(array $decoded): array
    {
        $error = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];

        return [
            'message' => (string) ($error['message'] ?? $decoded['message'] ?? ''),
            'code'    => isset($error['code']) ? (string) $error['code'] : null,
            'subcode' => isset($error['error_subcode']) ? (string) $error['error_subcode'] : null,
            'type'    => isset($error['type']) ? (string) $error['type'] : null,
        ];
    }
}

<?php

namespace Shirahcan\CommsClient;

/**
 * Verifies a callback from comms-service: headers `X-Comms-Signature` (base64) and
 * `X-Comms-Timestamp`, base64 HMAC-SHA256 over `"{timestamp}.{rawBody}"` with the base64-decoded
 * callback secret. The service signs every attempt afresh, so the window can be short.
 */
final class WebhookSignature
{
    /** A callback older (or newer) than this is refused as a replay. */
    public const TOLERANCE_SECONDS = 300;

    public static function verify(string $rawBody, ?string $signature, ?string $timestamp, string $base64Secret, ?int $now = null): bool
    {
        if ($signature === null || $signature === '' || $timestamp === null || ! ctype_digit($timestamp) || $base64Secret === '') {
            return false;
        }

        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $secret = base64_decode($base64Secret, true);
        if ($secret === false || $secret === '') {
            return false;
        }

        return hash_equals(self::sign($rawBody, $timestamp, $base64Secret), $signature);
    }

    public static function sign(string $rawBody, string $timestamp, string $base64Secret): string
    {
        return base64_encode(hash_hmac('sha256', $timestamp.'.'.$rawBody, (string) base64_decode($base64Secret, true), true));
    }
}

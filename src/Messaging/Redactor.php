<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Messaging;

/**
 * Takes secrets and phone numbers out of a text before it goes to a log, an
 * exception message or a table: the configured secrets (tokens, app
 * secrets), anything that looks like a bearer token or an access_token
 * parameter, and every phone-like number.
 */
final class Redactor {

    /**
     * What replaces a secret.
     */
    const SECRET = '[redacted]';

    /**
     * What replaces a phone number.
     */
    const PHONE = '***';

    /**
     * A text without secrets or phone numbers.
     *
     * @param string $text Text (a provider's error, a response body…).
     * @param array<int,string|null> $secrets Values that must never appear (shorter than 8 characters are ignored).
     * @param int $maxLength Longest result.
     * @return string Clean text.
     */
    public static function scrub(string $text, array $secrets = [], int $maxLength = 500): string {
        foreach ($secrets as $secret) {
            $secret = (string)$secret;
            if (strlen($secret) >= 8) {
                $text = str_replace($secret, self::SECRET, $text);
            }
        }
        $text = (string)preg_replace('/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer ' . self::SECRET, $text);
        $text = (string)preg_replace('/(access_token=)[^&\s"]+/i', '$1' . self::SECRET, $text);
        $text = (string)preg_replace('/\+?\d[\d ]{7,}\d/', self::PHONE, $text);

        return mb_substr($text, 0, $maxLength);
    }

}

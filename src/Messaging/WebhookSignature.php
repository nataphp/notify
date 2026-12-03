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
 * HMAC-SHA256 signatures of a webhook body, in the "sha256={hex}" form of
 * Meta's X-Hub-Signature-256 header (and of most providers that sign).
 *
 * Verified over the raw body as received (never a re-encoded one), in
 * constant time. Without a secret nothing verifies: a webhook is refused
 * rather than trusted.
 */
final class WebhookSignature {

    /**
     * Prefix of the header value.
     */
    const PREFIX = 'sha256=';

    /**
     * The signature of a body.
     *
     * @param string $rawBody Body, as sent.
     * @param string $secret Shared secret.
     * @return string "sha256={hex}".
     */
    public static function sign(string $rawBody, string $secret): string {
        return self::PREFIX . hash_hmac('sha256', $rawBody, $secret);
    }

    /**
     * Whether a signature header matches a body.
     *
     * @param string $rawBody Body, as received.
     * @param string|null $header Header value ("sha256={hex}").
     * @param string $secret Shared secret (empty: never verifies).
     * @return bool True when it matches.
     */
    public static function verify(string $rawBody, ?string $header, string $secret): bool {
        if ($secret === '' || $header === null) {
            return false;
        }
        $header = trim($header);
        if (strncasecmp($header, self::PREFIX, strlen(self::PREFIX)) !== 0) {
            return false;
        }
        $given = strtolower(substr($header, strlen(self::PREFIX)));
        if (!preg_match('/^[0-9a-f]{64}$/', $given)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $given);
    }

}

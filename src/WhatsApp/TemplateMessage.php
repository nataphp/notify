<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp;

use InvalidArgumentException;

/**
 * A WhatsApp template message: the approved template's name and language,
 * the body's parameters in order ({{1}}, {{2}}…), for each URL button
 * with a variable, the suffix of its URL, and for each quick reply button
 * the payload that comes back in the webhook when it is tapped (by button
 * index, 0 = the first button of the template).
 *
 * The parameters are cleaned as WhatsApp requires (no new lines or tabs,
 * no more than four spaces in a row), so a value typed by a user never makes
 * the provider refuse the message.
 */
final class TemplateMessage {

    /**
     * Longest quick reply payload accepted (the API takes up to 128 bytes).
     */
    const QUICK_REPLY_PAYLOAD_MAX = 128;

    /**
     * The body's parameters, cleaned.
     *
     * @var array<int,string>
     */
    public readonly array $bodyParameters;

    /**
     * The URL buttons' suffixes, cleaned, by button index.
     *
     * @var array<int,string>
     */
    public readonly array $buttonUrlSuffixes;

    /**
     * The quick reply buttons' payloads, by button index.
     *
     * @var array<int,string>
     */
    public readonly array $quickReplyPayloads;

    /**
     * Constructor.
     *
     * @param string $to Recipient, E.164 ("+351…") or digits.
     * @param string $template Template name, as approved (e.g. "appointment_reminder").
     * @param string $language Template language code, as approved (e.g. "pt_PT").
     * @param array<int,string> $bodyParameters The body's parameters, in order.
     * @param array<int,string> $buttonUrlSuffixes For each URL button with a variable, its suffix, by button index (0 = first button).
     * @param string|null $reference The app's reference of the message (for logs and the fake; never sent).
     * @param array<int,string> $quickReplyPayloads For each quick reply button, the payload the webhook gives back when it is tapped, by button index (at most QUICK_REPLY_PAYLOAD_MAX characters).
     */
    public function __construct(
        public readonly string $to,
        public readonly string $template,
        public readonly string $language,
        array $bodyParameters = [],
        array $buttonUrlSuffixes = [],
        public readonly ?string $reference = null,
        array $quickReplyPayloads = [],
    ) {
        $this->bodyParameters = array_values(array_map([self::class, 'cleanParameter'], $bodyParameters));
        $cleanSuffixes = [];
        foreach ($buttonUrlSuffixes as $index => $suffix) {
            $cleanSuffixes[(int)$index] = self::cleanParameter((string)$suffix);
        }
        $this->buttonUrlSuffixes = $cleanSuffixes;
        $payloads = [];
        foreach ($quickReplyPayloads as $index => $payload) {
            $payload = trim((string)$payload);
            if ($payload === '' || strlen($payload) > self::QUICK_REPLY_PAYLOAD_MAX) {
                throw new InvalidArgumentException('A quick reply payload must have 1 to ' . self::QUICK_REPLY_PAYLOAD_MAX . ' characters.');
            }
            $payloads[(int)$index] = $payload;
        }
        $this->quickReplyPayloads = $payloads;
    }

    /**
     * A parameter as WhatsApp accepts it: one line, no tabs, at most four spaces in a row.
     *
     * @param mixed $value Value.
     * @return string Clean value.
     */
    public static function cleanParameter($value): string {
        $text = (string)preg_replace('/[\r\n\t]+/u', ' ', (string)$value);
        $text = (string)preg_replace('/ {2,}/', ' ', $text);

        return trim($text);
    }

}

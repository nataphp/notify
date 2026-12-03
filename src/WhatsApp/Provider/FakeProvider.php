<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp\Provider;

use DateTimeImmutable;
use Notify\Core\NonRetryableChannelException;
use Notify\Core\RetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Messaging\PhoneNumber;
use Notify\Messaging\WebhookSignature;
use Notify\WhatsApp\SendResult;
use Notify\WhatsApp\TemplateMessage;
use Notify\WhatsApp\WebhookBatch;
use Notify\WhatsApp\WhatsAppProviderInterface;

/**
 * A WhatsApp provider that sends nothing, for development and tests.
 *
 * Every accepted message is kept in sent() (shared by every instance, so a
 * test sees what the app sent through its own instance; reset() empties it)
 * and, with `logFile`, written to that file. It speaks Meta's webhook format
 * (the same MetaWebhookParser), so statusWebhook() and inboundWebhook()
 * give a signed body a test can post to the app's webhook.
 *
 * Settings (`Notify.whatsapp.providers.fake`):
 * - appSecret, verifyToken: as Meta's (defaults "fake-app-secret", "fake-verify-token");
 * - phoneNumberId: the fake business number (default "fake-phone-number-id");
 * - failures: number => DeliveryError, a send to it is refused with that reason
 *   (retryable for RATE_LIMITED and TEMPORARY);
 * - logFile: where to write what was sent (default: nowhere).
 */
class FakeProvider implements WhatsAppProviderInterface {

    /**
     * Default secrets and number, so a development setup needs none.
     */
    const APP_SECRET = 'fake-app-secret';
    const VERIFY_TOKEN = 'fake-verify-token';
    const PHONE_NUMBER_ID = 'fake-phone-number-id';

    /**
     * What was sent, oldest first.
     *
     * @var array<int,array<string,mixed>>
     */
    protected static array $outbox = [];

    /**
     * Refusals set by fail() (number digits => reason), on top of the configured ones.
     *
     * @var array<string,string>
     */
    protected static array $failures = [];

    /**
     * Constructor.
     *
     * @param array<string,mixed> $config Settings (see the class docblock).
     * @param mixed $http Unused (same constructor as the real providers).
     */
    public function __construct(
        protected readonly array $config = [],
        $http = null,
    ) {}

    /**
     * @inheritDoc
     */
    public function name(): string {
        return 'fake';
    }

    /**
     * Forget what was sent and the failures set by fail().
     *
     * @return void
     */
    public static function reset(): void {
        self::$outbox = [];
        self::$failures = [];
    }

    /**
     * What was sent, oldest first: type (template or text), to (E.164),
     * template, language, body, buttons, text, replyTo, reference, messageId.
     *
     * @return array<int,array<string,mixed>> Messages.
     */
    public static function sent(): array {
        return self::$outbox;
    }

    /**
     * Refuse the next sends to a number with a reason.
     *
     * @param string $number Number (E.164 or digits).
     * @param string $reason A DeliveryError.
     * @return void
     */
    public static function fail(string $number, string $reason): void {
        self::$failures[PhoneNumber::digits($number)] = $reason;
    }

    /**
     * @inheritDoc
     */
    public function sendTemplate(TemplateMessage $message): SendResult {
        return $this->_accept([
            'type' => 'template',
            'to' => PhoneNumber::e164($message->to),
            'template' => $message->template,
            'language' => $message->language,
            'body' => $message->bodyParameters,
            'buttons' => $message->buttonUrlSuffixes,
            'quickReplies' => $message->quickReplyPayloads,
            'reference' => $message->reference,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function sendText(string $to, string $text, ?string $replyTo = null): SendResult {
        return $this->_accept([
            'type' => 'text',
            'to' => PhoneNumber::e164($to),
            'text' => $text,
            'replyTo' => $replyTo,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function parseWebhook(string $rawBody, ?string $signature): WebhookBatch {
        return (new MetaWebhookParser($this->_appSecret(), $this->_phoneNumberId()))->parse($rawBody, $signature);
    }

    /**
     * @inheritDoc
     */
    public function verifyChallenge(array $query): ?string {
        return (new MetaCloudProvider(['verifyToken' => (string)($this->config['verifyToken'] ?? self::VERIFY_TOKEN)]))->verifyChallenge($query);
    }

    /**
     * A signed webhook with the status of a message, in Meta's format.
     *
     * @param string $messageId The message's id (from SendResult).
     * @param string $status sent, delivered, read or failed.
     * @param string $recipient Recipient (E.164 or digits).
     * @param int|null $errorCode Meta's error code of a failure (e.g. 131026, not on WhatsApp).
     * @param int|null $timestamp Unix time (default: now).
     * @return array{body: string, signature: string} Raw body and its X-Hub-Signature-256.
     */
    public function statusWebhook(string $messageId, string $status, string $recipient, ?int $errorCode = null, ?int $timestamp = null): array {
        $entry = [
            'id' => $messageId,
            'status' => $status,
            'timestamp' => (string)($timestamp ?? time()),
            'recipient_id' => PhoneNumber::digits($recipient),
            'pricing' => ['billable' => true, 'pricing_model' => 'PMP', 'category' => 'utility', 'type' => 'regular'],
        ];
        if ($errorCode !== null) {
            $entry['errors'] = [['code' => $errorCode, 'title' => 'Fake failure', 'error_data' => ['details' => 'Fake failure ' . $errorCode]]];
        }

        return $this->_webhook(['statuses' => [$entry]]);
    }

    /**
     * A signed webhook with a message someone wrote, in Meta's format.
     *
     * @param string $from Sender (E.164 or digits).
     * @param string $text What they wrote.
     * @param string|null $contextMessageId Our message they reply to.
     * @param int|null $timestamp Unix time (default: now).
     * @return array{body: string, signature: string} Raw body and its X-Hub-Signature-256.
     */
    public function inboundWebhook(string $from, string $text = 'Olá', ?string $contextMessageId = null, ?int $timestamp = null): array {
        $message = [
            'from' => PhoneNumber::digits($from),
            'id' => 'wamid.fake-in-' . bin2hex(random_bytes(6)),
            'timestamp' => (string)($timestamp ?? time()),
            'type' => 'text',
            'text' => ['body' => $text],
        ];
        if ($contextMessageId !== null) {
            $message['context'] = ['from' => '0', 'id' => $contextMessageId];
        }

        return $this->_webhook([
            'contacts' => [['profile' => ['name' => 'Fake'], 'wa_id' => PhoneNumber::digits($from)]],
            'messages' => [$message],
        ]);
    }

    /**
     * A signed webhook of someone tapping a template's quick reply button, as Meta sends it.
     *
     * @param string $from Who tapped it (E.164 or digits).
     * @param string $payload The button's payload.
     * @param string $text The button's label.
     * @param string|null $contextMessageId The id of the template message the button belongs to.
     * @param int|null $timestamp Unix time (default: now).
     * @return array{body: string, signature: string} Raw body and its X-Hub-Signature-256 header.
     */
    public function buttonWebhook(string $from, string $payload, string $text, ?string $contextMessageId = null, ?int $timestamp = null): array {
        $message = [
            'from' => PhoneNumber::digits($from),
            'id' => 'wamid.fake-in-' . bin2hex(random_bytes(6)),
            'timestamp' => (string)($timestamp ?? time()),
            'type' => 'button',
            'button' => ['payload' => $payload, 'text' => $text],
        ];
        if ($contextMessageId !== null) {
            $message['context'] = ['from' => '0', 'id' => $contextMessageId];
        }

        return $this->_webhook([
            'contacts' => [['profile' => ['name' => 'Fake'], 'wa_id' => PhoneNumber::digits($from)]],
            'messages' => [$message],
        ]);
    }

    /**
     * Keep an accepted message, or refuse it.
     *
     * @param array<string,mixed> $record What was sent.
     * @return \Notify\WhatsApp\SendResult Accepted message.
     * @throws \Notify\Core\RetryableChannelException For a failure set as RATE_LIMITED or TEMPORARY.
     * @throws \Notify\Core\NonRetryableChannelException For any other failure set.
     */
    protected function _accept(array $record): SendResult {
        $digits = PhoneNumber::digits((string)$record['to']);
        $failures = self::$failures + array_combine(
            array_map(fn($number) => PhoneNumber::digits((string)$number), array_keys((array)($this->config['failures'] ?? []))),
            array_values((array)($this->config['failures'] ?? []))
        );
        if (isset($failures[$digits])) {
            $reason = (string)$failures[$digits];
            $text = 'fake: refused (' . $reason . ').';
            throw DeliveryError::isRetryable($reason)
                ? new RetryableChannelException($text, 'whatsapp', $reason)
                : new NonRetryableChannelException($text, 'whatsapp', $reason);
        }
        $record['messageId'] = 'wamid.fake-' . bin2hex(random_bytes(8));
        self::$outbox[] = $record;
        $logFile = (string)($this->config['logFile'] ?? '');
        if ($logFile !== '') {
            $line = sprintf("==== %s ====\n%s\n\n", (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'), json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            if (file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX) === false) {
                throw new RetryableChannelException('fake: could not write the log file.', 'whatsapp', DeliveryError::TEMPORARY);
            }
        }

        return new SendResult((string)$record['messageId'], $digits, 'accepted');
    }

    /**
     * A signed webhook body around one change value.
     *
     * @param array<string,mixed> $value Change value (statuses or messages).
     * @return array{body: string, signature: string} Raw body and its signature.
     */
    protected function _webhook(array $value): array {
        $body = (string)json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'fake-waba-id',
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '000', 'phone_number_id' => $this->_phoneNumberId()]] + $value,
                ]],
            ]],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return ['body' => $body, 'signature' => WebhookSignature::sign($body, $this->_appSecret())];
    }

    /**
     * The app secret that signs the fake webhooks.
     *
     * @return string Secret.
     */
    protected function _appSecret(): string {
        $secret = (string)($this->config['appSecret'] ?? '');

        return $secret === '' ? self::APP_SECRET : $secret;
    }

    /**
     * The fake business number's id.
     *
     * @return string Id.
     */
    protected function _phoneNumberId(): string {
        $numberId = (string)($this->config['phoneNumberId'] ?? '');

        return $numberId === '' ? self::PHONE_NUMBER_ID : $numberId;
    }

}

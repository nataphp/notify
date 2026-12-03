<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp\Provider;

use Notify\Core\NonRetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Messaging\PhoneNumber;
use Notify\WhatsApp\SendResult;
use Notify\WhatsApp\TemplateMessage;
use Notify\WhatsApp\WebhookBatch;
use Notify\WhatsApp\WhatsAppProviderInterface;

/**
 * Wraps a provider so it only sends to an allowed list of numbers
 * (`Notify.whatsapp.allowedRecipients`), for development and staging:
 * a real provider there never reaches a real customer. With
 * `restrictRecipients` on and an empty list, nothing is sent at all (it
 * fails closed). A refused send is a NonRetryableChannelException with
 * DeliveryError::NOT_ALLOWED, without the number in its message.
 * Webhooks pass through unchanged.
 */
final class GuardedProvider implements WhatsAppProviderInterface {

    /**
     * Allowed numbers, as digits.
     *
     * @var array<int,string>
     */
    private readonly array $allowed;

    /**
     * Constructor.
     *
     * @param \Notify\WhatsApp\WhatsAppProviderInterface $inner The provider that sends.
     * @param array<int,string> $allowedRecipients Allowed numbers (E.164 or digits).
     */
    public function __construct(
        private readonly WhatsAppProviderInterface $inner,
        array $allowedRecipients,
    ) {
        $this->allowed = array_values(array_filter(array_map(fn($number) => PhoneNumber::digits((string)$number), $allowedRecipients)));
    }

    /**
     * The provider that sends.
     *
     * @return \Notify\WhatsApp\WhatsAppProviderInterface Provider.
     */
    public function inner(): WhatsAppProviderInterface {
        return $this->inner;
    }

    /**
     * Whether a number may receive.
     *
     * @param string $number Number (E.164 or digits).
     * @return bool True when it is in the list.
     */
    public function allows(string $number): bool {
        return in_array(PhoneNumber::digits($number), $this->allowed, true);
    }

    /**
     * @inheritDoc
     */
    public function name(): string {
        return $this->inner->name();
    }

    /**
     * @inheritDoc
     */
    public function sendTemplate(TemplateMessage $message): SendResult {
        $this->_check($message->to);

        return $this->inner->sendTemplate($message);
    }

    /**
     * @inheritDoc
     */
    public function sendText(string $to, string $text, ?string $replyTo = null): SendResult {
        $this->_check($to);

        return $this->inner->sendText($to, $text, $replyTo);
    }

    /**
     * @inheritDoc
     */
    public function parseWebhook(string $rawBody, ?string $signature): WebhookBatch {
        return $this->inner->parseWebhook($rawBody, $signature);
    }

    /**
     * @inheritDoc
     */
    public function verifyChallenge(array $query): ?string {
        return $this->inner->verifyChallenge($query);
    }

    /**
     * Refuse a number that is not allowed.
     *
     * @param string $number Number.
     * @return void
     * @throws \Notify\Core\NonRetryableChannelException When it is not in the list.
     */
    private function _check(string $number): void {
        if (!$this->allows($number)) {
            throw new NonRetryableChannelException('Recipient is not in the allowed list (Notify.whatsapp.allowedRecipients).', 'whatsapp', DeliveryError::NOT_ALLOWED);
        }
    }

}

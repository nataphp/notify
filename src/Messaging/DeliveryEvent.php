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
 * A provider's report on one message it sent (a webhook, a delivery report),
 * normalized: the provider's message id, the DeliveryStatus and, for a
 * failure, the DeliveryError with the provider's own code. Never the text.
 */
final class DeliveryEvent {

    /**
     * Constructor.
     *
     * @param string $providerMessageId The provider's id of the message (as returned when it was sent).
     * @param string $status A DeliveryStatus.
     * @param int|null $occurredAt Unix time of the step, when the provider gives it.
     * @param string|null $recipient The recipient in E.164 ("+351…"), when the provider gives it.
     * @param string|null $error A DeliveryError, for a failure.
     * @param string|null $errorCode The provider's own error code.
     * @param string|null $errorDetail The provider's explanation, without secrets or phone numbers (Redactor).
     * @param string|null $pricingCategory The provider's billing category (WhatsApp: utility, marketing, authentication, service).
     * @param bool|null $billable Whether the provider bills it, when it says.
     */
    public function __construct(
        public readonly string $providerMessageId,
        public readonly string $status,
        public readonly ?int $occurredAt = null,
        public readonly ?string $recipient = null,
        public readonly ?string $error = null,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorDetail = null,
        public readonly ?string $pricingCategory = null,
        public readonly ?bool $billable = null,
    ) {}

}

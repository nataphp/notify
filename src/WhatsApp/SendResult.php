<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp;

/**
 * What the provider answered to an accepted message. Accepted is not
 * delivered: the delivery comes later, in a webhook (DeliveryEvent). A
 * refused message is an exception (Notify\Core\RetryableChannelException or
 * NonRetryableChannelException, channel "whatsapp", reason a
 * Notify\Messaging\DeliveryError), never a result.
 */
final class SendResult {

    /**
     * Constructor.
     *
     * @param string $messageId The provider's message id (WhatsApp: "wamid…"), the key of its webhooks.
     * @param string|null $recipientId The provider's id of the recipient (WhatsApp: wa_id, digits).
     * @param string|null $status The provider's own word for it (e.g. "accepted").
     */
    public function __construct(
        public readonly string $messageId,
        public readonly ?string $recipientId = null,
        public readonly ?string $status = null,
    ) {}

}

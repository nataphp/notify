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
 * What one webhook call carried: the reports on our messages and the
 * messages people wrote (one call may carry several of each).
 */
final class WebhookBatch {

    /**
     * Constructor.
     *
     * @param array<int,\Notify\Messaging\DeliveryEvent> $events Reports on messages we sent.
     * @param array<int,\Notify\WhatsApp\InboundMessage> $messages Messages received.
     */
    public function __construct(
        public readonly array $events = [],
        public readonly array $messages = [],
    ) {}

    /**
     * Whether it carried nothing we use.
     *
     * @return bool True when empty.
     */
    public function isEmpty(): bool {
        return $this->events === [] && $this->messages === [];
    }

}

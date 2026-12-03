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
 * A WhatsApp provider (Meta's Cloud API, the fake).
 *
 * It only speaks the provider's API and normalizes what comes back: the
 * failures as Notify\Messaging\DeliveryError reasons of the channel
 * exceptions (channel "whatsapp"), the webhooks as DeliveryEvent and
 * InboundMessage. It knows nothing of the app: it gets numbers, templates,
 * parameters and texts. Secrets never appear in its exception messages.
 *
 * Providers are created by ProviderRegistry from `Notify.whatsapp`.
 */
interface WhatsAppProviderInterface {

    /**
     * Provider name, as used in `Notify.whatsapp.provider`.
     *
     * @return string e.g. "meta".
     */
    public function name(): string;

    /**
     * Send a template message (what a business may send at any time).
     *
     * @param \Notify\WhatsApp\TemplateMessage $message Message.
     * @return \Notify\WhatsApp\SendResult What the provider accepted.
     * @throws \Notify\Core\RetryableChannelException When it may work later (rate limit, temporary failure).
     * @throws \Notify\Core\NonRetryableChannelException When it never will (credentials, template, recipient).
     */
    public function sendTemplate(TemplateMessage $message): SendResult;

    /**
     * Send a free-form text (only within the window that opens when the
     * recipient writes, 24 h on WhatsApp).
     *
     * @param string $to Recipient, E.164 or digits.
     * @param string $text Text.
     * @param string|null $replyTo The id of the received message it answers, to show it as a reply.
     * @return \Notify\WhatsApp\SendResult What the provider accepted.
     * @throws \Notify\Core\RetryableChannelException When it may work later.
     * @throws \Notify\Core\NonRetryableChannelException When it never will (e.g. DeliveryError::WINDOW_CLOSED).
     */
    public function sendText(string $to, string $text, ?string $replyTo = null): SendResult;

    /**
     * Read a webhook call, after checking its signature.
     *
     * @param string $rawBody Body, exactly as received.
     * @param string|null $signature The signature header (Meta: X-Hub-Signature-256).
     * @return \Notify\WhatsApp\WebhookBatch Reports and received messages (only those of our number).
     * @throws \Notify\WhatsApp\InvalidSignatureException When the signature is missing or does not match.
     */
    public function parseWebhook(string $rawBody, ?string $signature): WebhookBatch;

    /**
     * Answer the provider's check of the webhook URL (Meta: GET with
     * hub.mode, hub.verify_token and hub.challenge).
     *
     * @param array<string,mixed> $query The request's query.
     * @return string|null The challenge to echo, or null when it is not a valid check.
     */
    public function verifyChallenge(array $query): ?string;

}

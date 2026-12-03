<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp\Provider;

use Notify\Messaging\DeliveryEvent;
use Notify\Messaging\DeliveryStatus;
use Notify\Messaging\PhoneNumber;
use Notify\Messaging\Redactor;
use Notify\Messaging\WebhookSignature;
use Notify\WhatsApp\InboundMessage;
use Notify\WhatsApp\InvalidSignatureException;
use Notify\WhatsApp\WebhookBatch;

/**
 * Reads the webhooks of Meta's WhatsApp Cloud API (object
 * "whatsapp_business_account", field "messages"):
 * - `statuses` (sent, delivered, read, failed) become DeliveryEvent, with
 *   the error of a failure as a DeliveryError and the pricing category;
 * - `messages` become InboundMessage, without their text or media.
 *
 * The signature (X-Hub-Signature-256, HMAC-SHA256 of the raw body with the
 * app secret) is checked first; without an app secret nothing is accepted.
 * Only the changes of our business number (`phoneNumberId`, when set) are
 * read: an app subscribed to several numbers never mixes them. Unknown
 * statuses, fields and objects are ignored.
 *
 * @see https://developers.facebook.com/docs/whatsapp/cloud-api/webhooks/components
 */
final class MetaWebhookParser {

    /**
     * Constructor.
     *
     * @param string $appSecret The Meta app's secret (signs the webhooks).
     * @param string|null $phoneNumberId Our business number's id (null: every number).
     */
    public function __construct(
        private readonly string $appSecret,
        private readonly ?string $phoneNumberId = null,
    ) {}

    /**
     * Read a webhook call.
     *
     * @param string $rawBody Body, exactly as received.
     * @param string|null $signature X-Hub-Signature-256 header.
     * @return \Notify\WhatsApp\WebhookBatch Reports and received messages.
     * @throws \Notify\WhatsApp\InvalidSignatureException When the signature is missing or does not match.
     */
    public function parse(string $rawBody, ?string $signature): WebhookBatch {
        if ($this->appSecret === '') {
            throw new InvalidSignatureException('WhatsApp webhook refused: no app secret configured.');
        }
        if (!WebhookSignature::verify($rawBody, $signature, $this->appSecret)) {
            throw new InvalidSignatureException('WhatsApp webhook refused: invalid signature.');
        }
        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || ($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return new WebhookBatch();
        }

        $events = [];
        $messages = [];
        foreach ((array)($payload['entry'] ?? []) as $entry) {
            foreach ((array)($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) !== 'messages' || !is_array($change['value'] ?? null)) {
                    continue;
                }
                $value = $change['value'];
                $numberId = isset($value['metadata']['phone_number_id']) ? (string)$value['metadata']['phone_number_id'] : null;
                if ($this->phoneNumberId !== null && $this->phoneNumberId !== '' && $numberId !== $this->phoneNumberId) {
                    continue;
                }
                foreach ((array)($value['statuses'] ?? []) as $status) {
                    $event = $this->_event((array)$status);
                    if ($event !== null) {
                        $events[] = $event;
                    }
                }
                foreach ((array)($value['messages'] ?? []) as $message) {
                    $inbound = $this->_inbound((array)$message, $numberId);
                    if ($inbound !== null) {
                        $messages[] = $inbound;
                    }
                }
            }
        }

        return new WebhookBatch($events, $messages);
    }

    /**
     * One status as a DeliveryEvent.
     *
     * @param array<string,mixed> $status Status object.
     * @return \Notify\Messaging\DeliveryEvent|null Event, or null for an unknown status or one without an id.
     */
    private function _event(array $status): ?DeliveryEvent {
        $messageId = (string)($status['id'] ?? '');
        $state = strtolower((string)($status['status'] ?? ''));
        if ($messageId === '' || !DeliveryStatus::isValid($state)) {
            return null;
        }
        $error = null;
        $errorCode = null;
        $errorDetail = null;
        if ($state === DeliveryStatus::FAILED) {
            $first = (array)(((array)($status['errors'] ?? []))[0] ?? []);
            $errorCode = isset($first['code']) ? (string)$first['code'] : null;
            $error = MetaErrors::reason($errorCode);
            $detail = trim((string)($first['title'] ?? '') . ': ' . (string)($first['error_data']['details'] ?? ($first['message'] ?? '')), ': ');
            $errorDetail = $detail === '' ? null : Redactor::scrub($detail, [$this->appSecret], 255);
        }
        $pricing = (array)($status['pricing'] ?? []);
        $recipient = isset($status['recipient_id']) ? PhoneNumber::e164((string)$status['recipient_id']) : null;

        return new DeliveryEvent(
            $messageId,
            $state,
            isset($status['timestamp']) ? (int)$status['timestamp'] : null,
            $recipient === '' ? null : $recipient,
            $error,
            $errorCode,
            $errorDetail,
            isset($pricing['category']) ? (string)$pricing['category'] : null,
            array_key_exists('billable', $pricing) ? (bool)$pricing['billable'] : null,
        );
    }

    /**
     * One received message as an InboundMessage, without its content.
     *
     * @param array<string,mixed> $message Message object.
     * @param string|null $numberId Business number that received it.
     * @return \Notify\WhatsApp\InboundMessage|null Message, or null without an id or a sender.
     */
    private function _inbound(array $message, ?string $numberId): ?InboundMessage {
        $messageId = (string)($message['id'] ?? '');
        $from = PhoneNumber::e164((string)($message['from'] ?? ''));
        if ($messageId === '' || $from === '') {
            return null;
        }
        $type = (string)($message['type'] ?? 'unknown');
        $payload = null;
        $label = null;
        if ($type === 'button') {
            // A template's quick reply button.
            $payload = isset($message['button']['payload']) ? (string)$message['button']['payload'] : null;
            $label = isset($message['button']['text']) ? (string)$message['button']['text'] : null;
        } elseif ($type === 'interactive' && ($message['interactive']['type'] ?? null) === 'button_reply') {
            // A reply button of an interactive message.
            $payload = isset($message['interactive']['button_reply']['id']) ? (string)$message['interactive']['button_reply']['id'] : null;
            $label = isset($message['interactive']['button_reply']['title']) ? (string)$message['interactive']['button_reply']['title'] : null;
        }

        return new InboundMessage(
            $messageId,
            $from,
            $type,
            isset($message['timestamp']) ? (int)$message['timestamp'] : null,
            isset($message['context']['id']) ? (string)$message['context']['id'] : null,
            $numberId,
            $payload,
            $label,
            $type === 'text' && isset($message['text']['body']) ? (string)$message['text']['body'] : null,
        );
    }

}

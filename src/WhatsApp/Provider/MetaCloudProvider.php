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
use Notify\Core\RetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Messaging\PhoneNumber;
use Notify\Messaging\Redactor;
use Notify\Sms\Http\HttpResponse;
use Notify\Sms\Http\HttpTransportInterface;
use Notify\Sms\Http\NataHttpTransport;
use Notify\WhatsApp\SendResult;
use Notify\WhatsApp\TemplateMessage;
use Notify\WhatsApp\WebhookBatch;
use Notify\WhatsApp\WhatsAppProviderInterface;

/**
 * Meta's WhatsApp Cloud API, directly (no intermediary).
 *
 * POST {baseUrl}/{graphVersion}/{phoneNumberId}/messages with
 * "Authorization: Bearer {token}" and JSON. Settings
 * (`Notify.whatsapp.providers.meta`):
 * - token: a system user's access token (or the temporary one of the test number);
 * - phoneNumberId: the business number's id;
 * - wabaId: the WhatsApp Business Account's id (for the app's records);
 * - appSecret: the Meta app's secret, which signs the webhooks;
 * - verifyToken: what Meta sends back when it checks the webhook URL;
 * - graphVersion: the Graph API version (e.g. "v25.0"), required;
 * - baseUrl (default https://graph.facebook.com), timeout (seconds, 15).
 *
 * The token goes only in the header, never in a URL, and is taken out of
 * every exception message (Redactor), as are the app secret and phone numbers.
 */
class MetaCloudProvider implements WhatsAppProviderInterface {

    /**
     * Default API host.
     */
    const BASE_URL = 'https://graph.facebook.com';

    /**
     * HTTP transport.
     *
     * @var \Notify\Sms\Http\HttpTransportInterface
     */
    protected HttpTransportInterface $http;

    /**
     * Constructor.
     *
     * @param array<string,mixed> $config Settings (see the class docblock).
     * @param \Notify\Sms\Http\HttpTransportInterface|null $http HTTP transport (tests).
     */
    public function __construct(
        protected readonly array $config = [],
        ?HttpTransportInterface $http = null,
    ) {
        $this->http = $http ?? new NataHttpTransport((int)($config['timeout'] ?? 15));
    }

    /**
     * @inheritDoc
     */
    public function name(): string {
        return 'meta';
    }

    /**
     * @inheritDoc
     */
    public function sendTemplate(TemplateMessage $message): SendResult {
        $template = [
            'name' => $message->template,
            'language' => ['code' => $message->language],
        ];
        $components = [];
        if ($message->bodyParameters !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(fn(string $value) => ['type' => 'text', 'text' => $value], $message->bodyParameters),
            ];
        }
        foreach ($message->buttonUrlSuffixes as $index => $suffix) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => (string)$index,
                'parameters' => [['type' => 'text', 'text' => $suffix]],
            ];
        }
        foreach ($message->quickReplyPayloads as $index => $payload) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => (string)$index,
                'parameters' => [['type' => 'payload', 'payload' => $payload]],
            ];
        }
        if ($components !== []) {
            $template['components'] = $components;
        }

        return $this->_send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->_recipient($message->to),
            'type' => 'template',
            'template' => $template,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function sendText(string $to, string $text, ?string $replyTo = null): SendResult {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->_recipient($to),
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $text],
        ];
        if ($replyTo !== null && $replyTo !== '') {
            $payload['context'] = ['message_id' => $replyTo];
        }

        return $this->_send($payload);
    }

    /**
     * @inheritDoc
     */
    public function parseWebhook(string $rawBody, ?string $signature): WebhookBatch {
        $phoneNumberId = trim((string)($this->config['phoneNumberId'] ?? ''));

        return (new MetaWebhookParser((string)($this->config['appSecret'] ?? ''), $phoneNumberId === '' ? null : $phoneNumberId))->parse($rawBody, $signature);
    }

    /**
     * @inheritDoc
     */
    public function verifyChallenge(array $query): ?string {
        $expected = (string)($this->config['verifyToken'] ?? '');
        // PHP turns the dots of "hub.mode" into underscores in $_GET.
        $mode = (string)($query['hub_mode'] ?? ($query['hub.mode'] ?? ''));
        $token = (string)($query['hub_verify_token'] ?? ($query['hub.verify_token'] ?? ''));
        $challenge = (string)($query['hub_challenge'] ?? ($query['hub.challenge'] ?? ''));
        if ($expected === '' || $mode !== 'subscribe' || $challenge === '' || !hash_equals($expected, $token)) {
            return null;
        }

        return $challenge;
    }

    /**
     * POST a message and read the answer.
     *
     * @param array<string,mixed> $payload Message object.
     * @return \Notify\WhatsApp\SendResult Accepted message.
     * @throws \Notify\Core\RetryableChannelException When it may work later.
     * @throws \Notify\Core\NonRetryableChannelException When it never will.
     */
    protected function _send(array $payload): SendResult {
        $token = trim((string)($this->config['token'] ?? ''));
        $phoneNumberId = trim((string)($this->config['phoneNumberId'] ?? ''));
        $version = trim((string)($this->config['graphVersion'] ?? ''));
        if ($token === '' || $phoneNumberId === '' || $version === '') {
            throw new NonRetryableChannelException('meta: token, phoneNumberId and graphVersion are required.', 'whatsapp', DeliveryError::MISCONFIGURED);
        }
        $url = rtrim((string)($this->config['baseUrl'] ?? self::BASE_URL), '/') . '/' . rawurlencode($version) . '/' . rawurlencode($phoneNumberId) . '/messages';
        $response = $this->http->request('POST', $url, [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ], (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $json = $response->json();
        $messageId = (string)($json['messages'][0]['id'] ?? '');
        if ($response->isSuccess() && $messageId !== '') {
            return new SendResult(
                $messageId,
                isset($json['contacts'][0]['wa_id']) ? (string)$json['contacts'][0]['wa_id'] : null,
                isset($json['messages'][0]['message_status']) ? (string)$json['messages'][0]['message_status'] : null,
            );
        }

        throw $this->_failure($response, $json);
    }

    /**
     * The exception of a refused or failed request.
     *
     * @param \Notify\Sms\Http\HttpResponse $response Answer.
     * @param array<string,mixed>|null $json Decoded answer.
     * @return \Notify\Core\RetryableChannelException|\Notify\Core\NonRetryableChannelException Exception, reason a DeliveryError.
     */
    protected function _failure(HttpResponse $response, ?array $json): RetryableChannelException|NonRetryableChannelException {
        $error = (array)($json['error'] ?? []);
        $code = isset($error['code']) ? (string)$error['code'] : null;
        if ($response->status === 0) {
            $reason = DeliveryError::TEMPORARY;
            $detail = 'no answer (' . (string)$response->error . ')';
        } elseif ($response->isSuccess()) {
            $reason = DeliveryError::UNKNOWN;
            $detail = 'answer without a message id';
        } else {
            $reason = MetaErrors::reason($code, $response->status);
            $detail = trim((string)($error['message'] ?? '') . ' ' . (string)($error['error_data']['details'] ?? ''));
        }
        $message = Redactor::scrub(sprintf(
            'meta: HTTP %d%s (%s): %s',
            $response->status,
            $code !== null ? ', error ' . $code : '',
            $reason,
            $detail === '' ? 'no details' : $detail
        ), [(string)($this->config['token'] ?? ''), (string)($this->config['appSecret'] ?? '')]);

        return DeliveryError::isRetryable($reason)
            ? new RetryableChannelException($message, 'whatsapp', $reason)
            : new NonRetryableChannelException($message, 'whatsapp', $reason);
    }

    /**
     * The recipient as the API expects it (digits).
     *
     * @param string $to E.164 or digits.
     * @return string Digits.
     * @throws \Notify\Core\NonRetryableChannelException When there are none.
     */
    protected function _recipient(string $to): string {
        $digits = PhoneNumber::digits($to);
        if (strlen($digits) < 8) {
            throw new NonRetryableChannelException('meta: invalid recipient number.', 'whatsapp', DeliveryError::REJECTED);
        }

        return $digits;
    }

}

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
use Notify\Messaging\Redactor;
use Notify\Sms\Http\HttpTransportInterface;
use Notify\Sms\Http\NataHttpTransport;

/**
 * The message templates of a WhatsApp Business Account, through Meta's
 * management API (permission whatsapp_business_management):
 * POST/GET {baseUrl}/{graphVersion}/{wabaId}/message_templates.
 *
 * definition() builds the request body of one template from a plain
 * description (name, language, category, body with its example values, an
 * optional footer and buttons), so an app keeps its texts as data and can
 * show them before submitting. Uses the `meta` provider's settings (token,
 * wabaId, graphVersion, baseUrl); the token goes only in the header and never
 * into an exception message.
 */
class MetaTemplates {

    /**
     * HTTP transport.
     *
     * @var \Notify\Sms\Http\HttpTransportInterface
     */
    protected HttpTransportInterface $http;

    /**
     * Constructor.
     *
     * @param array<string,mixed> $config The `meta` provider's settings.
     * @param \Notify\Sms\Http\HttpTransportInterface|null $http HTTP transport (tests).
     */
    public function __construct(
        protected readonly array $config = [],
        ?HttpTransportInterface $http = null,
    ) {
        $this->http = $http ?? new NataHttpTransport((int)($config['timeout'] ?? 15));
    }

    /**
     * The request body of a template.
     *
     * @param array{name: string, language: string, category: string, body: string, examples?: array<int,string>, footer?: string, quick_replies?: array<int,string>, url_button?: array{text: string, url: string, example: string}} $template Template.
     * @return array<string,mixed> Body for message_templates.
     */
    public static function definition(array $template): array {
        $body = ['type' => 'BODY', 'text' => (string)$template['body']];
        if (!empty($template['examples'])) {
            $body['example'] = ['body_text' => [array_values(array_map('strval', $template['examples']))]];
        }
        $components = [$body];
        if (!empty($template['footer'])) {
            $components[] = ['type' => 'FOOTER', 'text' => (string)$template['footer']];
        }
        $buttons = [];
        foreach ((array)($template['quick_replies'] ?? []) as $label) {
            $buttons[] = ['type' => 'QUICK_REPLY', 'text' => (string)$label];
        }
        if (!empty($template['url_button'])) {
            $buttons[] = [
                'type' => 'URL',
                'text' => (string)$template['url_button']['text'],
                'url' => (string)$template['url_button']['url'],
                'example' => [(string)$template['url_button']['example']],
            ];
        }
        if ($buttons !== []) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
        }

        return [
            'name' => (string)$template['name'],
            'language' => (string)$template['language'],
            'category' => strtoupper((string)$template['category']),
            'components' => $components,
        ];
    }

    /**
     * Submit a template for Meta's review.
     *
     * @param array<string,mixed> $definition Body (definition()).
     * @return array{id: string, status: string, category: string} What Meta answered.
     * @throws \Notify\Core\RetryableChannelException|\Notify\Core\NonRetryableChannelException When refused.
     */
    public function create(array $definition): array {
        $json = $this->_request('POST', $definition);

        return [
            'id' => (string)($json['id'] ?? ''),
            'status' => (string)($json['status'] ?? ''),
            'category' => (string)($json['category'] ?? ''),
        ];
    }

    /**
     * The account's templates (name, language, status, category).
     *
     * @return array<int, array{name: string, language: string, status: string, category: string}> Templates.
     * @throws \Notify\Core\RetryableChannelException|\Notify\Core\NonRetryableChannelException When refused.
     */
    public function all(): array {
        $json = $this->_request('GET', null, '?fields=name,language,status,category&limit=200');
        $templates = [];
        foreach ((array)($json['data'] ?? []) as $template) {
            $templates[] = [
                'name' => (string)($template['name'] ?? ''),
                'language' => (string)($template['language'] ?? ''),
                'status' => (string)($template['status'] ?? ''),
                'category' => (string)($template['category'] ?? ''),
            ];
        }

        return $templates;
    }

    /**
     * Call message_templates.
     *
     * @param string $method GET or POST.
     * @param array<string,mixed>|null $body JSON body.
     * @param string $query Query string.
     * @return array<string,mixed> Decoded answer.
     * @throws \Notify\Core\RetryableChannelException|\Notify\Core\NonRetryableChannelException When refused.
     */
    protected function _request(string $method, ?array $body, string $query = ''): array {
        $token = trim((string)($this->config['token'] ?? ''));
        $wabaId = trim((string)($this->config['wabaId'] ?? ''));
        $version = trim((string)($this->config['graphVersion'] ?? ''));
        if ($token === '' || $wabaId === '' || $version === '') {
            throw new NonRetryableChannelException('meta: token, wabaId and graphVersion are required.', 'whatsapp', DeliveryError::MISCONFIGURED);
        }
        $url = rtrim((string)($this->config['baseUrl'] ?? MetaCloudProvider::BASE_URL), '/') . '/' . rawurlencode($version) . '/' . rawurlencode($wabaId) . '/message_templates' . $query;
        $response = $this->http->request($method, $url, [
            'Authorization' => 'Bearer ' . $token,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ], $body !== null ? (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null);
        $json = (array)$response->json();
        if ($response->isSuccess()) {
            return $json;
        }
        $error = (array)($json['error'] ?? []);
        $code = isset($error['code']) ? (string)$error['code'] : null;
        $reason = $response->status === 0 ? DeliveryError::TEMPORARY : MetaErrors::reason($code, $response->status);
        $detail = trim((string)($error['message'] ?? '') . ' ' . (string)($error['error_user_msg'] ?? ''));
        $message = Redactor::scrub(sprintf('meta templates: HTTP %d%s (%s): %s', $response->status, $code !== null ? ', error ' . $code : '', $reason, $detail === '' ? 'no details' : $detail), [$token]);

        throw DeliveryError::isRetryable($reason)
            ? new RetryableChannelException($message, 'whatsapp', $reason)
            : new NonRetryableChannelException($message, 'whatsapp', $reason);
    }

}

<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Sms\Gateway;

use Notify\Core\NonRetryableChannelException;
use Notify\Sms\SmsMessage;
use Notify\Sms\SmsResult;
use Notify\Sms\SmsText;

/**
 * smsonline.pt (NRS-Group), REST API v2.3.
 *
 * POST {url}, JSON {"to":["351…"],"text":"…","from":"…","coding":"gsm","parts":1},
 * header "Authorization: Basic base64(username:password)" (the account's
 * password). The account only accepts requests from the IP
 * addresses registered in it.
 *
 * Answers 202 (or 207) with one entry per recipient,
 * [{"accepted":true,"to":"351…","id":"102648819"}], or
 * [{"accepted":false,"to":"…","error":{"code":102,"description":"…"}}];
 * 400 with {"error":{"code":…}} for a bad request; 401 (code 103) for wrong
 * credentials; 401 or 402 (code 111) for a balance that ran out; 500 on a
 * server error.
 *
 * The text goes as GSM-7 when it fits (160 characters, 153 per segment when
 * longer), else as UTF-16 (70, 67 per segment); `parts` is the segments it
 * needs, so the server never refuses it as too long (error 105) and never
 * bills more. The server never changes the characters (trsec 0): the text is
 * already what the caller wants sent.
 *
 * Delivery reports: with `dlrUrl`, each request carries a "dlr-url" that
 * the gateway calls (GET) with the outcome, filling its placeholders (%i
 * message id, %d result: 1 delivered, 2 not delivered, 4 at the SMSC,
 * 16 not delivered to the operator; %s state word, %j error code…).
 *
 * Configuration:
 * - username (required)
 * - password (required: the account password)
 * - url (optional, default the REST endpoint)
 * - dlrUrl (optional): the report URL, or a callable(SmsMessage): ?string
 */
class SmsOnlineGateway extends AbstractHttpGateway {

    /**
     * REST endpoint.
     */
    const URL = 'https://login.smsonline.pt/Api/rest/message';

    /**
     * Error code of an exhausted balance.
     */
    const NO_CREDIT = 111;

    /**
     * @inheritDoc
     */
    public function name(): string {
        return 'smsonline';
    }

    /**
     * @inheritDoc
     */
    public function send(SmsMessage $message): SmsResult {
        $username = $this->_required('username');
        $password = $this->_required('password');
        $url = trim((string)($this->config['url'] ?? '')) ?: self::URL;
        $parts = max(1, SmsText::segments($message->text));

        $request = [
            'to' => [$message->toDigits()],
            'text' => $message->text,
            'from' => $message->sender,
            'coding' => SmsText::isGsm7($message->text) ? 'gsm' : 'utf-16',
            'parts' => $parts,
        ];
        $reportUrl = $this->_reportUrl($message);
        if ($reportUrl !== null) {
            $request['dlr-url'] = $reportUrl;
        }
        $response = $this->_postJson($url, $request, [
            'Authorization' => $this->_basicAuth($username, $password),
        ]);
        $body = $response->json() ?? [];
        $error = (array)($body['error'] ?? []);
        if ((int)($error['code'] ?? 0) === self::NO_CREDIT) {
            throw new NonRetryableChannelException('smsonline: not enough credits (111).', 'sms', 'no_credit');
        }
        $this->_assertSuccess($response, $this->_describe($error));

        $sent = (array)($body[0] ?? []);
        if (empty($sent['accepted'])) {
            throw new NonRetryableChannelException(sprintf('smsonline: not accepted (%s).', $this->_describe((array)($sent['error'] ?? [])) ?: 'no detail'), 'sms', 'gateway_rejected');
        }

        return new SmsResult((string)($sent['id'] ?? '') ?: null, $parts, 'accepted');
    }

    /**
     * The delivery report URL of a message, from `dlrUrl`: a URL, or a
     * callable that receives the message and returns one (or null for none).
     *
     * @param \Notify\Sms\SmsMessage $message Message.
     * @return string|null URL, or null without delivery reports.
     */
    protected function _reportUrl(SmsMessage $message): ?string {
        $setting = $this->config['dlrUrl'] ?? null;
        $url = is_callable($setting) ? $setting($message) : $setting;

        return is_string($url) && trim($url) !== '' ? trim($url) : null;
    }

    /**
     * A provider error as "code: description".
     *
     * @param array<string,mixed> $error The "error" object of the answer.
     * @return string Text, empty without an error.
     */
    protected function _describe(array $error): string {
        if ($error === []) {
            return '';
        }

        return trim(($error['code'] ?? '') . ': ' . ($error['description'] ?? ''), ': ');
    }

}

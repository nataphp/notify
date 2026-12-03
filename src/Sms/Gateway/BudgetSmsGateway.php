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
use Notify\Core\RetryableChannelException;
use Notify\Sms\SmsMessage;
use Notify\Sms\SmsResult;
use Notify\Sms\SmsText;

/**
 * BudgetSMS (budgetsms.net), HTTP API v2.7.
 *
 * GET {url}?username=…&userid=…&handle=…&msg=…&from=…&to=351…&price=1, the
 * text in UTF-8 (URL encoded). The credentials go in the query string, so
 * the URL is never written to a message or a log. The account only accepts
 * requests from the IP addresses registered in it (ERR 1004).
 *
 * Answers in plain text: "OK {smsid} {price} {parts}" (with price=1), or
 * "ERR {code}" (no credit is used): 1001 no credit; 1002 to 1007 the account
 * or the credentials; 4002 to 4004 and 4006 temporary; the rest (the text,
 * the number, the route) never works on a repeat.
 *
 * Delivery reports are not asked per message: the account has one report
 * URL, set in its control panel, that BudgetSMS calls (GET) with `id` (the
 * smsid), `status` and `date`.
 *
 * Configuration:
 * - username (required)
 * - userid (required)
 * - handle (required: the API handle of the control panel)
 * - url (optional, default the send endpoint; /testsms/ simulates the send)
 */
class BudgetSmsGateway extends AbstractHttpGateway {

    /**
     * Send endpoint.
     */
    const URL = 'https://api.budgetsms.net/sendsms/';

    /**
     * Error code of an exhausted balance.
     */
    const NO_CREDIT = 1001;

    /**
     * Error codes of the account or the credentials.
     */
    const MISCONFIGURED = [1002, 1003, 1004, 1005, 1006, 1007];

    /**
     * Error codes of a temporary fault (try again in a few minutes).
     */
    const TEMPORARY = [4002, 4003, 4004, 4006];

    /**
     * @inheritDoc
     */
    public function name(): string {
        return 'budgetsms';
    }

    /**
     * @inheritDoc
     */
    public function send(SmsMessage $message): SmsResult {
        $query = [
            'username' => $this->_required('username'),
            'userid' => $this->_required('userid'),
            'handle' => $this->_required('handle'),
            'msg' => $message->text,
            'from' => $message->sender,
            'to' => $message->toDigits(),
            'price' => 1,
        ];
        $url = trim((string)($this->config['url'] ?? '')) ?: self::URL;
        $response = $this->http->request('GET', $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986), ['Accept' => 'text/plain']);
        $this->_assertSuccess($response);

        $words = preg_split('/\s+/', trim($response->body)) ?: [];
        if (($words[0] ?? '') === 'ERR') {
            $this->_throwError((int)($words[1] ?? 0));
        }
        if (($words[0] ?? '') !== 'OK' || ($words[1] ?? '') === '') {
            throw new NonRetryableChannelException(sprintf('budgetsms: unexpected answer (%s).', mb_substr(trim($response->body), 0, 60)), 'sms', 'gateway_rejected');
        }
        $parts = (int)($words[3] ?? 0);

        return new SmsResult($words[1], $parts > 0 ? $parts : max(1, SmsText::segments($message->text)), 'accepted');
    }

    /**
     * Throw the exception of an "ERR {code}" answer.
     *
     * @param int $code BudgetSMS error code.
     * @return never
     * @throws \Notify\Core\RetryableChannelException For a temporary fault.
     * @throws \Notify\Core\NonRetryableChannelException For everything else.
     */
    protected function _throwError(int $code): never {
        $message = sprintf('budgetsms: ERR %d.', $code);
        if ($code === self::NO_CREDIT) {
            throw new NonRetryableChannelException($message . ' Not enough credits.', 'sms', 'no_credit');
        }
        if (in_array($code, self::MISCONFIGURED, true)) {
            throw new NonRetryableChannelException($message . ' Account, credentials or IP address.', 'sms', 'misconfigured');
        }
        if (in_array($code, self::TEMPORARY, true)) {
            throw new RetryableChannelException($message . ' Temporary issue.', 'sms', 'gateway_error');
        }

        throw new NonRetryableChannelException($message, 'sms', 'gateway_rejected');
    }

}

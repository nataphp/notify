<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\Support;

use Notify\Sms\Http\HttpResponse;
use Notify\Sms\Http\HttpTransportInterface;

/**
 * An HTTP transport that records the requests and answers with canned responses, in order.
 */
final class RecordingTransport implements HttpTransportInterface {

    /**
     * Requests made: method, url, headers, body.
     *
     * @var array<int,array<string,mixed>>
     */
    public array $requests = [];

    /**
     * Constructor.
     *
     * @param array<int,\Notify\Sms\Http\HttpResponse> $responses Answers, in order (the last one repeats).
     */
    public function __construct(
        private array $responses,
    ) {}

    /**
     * @inheritDoc
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): HttpResponse {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        return count($this->responses) > 1 ? array_shift($this->responses) : $this->responses[0];
    }

}

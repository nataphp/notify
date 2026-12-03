<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\WhatsApp;

use InvalidArgumentException;
use Notify\Core\ChannelException;
use Notify\Core\NonRetryableChannelException;
use Notify\Core\RetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Sms\Http\HttpResponse;
use Notify\Test\Support\RecordingTransport;
use Notify\WhatsApp\Provider\MetaCloudProvider;
use Notify\WhatsApp\TemplateMessage;
use PHPUnit\Framework\TestCase;

/**
 * The Cloud API requests, the answers and the normalized errors, without the network.
 */
final class MetaCloudProviderTest extends TestCase {

    const TOKEN = 'EAATESTTOKEN1234567890abcdef';

    /**
     * Settings.
     *
     * @return array<string,string> Config.
     */
    private function _config(): array {
        return [
            'token' => self::TOKEN,
            'phoneNumberId' => '106540352242922',
            'graphVersion' => 'v25.0',
            'appSecret' => 'test-app-secret',
            'verifyToken' => 'verify-me',
        ];
    }

    /**
     * An accepted answer.
     *
     * @return \Notify\Sms\Http\HttpResponse Response.
     */
    private function _accepted(): HttpResponse {
        return new HttpResponse(200, '{"messaging_product":"whatsapp","contacts":[{"input":"+351912345678","wa_id":"351912345678"}],"messages":[{"id":"wamid.SENT1","message_status":"accepted"}]}');
    }

    /**
     * A template with body parameters and a URL button, as the API expects it.
     */
    public function testTemplateRequest(): void {
        $http = new RecordingTransport([$this->_accepted()]);
        $provider = new MetaCloudProvider($this->_config(), $http);

        $result = $provider->sendTemplate(new TemplateMessage('+351 912 345 678', 'lembrete_vespera', 'pt_PT', ["Salão\nRosa", 'amanhã,    sexta-feira'], [0 => 'AB12CD34']));

        $this->assertSame('wamid.SENT1', $result->messageId);
        $this->assertSame('351912345678', $result->recipientId);
        $this->assertSame('accepted', $result->status);
        $request = $http->requests[0];
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://graph.facebook.com/v25.0/106540352242922/messages', $request['url']);
        $this->assertSame('Bearer ' . self::TOKEN, $request['headers']['Authorization']);
        $this->assertStringNotContainsString(self::TOKEN, $request['url']);
        $payload = json_decode((string)$request['body'], true);
        $this->assertSame('351912345678', $payload['to']);
        $this->assertSame('template', $payload['type']);
        $this->assertSame(['code' => 'pt_PT'], $payload['template']['language']);
        $this->assertSame([['type' => 'text', 'text' => 'Salão Rosa'], ['type' => 'text', 'text' => 'amanhã, sexta-feira']], $payload['template']['components'][0]['parameters']);
        $this->assertSame(['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => 'AB12CD34']]], $payload['template']['components'][1]);
    }

    /**
     * A template without parameters has no components (e.g. hello_world).
     */
    public function testTemplateWithoutParameters(): void {
        $http = new RecordingTransport([$this->_accepted()]);
        (new MetaCloudProvider($this->_config(), $http))->sendTemplate(new TemplateMessage('+351912345678', 'hello_world', 'en_US'));

        $payload = json_decode((string)$http->requests[0]['body'], true);
        $this->assertArrayNotHasKey('components', $payload['template']);
    }

    /**
     * Quick reply buttons carry their payloads, after the URL buttons.
     */
    public function testQuickReplyButtons(): void {
        $http = new RecordingTransport([$this->_accepted()]);
        (new MetaCloudProvider($this->_config(), $http))->sendTemplate(new TemplateMessage('+351912345678', 'lembrete_vespera', 'pt_PT', ['Salão Rosa'], [], null, [0 => 'a.c.1', 1 => 'a.r.1', 2 => 'a.x.1']));

        $components = json_decode((string)$http->requests[0]['body'], true)['template']['components'];
        $this->assertCount(4, $components);
        $this->assertSame(['type' => 'button', 'sub_type' => 'quick_reply', 'index' => '2', 'parameters' => [['type' => 'payload', 'payload' => 'a.x.1']]], $components[3]);
    }

    /**
     * An empty or too long payload is a programming error.
     */
    public function testInvalidQuickReplyPayload(): void {
        $this->expectException(InvalidArgumentException::class);
        new TemplateMessage('+351912345678', 'lembrete_vespera', 'pt_PT', [], [], null, [0 => str_repeat('x', TemplateMessage::QUICK_REPLY_PAYLOAD_MAX + 1)]);
    }

    /**
     * A free-form text, as a reply.
     */
    public function testTextRequest(): void {
        $http = new RecordingTransport([$this->_accepted()]);
        (new MetaCloudProvider($this->_config(), $http))->sendText('+351912345678', 'Esta conversa é automática.', 'wamid.IN1');

        $payload = json_decode((string)$http->requests[0]['body'], true);
        $this->assertSame(['preview_url' => false, 'body' => 'Esta conversa é automática.'], $payload['text']);
        $this->assertSame(['message_id' => 'wamid.IN1'], $payload['context']);
    }

    /**
     * Meta's errors, as normalized reasons, retryable or not, never with the token.
     */
    public function testErrors(): void {
        $cases = [
            [new HttpResponse(401, '{"error":{"message":"Error validating access token: Session has expired. Token ' . self::TOKEN . '","type":"OAuthException","code":190,"error_subcode":463,"fbtrace_id":"A1"}}'), NonRetryableChannelException::class, DeliveryError::AUTH],
            [new HttpResponse(400, '{"error":{"message":"(#131030) Recipient phone number not in allowed list","type":"OAuthException","code":131030,"error_data":{"messaging_product":"whatsapp","details":"Recipient phone number not in allowed list: Add recipient phone number to recipient list and try again."}}}'), NonRetryableChannelException::class, DeliveryError::NOT_ALLOWED],
            [new HttpResponse(404, '{"error":{"message":"(#132001) Template name does not exist in the translation","type":"OAuthException","code":132001}}'), NonRetryableChannelException::class, DeliveryError::TEMPLATE],
            [new HttpResponse(400, '{"error":{"message":"(#131047) Re-engagement message","code":131047}}'), NonRetryableChannelException::class, DeliveryError::WINDOW_CLOSED],
            [new HttpResponse(429, '{"error":{"message":"(#130429) Rate limit hit","code":130429}}'), RetryableChannelException::class, DeliveryError::RATE_LIMITED],
            [new HttpResponse(500, '{"error":{"message":"(#131000) Something went wrong","code":131000}}'), RetryableChannelException::class, DeliveryError::TEMPORARY],
            [new HttpResponse(503, 'Service Unavailable'), RetryableChannelException::class, DeliveryError::TEMPORARY],
            [new HttpResponse(0, '', 'Connection timed out'), RetryableChannelException::class, DeliveryError::TEMPORARY],
            [new HttpResponse(200, '{"messaging_product":"whatsapp"}'), NonRetryableChannelException::class, DeliveryError::UNKNOWN],
        ];
        foreach ($cases as [$response, $class, $reason]) {
            $provider = new MetaCloudProvider($this->_config(), new RecordingTransport([$response]));
            try {
                $provider->sendTemplate(new TemplateMessage('+351912345678', 'hello_world', 'en_US'));
                $this->fail('An error answer was accepted.');
            } catch (ChannelException $exception) {
                $this->assertInstanceOf($class, $exception, $reason);
                $this->assertSame($reason, $exception->reason);
                $this->assertSame('whatsapp', $exception->channel);
                $this->assertStringNotContainsString(self::TOKEN, $exception->getMessage());
                $this->assertStringNotContainsString('912345678', $exception->getMessage());
            }
        }
    }

    /**
     * Without the token, the number id or the version, nothing is requested.
     */
    public function testMissingConfiguration(): void {
        $http = new RecordingTransport([$this->_accepted()]);
        $config = $this->_config();
        unset($config['graphVersion']);

        try {
            (new MetaCloudProvider($config, $http))->sendTemplate(new TemplateMessage('+351912345678', 'hello_world', 'en_US'));
            $this->fail('A send without configuration was made.');
        } catch (NonRetryableChannelException $exception) {
            $this->assertSame(DeliveryError::MISCONFIGURED, $exception->reason);
        }
        $this->assertSame([], $http->requests);
    }

    /**
     * The URL check echoes the challenge only with the right token.
     */
    public function testVerifyChallenge(): void {
        $provider = new MetaCloudProvider($this->_config(), new RecordingTransport([$this->_accepted()]));

        $this->assertSame('1158201444', $provider->verifyChallenge(['hub_mode' => 'subscribe', 'hub_verify_token' => 'verify-me', 'hub_challenge' => '1158201444']));
        $this->assertSame('42', $provider->verifyChallenge(['hub.mode' => 'subscribe', 'hub.verify_token' => 'verify-me', 'hub.challenge' => '42']));
        $this->assertNull($provider->verifyChallenge(['hub_mode' => 'subscribe', 'hub_verify_token' => 'wrong', 'hub_challenge' => '1']));
        $this->assertNull($provider->verifyChallenge(['hub_mode' => 'unsubscribe', 'hub_verify_token' => 'verify-me', 'hub_challenge' => '1']));
        $this->assertNull((new MetaCloudProvider([]))->verifyChallenge(['hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => '1']));
    }

}

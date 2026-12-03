<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\WhatsApp;

use Nata\Core\Configure;
use Notify\Core\NonRetryableChannelException;
use Notify\Core\RetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Messaging\DeliveryStatus;
use Notify\WhatsApp\Provider\FakeProvider;
use Notify\WhatsApp\Provider\GuardedProvider;
use Notify\WhatsApp\ProviderRegistry;
use Notify\WhatsApp\TemplateMessage;
use PHPUnit\Framework\TestCase;

/**
 * Choosing the provider, the allowed list and the fake.
 */
final class ProviderRegistryTest extends TestCase {

    /**
     * Configuration before the test.
     *
     * @var mixed
     */
    private $_saved;

    /**
     * Keep the configuration and empty the fake.
     *
     * @return void
     */
    protected function setUp(): void {
        $this->_saved = Configure::read('Notify.whatsapp');
        FakeProvider::reset();
    }

    /**
     * Put the configuration back.
     *
     * @return void
     */
    protected function tearDown(): void {
        Configure::write('Notify.whatsapp', $this->_saved);
        FakeProvider::reset();
    }

    /**
     * "off" or empty: WhatsApp is off.
     */
    public function testOff(): void {
        foreach (['', 'off', 'OFF'] as $name) {
            Configure::write('Notify.whatsapp', ['provider' => $name]);
            $this->assertFalse(ProviderRegistry::isEnabled());
        }
        $this->expectException(NonRetryableChannelException::class);
        ProviderRegistry::fromConfig();
    }

    /**
     * An unknown provider is a configuration error.
     */
    public function testUnknown(): void {
        $this->expectException(NonRetryableChannelException::class);
        ProviderRegistry::create('carrier-pigeon');
    }

    /**
     * With an allowed list, only those numbers receive.
     */
    public function testAllowedList(): void {
        Configure::write('Notify.whatsapp', ['provider' => 'fake', 'allowedRecipients' => ['+351 912 345 678']]);
        $provider = ProviderRegistry::fromConfig();

        $this->assertTrue(ProviderRegistry::isEnabled());
        $this->assertInstanceOf(GuardedProvider::class, $provider);
        $provider->sendTemplate(new TemplateMessage('+351912345678', 'hello_world', 'en_US'));
        try {
            $provider->sendText('+351961111111', 'Olá');
            $this->fail('A number outside the list received.');
        } catch (NonRetryableChannelException $exception) {
            $this->assertSame(DeliveryError::NOT_ALLOWED, $exception->reason);
            $this->assertStringNotContainsString('961111111', $exception->getMessage());
        }
        $this->assertCount(1, FakeProvider::sent());
    }

    /**
     * Restricted with an empty list: nothing is sent (fails closed).
     */
    public function testRestrictedWithoutListSendsNothing(): void {
        Configure::write('Notify.whatsapp', ['provider' => 'fake', 'allowedRecipients' => [], 'restrictRecipients' => true]);

        $this->expectException(NonRetryableChannelException::class);
        ProviderRegistry::fromConfig()->sendTemplate(new TemplateMessage('+351912345678', 'hello_world', 'en_US'));
    }

    /**
     * Without a list or the restriction, the provider is not wrapped.
     */
    public function testUnrestricted(): void {
        Configure::write('Notify.whatsapp', ['provider' => 'fake']);

        $this->assertInstanceOf(FakeProvider::class, ProviderRegistry::fromConfig());
    }

    /**
     * The fake keeps what it sent, refuses on demand and speaks Meta's webhooks.
     */
    public function testFakeRoundTrip(): void {
        $fake = new FakeProvider();
        $result = $fake->sendTemplate(new TemplateMessage('+351912345678', 'lembrete_vespera', 'pt_PT', ['Salão Rosa'], [0 => 'AB12CD34'], 'whatsapp-7'));

        $sent = FakeProvider::sent();
        $this->assertSame('+351912345678', $sent[0]['to']);
        $this->assertSame(['Salão Rosa'], $sent[0]['body']);
        $this->assertSame('whatsapp-7', $sent[0]['reference']);
        $webhook = $fake->statusWebhook($result->messageId, 'failed', '+351912345678', 131026);
        $event = $fake->parseWebhook($webhook['body'], $webhook['signature'])->events[0];
        $this->assertSame($result->messageId, $event->providerMessageId);
        $this->assertSame(DeliveryStatus::FAILED, $event->status);
        $this->assertSame(DeliveryError::NOT_ON_CHANNEL, $event->error);
        $inbound = $fake->inboundWebhook('+351912345678', 'Posso mudar?', $result->messageId);
        $message = $fake->parseWebhook($inbound['body'], $inbound['signature'])->messages[0];
        $this->assertSame('+351912345678', $message->from);
        $this->assertSame($result->messageId, $message->contextMessageId);

        FakeProvider::fail('+351912345678', DeliveryError::RATE_LIMITED);
        $this->expectException(RetryableChannelException::class);
        $fake->sendText('+351912345678', 'Olá');
    }

}

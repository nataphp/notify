<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\Service;

use DateTimeImmutable;
use Nata\Core\Configure;
use Notify\Core\NonRetryableChannelException;
use Notify\Core\NotificationDefinition;
use Notify\Core\RecipientAddress;
use Notify\Core\SendReceipt;
use Notify\Service\Channel\WhatsAppChannel;
use Notify\Service\ChannelPayloadRenderer;
use Notify\Service\FallbackReleaser;
use Notify\Service\TemplateLoader;
use Notify\Service\TemplateLocator;
use Notify\WhatsApp\Provider\FakeProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pure parts of messaging: the fallback rule, the WhatsApp template
 * payload, the WhatsApp channel's receipt and the receipt's columns.
 */
final class MessagingFlowTest extends TestCase {

    /**
     * Configuration before the test.
     *
     * @var mixed
     */
    private $_saved;

    /**
     * Keep the configuration.
     *
     * @return void
     */
    protected function setUp(): void {
        $this->_saved = Configure::read('Notify.whatsapp');
        if (!defined('DS')) {
            // Defined by the app's bootstrap; the template locator uses it.
            define('DS', DIRECTORY_SEPARATOR);
        }
        FakeProvider::reset();
    }

    /**
     * Put it back.
     *
     * @return void
     */
    protected function tearDown(): void {
        Configure::write('Notify.whatsapp', $this->_saved);
        FakeProvider::reset();
    }

    /**
     * A primary in a given state.
     *
     * @param string $status Status.
     * @param array $more Other fields.
     * @return array Primary.
     */
    private function _primary(string $status, array $more = []): array {
        return $more + ['status' => $status, 'reason' => null, 'attempts' => 0, 'sent_at' => null, 'opts' => []];
    }

    /**
     * The fallback rule, case by case.
     */
    public function testFallbackRule(): void {
        $now = new DateTimeImmutable('2027-01-04 12:00:00');
        $held = ['opts' => ['fallback_wait_minutes' => 30, 'release_by' => '2027-01-05 08:00:00']];
        $awaiting = ['opts' => ['awaits_confirmation' => true]];

        $this->assertSame('release', FallbackReleaser::decide($held, null, $now)[0]);
        $this->assertSame(['cancel', 'primary_delivered'], FallbackReleaser::decide($held, $this->_primary('delivered'), $now));
        $this->assertSame(['cancel', 'primary_delivered'], FallbackReleaser::decide($held, $this->_primary('read'), $now));
        $this->assertSame(['cancel', 'primary_delivered'], FallbackReleaser::decide($held, $this->_primary('sent', ['sent_at' => '2027-01-04 11:59:00']), $now), 'a push or an email sent counts as delivered');
        $this->assertSame('keep', FallbackReleaser::decide($held, $this->_primary('sent', ['sent_at' => '2027-01-04 11:40:00'] + $awaiting), $now)[0]);
        $this->assertSame(['release', 'not_confirmed'], FallbackReleaser::decide($held, $this->_primary('sent', ['sent_at' => '2027-01-04 11:30:00'] + $awaiting), $now));
        $this->assertSame(['release', 'primary_failed'], FallbackReleaser::decide($held, $this->_primary('failed'), $now));
        $this->assertSame(['release', 'primary_skipped'], FallbackReleaser::decide($held, $this->_primary('skipped'), $now));
        $this->assertSame(['cancel', 'primary_delivered'], FallbackReleaser::decide($held, $this->_primary('cancelled', ['reason' => 'primary_delivered']), $now), 'the whole chain stops');
        $this->assertSame(['release', 'primary_cancelled'], FallbackReleaser::decide($held, $this->_primary('cancelled', ['reason' => 'expired']), $now));
        $this->assertSame('keep', FallbackReleaser::decide($held, $this->_primary('queued', ['attempts' => 1]), $now)[0]);
        $this->assertSame(['release', 'primary_retrying'], FallbackReleaser::decide($held, $this->_primary('queued', ['attempts' => 2]), $now));
        $this->assertSame('keep', FallbackReleaser::decide($held, $this->_primary('held'), $now)[0]);
        $this->assertSame(['release', 'release_by'], FallbackReleaser::decide($held, $this->_primary('held'), new DateTimeImmutable('2027-01-05 08:00:00')));
        $this->assertSame(['expire', 'expired'], FallbackReleaser::decide(['opts' => ['expires_at' => '2027-01-04 12:00:00']], $this->_primary('failed'), $now));
    }

    /**
     * A WhatsApp template is rendered from its JSON, empty buttons left out.
     */
    public function testWhatsAppTemplatePayload(): void {
        $renderer = new ChannelPayloadRenderer(new TemplateLoader(new TemplateLocator([__DIR__ . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR])));
        $payload = $renderer->renderChannel('shop.reminder', 'whatsapp', ['shop' => 'Salão <Rosa>', 'when' => 'sexta-feira', 'code' => 'AB12', 'buttons' => ['confirm' => 'mc1.x']], null, null, 'pt');

        $this->assertSame('lembrete_vespera', $payload['name']);
        $this->assertSame('pt_PT', $payload['language']);
        $this->assertSame('utility', $payload['category']);
        $this->assertSame(['Salão <Rosa>', 'sexta-feira'], $payload['body']);
        $this->assertSame([1 => 'AB12'], $payload['url_buttons']);
        $this->assertSame([0 => 'mc1.x'], $payload['quick_replies']);
        $this->assertNull($renderer->renderChannel('shop.other', 'whatsapp', [], null, null, 'pt'));
    }

    /**
     * The WhatsApp channel sends the template and answers with a receipt that awaits confirmation.
     */
    public function testWhatsAppChannelReceipt(): void {
        Configure::write('Notify.whatsapp', ['provider' => 'fake', 'estimatedCostMills' => ['utility' => 20]]);
        $receipt = (new WhatsAppChannel(new FakeProvider()))->sendNow(
            new RecipientAddress('Appointments', 7, null, 'pt', phone: '+351912345678'),
            ['name' => 'lembrete_vespera', 'language' => 'pt_PT', 'category' => 'utility', 'body' => ['Salão'], 'url_buttons' => [], 'quick_replies' => [0 => 'mc1.x']],
            new NotificationDefinition('shop.reminder'),
            ['delivery_id' => 42]
        );

        $this->assertSame('fake', $receipt->provider);
        $this->assertSame(1, $receipt->units);
        $this->assertSame(20, $receipt->costMills);
        $this->assertTrue($receipt->awaitsConfirmation);
        $sent = FakeProvider::sent()[0];
        $this->assertSame('notify-42', $sent['reference']);
        $this->assertSame([0 => 'mc1.x'], $sent['quickReplies']);
        $this->assertSame($sent['messageId'], $receipt->transportId);
        $this->assertSame(['transport_id' => $receipt->transportId, 'provider' => 'fake', 'units' => 1, 'pricing_category' => 'utility', 'cost_mills' => 20, '_awaits' => true], SendReceipt::columns($receipt));
        $this->assertSame(['transport_id' => 'abc', '_awaits' => false], SendReceipt::columns('abc'));
    }

    /**
     * No phone: refused for good.
     */
    public function testWhatsAppWithoutPhone(): void {
        $this->expectException(NonRetryableChannelException::class);
        (new WhatsAppChannel(new FakeProvider()))->sendNow(new RecipientAddress('Appointments', 7), ['name' => 'x', 'language' => 'pt_PT'], new NotificationDefinition('shop.reminder'), []);
    }

}

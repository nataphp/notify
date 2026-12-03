<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\WhatsApp;

use Notify\Messaging\DeliveryError;
use Notify\Messaging\DeliveryStatus;
use Notify\Messaging\WebhookSignature;
use Notify\WhatsApp\InvalidSignatureException;
use Notify\WhatsApp\Provider\MetaWebhookParser;
use PHPUnit\Framework\TestCase;

/**
 * Meta's webhooks (sample payloads from the Cloud API documentation), as
 * normalized events and received messages, only with a valid signature.
 */
final class MetaWebhookParserTest extends TestCase {

    const SECRET = 'test-app-secret';
    const NUMBER_ID = '106540352242922';
    const MESSAGE_ID = 'wamid.HBgLMTY1MDM4Nzk0MzkVAgARGBJDQjZCMzlEQUE4OTJBMTE4RTUA';

    /**
     * A sample payload.
     *
     * @param string $name File name without extension.
     * @return string Raw body.
     */
    private function _payload(string $name): string {
        return (string)file_get_contents(__DIR__ . '/payloads/' . $name . '.json');
    }

    /**
     * Parse a sample with a valid signature.
     *
     * @param string $name File name without extension.
     * @return \Notify\WhatsApp\WebhookBatch Batch.
     */
    private function _parse(string $name) {
        $body = $this->_payload($name);

        return (new MetaWebhookParser(self::SECRET, self::NUMBER_ID))->parse($body, WebhookSignature::sign($body, self::SECRET));
    }

    /**
     * "sent" with the pricing of a utility template.
     */
    public function testSentStatus(): void {
        $batch = $this->_parse('status_sent');

        $this->assertCount(1, $batch->events);
        $this->assertSame([], $batch->messages);
        $event = $batch->events[0];
        $this->assertSame(self::MESSAGE_ID, $event->providerMessageId);
        $this->assertSame(DeliveryStatus::SENT, $event->status);
        $this->assertSame(1750030071, $event->occurredAt);
        $this->assertSame('+16505551234', $event->recipient);
        $this->assertSame('utility', $event->pricingCategory);
        $this->assertTrue($event->billable);
        $this->assertNull($event->error);
    }

    /**
     * "delivered" and "read" in one call; unknown statuses are skipped.
     */
    public function testDeliveredAndRead(): void {
        $batch = $this->_parse('status_delivered_read');

        $this->assertSame([DeliveryStatus::DELIVERED, DeliveryStatus::READ], array_map(fn($event) => $event->status, $batch->events));
        $this->assertNull($batch->events[1]->billable);
    }

    /**
     * A number without WhatsApp (131026) is a failure with its own reason.
     */
    public function testFailedNotOnWhatsApp(): void {
        $event = $this->_parse('status_failed')->events[0];

        $this->assertSame(DeliveryStatus::FAILED, $event->status);
        $this->assertSame(DeliveryError::NOT_ON_CHANNEL, $event->error);
        $this->assertSame('131026', $event->errorCode);
        $this->assertSame('Message undeliverable: Message Undeliverable.', $event->errorDetail);
    }

    /**
     * A received text is handed over by text(), but never serialized.
     */
    public function testInboundTextKeepsNoContent(): void {
        $batch = $this->_parse('message_text');

        $this->assertSame([], $batch->events);
        $this->assertCount(1, $batch->messages);
        $message = $batch->messages[0];
        $this->assertSame('+16505551234', $message->from);
        $this->assertSame('text', $message->type);
        $this->assertSame(1749416383, $message->occurredAt);
        $this->assertSame(self::NUMBER_ID, $message->phoneNumberId);
        $this->assertSame('Does it come in another color?', $message->text());
        $this->assertStringNotContainsString('another color', serialize($message));
        $copy = unserialize(serialize($message));
        $this->assertSame('+16505551234', $copy->from);
        $this->assertNull($copy->text());
        $this->assertNull($this->_parse('message_button')->messages[0]->text());
    }

    /**
     * A reply names the message it answers; another business number is ignored.
     */
    public function testReplyContextAndOtherNumber(): void {
        $batch = $this->_parse('message_reply_other_number');

        $this->assertCount(1, $batch->messages);
        $this->assertSame('wamid.REPLY', $batch->messages[0]->messageId);
        $this->assertSame(self::MESSAGE_ID, $batch->messages[0]->contextMessageId);
        $this->assertSame('button', $batch->messages[0]->type);
    }

    /**
     * A template's quick reply button gives back its payload and label, and what it answers.
     */
    public function testQuickReplyButton(): void {
        $message = $this->_parse('message_button')->messages[0];

        $this->assertSame('button', $message->type);
        $this->assertTrue($message->isButton());
        $this->assertSame('Unsubscribe from Promos', $message->buttonPayload);
        $this->assertSame('Unsubscribe from Promos', $message->buttonText);
        $this->assertSame('wamid.HBgLMTY0NjcwNDM1OTUVAgARGBI1QjJGRjI1RjE3NkNFNjBCNTQA', $message->contextMessageId);
    }

    /**
     * An interactive message's reply button: the id is the payload.
     */
    public function testInteractiveReplyButton(): void {
        $message = $this->_parse('message_interactive_button')->messages[0];

        $this->assertSame('interactive', $message->type);
        $this->assertSame('cancel-button', $message->buttonPayload);
        $this->assertSame('Cancel', $message->buttonText);
    }

    /**
     * A text is not a button.
     */
    public function testTextIsNotAButton(): void {
        $this->assertFalse($this->_parse('message_text')->messages[0]->isButton());
    }

    /**
     * Without a number id, every number's changes are read.
     */
    public function testEveryNumberWithoutId(): void {
        $body = $this->_payload('message_reply_other_number');
        $batch = (new MetaWebhookParser(self::SECRET))->parse($body, WebhookSignature::sign($body, self::SECRET));

        $this->assertCount(2, $batch->messages);
    }

    /**
     * A tampered body, another secret or no signature: refused.
     */
    public function testInvalidSignatures(): void {
        $body = $this->_payload('status_sent');
        $parser = new MetaWebhookParser(self::SECRET, self::NUMBER_ID);
        $cases = [
            [str_replace('"sent"', '"read"', $body), WebhookSignature::sign($body, self::SECRET)],
            [$body, WebhookSignature::sign($body, 'another-secret')],
            [$body, null],
            [$body, ''],
        ];
        foreach ($cases as [$rawBody, $signature]) {
            try {
                $parser->parse($rawBody, $signature);
                $this->fail('A webhook with an invalid signature was accepted.');
            } catch (InvalidSignatureException $exception) {
                $this->assertStringContainsString('invalid signature', $exception->getMessage());
            }
        }
    }

    /**
     * Without an app secret, nothing is accepted, not even a body "signed" with an empty key.
     */
    public function testNoSecretRefusesEverything(): void {
        $body = $this->_payload('status_sent');

        $this->expectException(InvalidSignatureException::class);
        (new MetaWebhookParser(''))->parse($body, WebhookSignature::sign($body, ''));
    }

    /**
     * A signed body that is not a WhatsApp webhook carries nothing.
     */
    public function testOtherObjectsAreEmpty(): void {
        $body = '{"object":"page","entry":[]}';
        $batch = (new MetaWebhookParser(self::SECRET))->parse($body, WebhookSignature::sign($body, self::SECRET));

        $this->assertTrue($batch->isEmpty());
    }

}

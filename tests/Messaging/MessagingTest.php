<?php
/**
 * Notify plugin (NataPHP).
 *
 * @package Notify
 */
namespace Notify\Test\Messaging;

use Notify\Messaging\DeliveryError;
use Notify\Messaging\DeliveryStatus;
use Notify\Messaging\PhoneNumber;
use Notify\Messaging\Redactor;
use Notify\Messaging\WebhookSignature;
use PHPUnit\Framework\TestCase;

/**
 * Normalized states and errors, webhook signatures, redaction and numbers.
 */
final class MessagingTest extends TestCase {

    /**
     * A later step replaces an earlier one; nothing undoes a delivery.
     */
    public function testStatusOrder(): void {
        $this->assertTrue(DeliveryStatus::supersedes(DeliveryStatus::SENT, null));
        $this->assertTrue(DeliveryStatus::supersedes(DeliveryStatus::DELIVERED, DeliveryStatus::SENT));
        $this->assertTrue(DeliveryStatus::supersedes(DeliveryStatus::READ, DeliveryStatus::DELIVERED));
        $this->assertTrue(DeliveryStatus::supersedes(DeliveryStatus::FAILED, DeliveryStatus::SENT));
        $this->assertFalse(DeliveryStatus::supersedes(DeliveryStatus::SENT, DeliveryStatus::DELIVERED));
        $this->assertFalse(DeliveryStatus::supersedes(DeliveryStatus::FAILED, DeliveryStatus::DELIVERED));
        $this->assertFalse(DeliveryStatus::supersedes(DeliveryStatus::FAILED, DeliveryStatus::READ));
        $this->assertFalse(DeliveryStatus::supersedes(DeliveryStatus::DELIVERED, DeliveryStatus::READ));
        $this->assertTrue(DeliveryStatus::supersedes(DeliveryStatus::DELIVERED, DeliveryStatus::FAILED));
        $this->assertFalse(DeliveryStatus::supersedes('deleted', null));
        $this->assertTrue(DeliveryStatus::isDelivered(DeliveryStatus::READ));
        $this->assertFalse(DeliveryStatus::isDelivered(DeliveryStatus::SENT));
    }

    /**
     * Only rate limits and temporary failures are retried.
     */
    public function testRetryableErrors(): void {
        $this->assertTrue(DeliveryError::isRetryable(DeliveryError::RATE_LIMITED));
        $this->assertTrue(DeliveryError::isRetryable(DeliveryError::TEMPORARY));
        $this->assertFalse(DeliveryError::isRetryable(DeliveryError::NOT_ON_CHANNEL));
        $this->assertFalse(DeliveryError::isRetryable(DeliveryError::AUTH));
        $this->assertFalse(DeliveryError::isRetryable(null));
    }

    /**
     * A signature matches only its body and secret.
     */
    public function testWebhookSignature(): void {
        $body = '{"object":"whatsapp_business_account"}';
        $signature = WebhookSignature::sign($body, 'app-secret');

        $this->assertSame('sha256=' . hash_hmac('sha256', $body, 'app-secret'), $signature);
        $this->assertTrue(WebhookSignature::verify($body, $signature, 'app-secret'));
        $this->assertTrue(WebhookSignature::verify($body, strtoupper('SHA256=') . substr($signature, 7), 'app-secret'));
        $this->assertFalse(WebhookSignature::verify($body . ' ', $signature, 'app-secret'));
        $this->assertFalse(WebhookSignature::verify($body, $signature, 'other-secret'));
        $this->assertFalse(WebhookSignature::verify($body, substr($signature, 7), 'app-secret'));
        $this->assertFalse(WebhookSignature::verify($body, 'sha256=xyz', 'app-secret'));
        $this->assertFalse(WebhookSignature::verify($body, null, 'app-secret'));
        $this->assertFalse(WebhookSignature::verify($body, $signature, ''));
    }

    /**
     * Secrets, bearer tokens and phone numbers never come out.
     */
    public function testRedactor(): void {
        $text = Redactor::scrub('Bad token EAAGm0PX4ZCpsBAxyz123 for +351 912 345 678, Bearer abc.def-ghi, url?access_token=zzz&x=1', ['EAAGm0PX4ZCpsBAxyz123']);

        $this->assertStringNotContainsString('EAAGm0PX4ZCpsBAxyz123', $text);
        $this->assertStringNotContainsString('912', $text);
        $this->assertStringNotContainsString('abc.def-ghi', $text);
        $this->assertStringNotContainsString('zzz', $text);
        $this->assertStringContainsString('[redacted]', $text);
        $this->assertSame(10, mb_strlen(Redactor::scrub(str_repeat('a', 50), [], 10)));
    }

    /**
     * E.164 and digits.
     */
    public function testPhoneNumber(): void {
        $this->assertSame('351912345678', PhoneNumber::digits('+351 912 345 678'));
        $this->assertSame('351912345678', PhoneNumber::digits('00351912345678'));
        $this->assertSame('+351912345678', PhoneNumber::e164('351912345678'));
        $this->assertSame('', PhoneNumber::e164(''));
    }

}

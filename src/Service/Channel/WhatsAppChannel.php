<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Service\Channel;

use Notify\Core\ChannelInterface;
use Notify\Core\NonRetryableChannelException;
use Notify\Core\NotificationDefinition;
use Notify\Core\RecipientAddress;
use Notify\Core\RetryableChannelException;
use Notify\Core\SendReceipt;
use Notify\Messaging\DeliveryError;
use Notify\Messaging\PhoneNumber;
use Notify\Service\DeliveryUpdates;
use Notify\WhatsApp\ProviderRegistry;
use Notify\WhatsApp\TemplateMessage;
use Notify\WhatsApp\WhatsAppProviderInterface;
use Throwable;

/**
 * WhatsApp channel: an approved template message through the configured
 * provider (`Notify.whatsapp`, Notify\WhatsApp\ProviderRegistry).
 *
 * The payload comes from `{event}/whatsapp/{locale}/template.json`
 * (ChannelPayloadRenderer::renderWhatsApp): the template's name and language,
 * its body parameters in order, the URL buttons' suffixes and the quick
 * replies' payloads by button index, and its pricing category. The phone is
 * `RecipientAddress::$phone`, in E.164.
 *
 * The answer is a SendReceipt that awaits confirmation: the provider's
 * webhook says later whether it was delivered or read
 * (Notify\Service\DeliveryUpdates), and a fallback chain waits for it. The
 * estimated cost comes from `Notify.whatsapp.estimatedCostMills` by category.
 */
final class WhatsAppChannel implements ChannelInterface {

    /**
     * Provider, built from the configuration on first use.
     *
     * @var \Notify\WhatsApp\WhatsAppProviderInterface|null
     */
    private ?WhatsAppProviderInterface $provider;

    /**
     * Constructor.
     *
     * @param \Notify\WhatsApp\WhatsAppProviderInterface|null $provider Provider (default: the configured one).
     */
    public function __construct(?WhatsAppProviderInterface $provider = null) {
        $this->provider = $provider;
    }

    /**
     * @inheritDoc
     */
    public function name(): string {
        return 'whatsapp';
    }

    /**
     * @inheritDoc
     *
     * @throws NonRetryableChannelException When the phone, the template or the configuration make sending impossible.
     * @throws RetryableChannelException When the provider may accept it later.
     */
    public function sendNow(RecipientAddress $to, array $payload, NotificationDefinition $definition, array $context): SendReceipt {
        $phone = PhoneNumber::e164((string)($to->phone ?? ''));
        if ($phone === '') {
            throw new NonRetryableChannelException('Missing recipient phone.', 'whatsapp', 'missing_recipient');
        }
        $name = trim((string)($payload['name'] ?? ''));
        $language = trim((string)($payload['language'] ?? ''));
        if ($name === '' || $language === '') {
            throw new NonRetryableChannelException('WhatsApp template without a name or a language.', 'whatsapp', DeliveryError::TEMPLATE);
        }

        try {
            $provider = $this->provider ??= ProviderRegistry::fromConfig();
            $message = new TemplateMessage(
                $phone,
                $name,
                $language,
                (array)($payload['body'] ?? []),
                (array)($payload['url_buttons'] ?? []),
                !empty($context['delivery_id']) ? 'notify-' . (int)$context['delivery_id'] : $definition->key,
                (array)($payload['quick_replies'] ?? [])
            );
            $sent = $provider->sendTemplate($message);
        } catch (NonRetryableChannelException|RetryableChannelException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RetryableChannelException($exception->getMessage(), 'whatsapp', DeliveryError::UNKNOWN, $exception);
        }
        $category = (string)($payload['category'] ?? 'utility');

        return new SendReceipt($sent->messageId, $provider->name(), 1, $category, DeliveryUpdates::costOf('whatsapp', $category), true);
    }

}

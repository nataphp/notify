<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp;

use Nata\Core\Configure;
use Notify\Core\NonRetryableChannelException;
use Notify\Messaging\DeliveryError;
use Notify\Sms\Http\HttpTransportInterface;
use Notify\WhatsApp\Provider\FakeProvider;
use Notify\WhatsApp\Provider\GuardedProvider;
use Notify\WhatsApp\Provider\MetaCloudProvider;

/**
 * Creates the WhatsApp providers by name, from `Notify.whatsapp`:
 * - provider: "meta", "fake", or "off" / empty (WhatsApp is off);
 * - providers.{name}: that provider's settings (a `className` picks any
 *   WhatsAppProviderInterface, built with `new $className($config, $http)`);
 * - allowedRecipients: the only numbers that may receive (development);
 * - restrictRecipients: when true, only those (and none with an empty list).
 * With a list or the restriction, the provider is wrapped in a GuardedProvider.
 *
 * @example
 * if (ProviderRegistry::isEnabled()) {
 *     $provider = ProviderRegistry::fromConfig();
 * }
 */
final class ProviderRegistry {

    /**
     * Built-in providers.
     *
     * @var array<string,class-string<\Notify\WhatsApp\WhatsAppProviderInterface>>
     */
    const BUILT_IN = [
        'meta' => MetaCloudProvider::class,
        'fake' => FakeProvider::class,
    ];

    /**
     * The values of `provider` that turn WhatsApp off.
     */
    const OFF = ['', 'off', 'none', '0', 'false'];

    /**
     * Whether a provider is chosen (WhatsApp is on).
     *
     * @return bool True unless `Notify.whatsapp.provider` is off or empty.
     */
    public static function isEnabled(): bool {
        return !in_array(self::_name(), self::OFF, true);
    }

    /**
     * The active provider, from the configuration.
     *
     * @param \Notify\Sms\Http\HttpTransportInterface|null $http HTTP transport (tests).
     * @return \Notify\WhatsApp\WhatsAppProviderInterface Provider (guarded when there is an allowed list).
     * @throws \Notify\Core\NonRetryableChannelException When WhatsApp is off or the provider is unknown.
     */
    public static function fromConfig(?HttpTransportInterface $http = null): WhatsAppProviderInterface {
        $name = self::_name();
        if (in_array($name, self::OFF, true)) {
            throw new NonRetryableChannelException('WhatsApp is off (Notify.whatsapp.provider).', 'whatsapp', DeliveryError::MISCONFIGURED);
        }
        $provider = self::create($name, (array)Configure::read('Notify.whatsapp.providers.' . $name), $http);
        $allowed = array_values(array_filter(array_map('trim', (array)(Configure::read('Notify.whatsapp.allowedRecipients') ?? []))));
        if ($allowed !== [] || (bool)Configure::read('Notify.whatsapp.restrictRecipients')) {
            $provider = new GuardedProvider($provider, $allowed);
        }

        return $provider;
    }

    /**
     * Create a provider.
     *
     * @param string $name Provider name.
     * @param array<string,mixed> $config Its settings (a `className` picks a custom provider).
     * @param \Notify\Sms\Http\HttpTransportInterface|null $http HTTP transport (tests).
     * @return \Notify\WhatsApp\WhatsAppProviderInterface Provider.
     * @throws \Notify\Core\NonRetryableChannelException When the name or the class is unknown.
     */
    public static function create(string $name, array $config = [], ?HttpTransportInterface $http = null): WhatsAppProviderInterface {
        $name = strtolower($name);
        $className = (string)($config['className'] ?? (self::BUILT_IN[$name] ?? ''));
        if ($className === '' || !class_exists($className) || !is_subclass_of($className, WhatsAppProviderInterface::class)) {
            throw new NonRetryableChannelException(sprintf('Unknown WhatsApp provider "%s".', $name), 'whatsapp', DeliveryError::MISCONFIGURED);
        }
        unset($config['className']);

        return new $className($config, $http);
    }

    /**
     * The configured provider name.
     *
     * @return string Lower-case name.
     */
    private static function _name(): string {
        return strtolower(trim((string)Configure::read('Notify.whatsapp.provider')));
    }

}

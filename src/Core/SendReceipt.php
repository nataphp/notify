<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Core;

/**
 * What a channel knows once a provider accepted a message, beyond its id.
 *
 * A channel may return this from `sendNow()` instead of a plain transport id;
 * the bus and the worker store it on the ledger row:
 * - `provider`: the gateway or provider that took it (smsonline, meta…);
 * - `units`: the billed units (SMS segments; 1 per WhatsApp message);
 * - `pricingCategory` and `costMills`: the provider's category and the estimated cost;
 * - `awaitsConfirmation`: the provider will confirm the delivery later (a
 *   webhook or a delivery report). In a fallback chain, a delivery that awaits
 *   confirmation holds the next one until it is confirmed or the wait passes;
 *   one that does not (email, web push) counts as delivered once sent.
 */
final class SendReceipt {

    /**
     * Constructor.
     *
     * @param string|null $transportId The provider's id of the message.
     * @param string|null $provider Provider name.
     * @param int $units Billed units.
     * @param string|null $pricingCategory Provider pricing category.
     * @param int $costMills Estimated cost, thousandths of the currency unit.
     * @param bool $awaitsConfirmation Whether the provider confirms the delivery later.
     */
    public function __construct(
        public readonly ?string $transportId,
        public readonly ?string $provider = null,
        public readonly int $units = 0,
        public readonly ?string $pricingCategory = null,
        public readonly int $costMills = 0,
        public readonly bool $awaitsConfirmation = false,
    ) {}

    /**
     * The ledger columns of a channel's answer.
     *
     * @param string|SendReceipt|null $result What `sendNow()` returned.
     * @return array<string,mixed> Columns (transport_id, provider, units, pricing_category, cost_mills) and, under '_awaits', the confirmation flag.
     */
    public static function columns(string|SendReceipt|null $result): array {
        if (!$result instanceof SendReceipt) {
            return ['transport_id' => $result !== null ? (string)$result : null, '_awaits' => false];
        }

        return [
            'transport_id' => $result->transportId,
            'provider' => $result->provider,
            'units' => $result->units,
            'pricing_category' => $result->pricingCategory,
            'cost_mills' => $result->costMills,
            '_awaits' => $result->awaitsConfirmation,
        ];
    }

}

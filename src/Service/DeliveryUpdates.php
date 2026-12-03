<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Service;

use DateTimeImmutable;
use DateTimeZone;
use Nata\Core\Configure;
use Nata\ORM\TableRegistry;
use Notify\Messaging\DeliveryEvent;
use Notify\Messaging\DeliveryStatus;

/**
 * What a provider says after sending (a WhatsApp webhook, an SMS delivery
 * report), applied to the ledger row of the message.
 *
 * The row is found by its transport id (the provider's message id), or given
 * by id. A state never goes back (DeliveryStatus::supersedes: nothing undoes
 * a delivery); "read" also marks it delivered; "failed" keeps the
 * normalized reason and the provider's detail. The pricing category, when
 * the event has one, sets the estimated cost (`Notify.{channel}.estimatedCostMills`,
 * 0 when not billable).
 */
final class DeliveryUpdates {

    /**
     * Apply an event to the row of its message.
     *
     * @param DeliveryEvent $event Event.
     * @param string|null $channel Only rows of this channel.
     * @param DateTimeImmutable|null $now Now (when the event has no time).
     * @return object|null The row, with the new values, when one matched and something changed.
     */
    public function apply(DeliveryEvent $event, ?string $channel = null, ?DateTimeImmutable $now = null): ?object {
        $conditions = ['transport_id' => $event->providerMessageId];
        if ($channel !== null) {
            $conditions['channel'] = $channel;
        }
        $row = TableRegistry::get('Notify.NotificationDeliveries')->find()->where($conditions)->order(['id' => 'DESC'])->first();

        return $row ? $this->applyTo($row, $event, $now) : null;
    }

    /**
     * Apply an event to a given row.
     *
     * @param object $row Ledger row.
     * @param DeliveryEvent $event Event.
     * @param DateTimeImmutable|null $now Now (when the event has no time).
     * @return object|null The row, with the new values, when something changed.
     */
    public function applyTo(object $row, DeliveryEvent $event, ?DateTimeImmutable $now = null): ?object {
        $current = (string)$row->status;
        if (!in_array($current, ['sent', 'delivered', 'read', 'failed'], true)) {
            // Not sent (yet): nothing a provider can say about it.
            return null;
        }
        $fields = [];
        if ($event->pricingCategory !== null) {
            $fields['pricing_category'] = mb_substr($event->pricingCategory, 0, 20);
            $fields['cost_mills'] = $event->billable === false ? 0 : self::costOf((string)$row->channel, $event->pricingCategory);
        }
        if (DeliveryStatus::supersedes($event->status, $current)) {
            $at = $event->occurredAt !== null
                ? (new DateTimeImmutable('@' . $event->occurredAt))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s')
                : ($now ?? new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $fields['status'] = $event->status;
            if ($event->status === DeliveryStatus::DELIVERED) {
                $fields['delivered_at'] = $at;
            } elseif ($event->status === DeliveryStatus::READ) {
                $fields['read_at'] = $at;
                if (empty($row->delivered_at)) {
                    $fields['delivered_at'] = $at;
                }
            }
            if (DeliveryStatus::isDelivered($event->status)) {
                // A delivery after a reported failure: the failure no longer holds.
                $fields['reason'] = null;
                $fields['last_error'] = null;
                $fields['failed_at'] = null;
            } elseif ($event->status === DeliveryStatus::FAILED) {
                $fields['failed_at'] = $at;
                $fields['reason'] = $event->error;
                $fields['last_error'] = trim($event->error . ': ' . (string)$event->errorDetail, ': ');
            }
        }
        if ($fields === []) {
            return null;
        }
        TableRegistry::get('Notify.NotificationDeliveries')->updateAll($fields, ['id' => (int)$row->id]);
        foreach ($fields as $field => $value) {
            $row->{$field} = $value;
        }

        return $row;
    }

    /**
     * The estimated cost of one message of a channel and pricing category.
     *
     * @param string $channel Channel.
     * @param string|null $category Pricing category.
     * @return int Thousandths of the currency unit.
     */
    public static function costOf(string $channel, ?string $category): int {
        $costs = (array)Configure::read('Notify.' . $channel . '.estimatedCostMills');

        return max(0, (int)($costs[(string)$category] ?? 0));
    }

}

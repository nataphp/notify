<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Messaging;

/**
 * The normalized states of a message sent through a provider (SMS gateway,
 * WhatsApp…), whatever words the provider uses.
 *
 * sent → delivered → read, or failed. A report never undoes a delivery:
 * supersedes() says whether a new state replaces the stored one (reports can
 * arrive out of order, and a provider may repeat them).
 */
final class DeliveryStatus {

    /**
     * Accepted by the provider and handed on (not yet on the phone).
     */
    const SENT = 'sent';

    /**
     * On the recipient's phone.
     */
    const DELIVERED = 'delivered';

    /**
     * Opened by the recipient (WhatsApp).
     */
    const READ = 'read';

    /**
     * Never reached the phone.
     */
    const FAILED = 'failed';

    /**
     * Every state.
     */
    const ALL = [self::SENT, self::DELIVERED, self::READ, self::FAILED];

    /**
     * Order of the states that move forward.
     */
    const RANK = [self::SENT => 1, self::DELIVERED => 2, self::READ => 3];

    /**
     * Whether a state is one of ALL.
     *
     * @param string $status State.
     * @return bool True when known.
     */
    public static function isValid(string $status): bool {
        return in_array($status, self::ALL, true);
    }

    /**
     * Whether a state reached the phone (delivered or read).
     *
     * @param string|null $status State.
     * @return bool True when delivered or read.
     */
    public static function isDelivered(?string $status): bool {
        return $status === self::DELIVERED || $status === self::READ;
    }

    /**
     * Whether a new state replaces the stored one: a later step replaces an
     * earlier one, a failure replaces only "sent", and nothing replaces a
     * delivery but "read".
     *
     * @param string $new Reported state.
     * @param string|null $current Stored state (null: none yet).
     * @return bool True when the new state is to be kept.
     */
    public static function supersedes(string $new, ?string $current): bool {
        if (!self::isValid($new)) {
            return false;
        }
        if ($current === null || $current === '') {
            return true;
        }
        if ($new === self::FAILED) {
            return $current === self::SENT;
        }
        if ($current === self::FAILED) {
            return self::isDelivered($new);
        }

        return (self::RANK[$new] ?? 0) > (self::RANK[$current] ?? 0);
    }

}

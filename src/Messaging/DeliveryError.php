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
 * The normalized reasons a message was refused or not delivered, whatever
 * codes the provider uses. They are the `reason` of the channel exceptions
 * (Notify\Core\RetryableChannelException, NonRetryableChannelException) and
 * of a failed DeliveryEvent, so the app decides on them without knowing the
 * provider (e.g. fall back to SMS when the number is not on WhatsApp).
 */
final class DeliveryError {

    /**
     * The number cannot receive on this channel (no WhatsApp account).
     */
    const NOT_ON_CHANNEL = 'not_on_channel';

    /**
     * Too many messages; it may work later.
     */
    const RATE_LIMITED = 'rate_limited';

    /**
     * A failure on the provider's side or the network; it may work later.
     */
    const TEMPORARY = 'temporary';

    /**
     * Bad, expired or insufficient credentials.
     */
    const AUTH = 'auth';

    /**
     * No balance, or a payment problem on the account.
     */
    const NO_CREDIT = 'no_credit';

    /**
     * The template does not exist, is paused or disabled, or the parameters do not match it.
     */
    const TEMPLATE = 'template';

    /**
     * A free-form message outside the window in which the recipient last wrote.
     */
    const WINDOW_CLOSED = 'window_closed';

    /**
     * The recipient is not allowed: not in the allowed list (development) or
     * not one of the test numbers of the provider's account.
     */
    const NOT_ALLOWED = 'recipient_not_allowed';

    /**
     * The provider refused the message for good (invalid number, parameters…).
     */
    const REJECTED = 'rejected';

    /**
     * Missing configuration on our side.
     */
    const MISCONFIGURED = 'misconfigured';

    /**
     * Anything else.
     */
    const UNKNOWN = 'unknown';

    /**
     * The reasons worth trying again.
     */
    const RETRYABLE = [self::RATE_LIMITED, self::TEMPORARY];

    /**
     * Whether a reason may pass with a retry.
     *
     * @param string|null $error Reason.
     * @return bool True for RATE_LIMITED and TEMPORARY.
     */
    public static function isRetryable(?string $error): bool {
        return in_array($error, self::RETRYABLE, true);
    }

}

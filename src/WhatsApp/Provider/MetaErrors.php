<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp\Provider;

use Notify\Messaging\DeliveryError;

/**
 * Meta's error codes (Graph API and WhatsApp Cloud API), as DeliveryError
 * reasons. Used for the errors of a send (the API's answer) and for the
 * errors of a failed status in a webhook.
 *
 * @see https://developers.facebook.com/docs/whatsapp/cloud-api/support/error-codes
 */
final class MetaErrors {

    /**
     * Codes with a known reason.
     */
    const CODES = [
        // Authorization and permissions.
        0 => DeliveryError::AUTH,
        3 => DeliveryError::AUTH,
        10 => DeliveryError::AUTH,
        190 => DeliveryError::AUTH,
        131005 => DeliveryError::AUTH,
        131031 => DeliveryError::AUTH,
        // Throttling.
        4 => DeliveryError::RATE_LIMITED,
        80007 => DeliveryError::RATE_LIMITED,
        130429 => DeliveryError::RATE_LIMITED,
        131048 => DeliveryError::RATE_LIMITED,
        131056 => DeliveryError::RATE_LIMITED,
        // Meta's side, or the network.
        1 => DeliveryError::TEMPORARY,
        2 => DeliveryError::TEMPORARY,
        131000 => DeliveryError::TEMPORARY,
        131016 => DeliveryError::TEMPORARY,
        133004 => DeliveryError::TEMPORARY,
        // The recipient.
        131026 => DeliveryError::NOT_ON_CHANNEL,
        131030 => DeliveryError::NOT_ALLOWED,
        131047 => DeliveryError::WINDOW_CLOSED,
        131021 => DeliveryError::REJECTED,
        131049 => DeliveryError::REJECTED,
        131050 => DeliveryError::REJECTED,
        // Payment.
        131042 => DeliveryError::NO_CREDIT,
        // Templates and their parameters.
        132000 => DeliveryError::TEMPLATE,
        132001 => DeliveryError::TEMPLATE,
        132005 => DeliveryError::TEMPLATE,
        132007 => DeliveryError::TEMPLATE,
        132012 => DeliveryError::TEMPLATE,
        132015 => DeliveryError::TEMPLATE,
        132016 => DeliveryError::TEMPLATE,
        132068 => DeliveryError::TEMPLATE,
        132069 => DeliveryError::TEMPLATE,
        // The request.
        100 => DeliveryError::REJECTED,
        131008 => DeliveryError::REJECTED,
        131009 => DeliveryError::REJECTED,
        131051 => DeliveryError::REJECTED,
        131052 => DeliveryError::REJECTED,
        131053 => DeliveryError::REJECTED,
        // The business number.
        133000 => DeliveryError::MISCONFIGURED,
        133010 => DeliveryError::MISCONFIGURED,
    ];

    /**
     * The reason of a Meta error.
     *
     * @param int|string|null $code Meta's error code.
     * @param int $httpStatus HTTP status of the answer (0 for a webhook status).
     * @return string A DeliveryError.
     */
    public static function reason($code, int $httpStatus = 0): string {
        if ($code !== null && $code !== '' && isset(self::CODES[(int)$code])) {
            return self::CODES[(int)$code];
        }
        if ($code !== null && $code !== '' && (int)$code >= 200 && (int)$code <= 299) {
            return DeliveryError::AUTH;
        }
        if ($httpStatus === 401 || $httpStatus === 403) {
            return DeliveryError::AUTH;
        }
        if ($httpStatus === 429) {
            return DeliveryError::RATE_LIMITED;
        }
        if ($httpStatus === 0 && ($code === null || $code === '')) {
            return DeliveryError::TEMPORARY;
        }
        if ($httpStatus >= 500) {
            return DeliveryError::TEMPORARY;
        }
        if ($httpStatus >= 400) {
            return DeliveryError::REJECTED;
        }

        return DeliveryError::UNKNOWN;
    }

}

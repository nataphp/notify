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
 * The two forms of an international number the providers use: E.164 with the
 * plus ("+351912345678", what apps store) and digits only ("351912345678",
 * what WhatsApp sends and expects).
 */
final class PhoneNumber {

    /**
     * Digits only, without the plus, spaces or the "00" prefix.
     *
     * @param string $number Number in any of the two forms.
     * @return string Digits ("" when there are none).
     */
    public static function digits(string $number): string {
        $digits = (string)preg_replace('/\D+/', '', $number);
        if (str_starts_with(trim($number), '00')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /**
     * E.164 with the plus.
     *
     * @param string $number Number in any of the two forms.
     * @return string "+{digits}" ("" when there are no digits).
     */
    public static function e164(string $number): string {
        $digits = self::digits($number);

        return $digits === '' ? '' : '+' . $digits;
    }

}

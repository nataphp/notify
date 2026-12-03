<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\WhatsApp;

use RuntimeException;

/**
 * A webhook whose signature does not match its body (or that came with none,
 * or with no app secret configured to check it). The app answers 403 and
 * keeps nothing from it.
 */
final class InvalidSignatureException extends RuntimeException {}

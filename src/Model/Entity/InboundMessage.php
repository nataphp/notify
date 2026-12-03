<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push, SMS, WhatsApp) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Model\Entity;

/**
 * The metadata of one message someone sent (never its text).
 */
class InboundMessage extends App {}

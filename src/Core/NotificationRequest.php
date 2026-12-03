<?php
/**
 * Notify plugin (NataPHP).
 *
 * Shared notification delivery (in-app, email, web push) with outbox fallback.
 *
 * @package Notify
 */
namespace Notify\Core;

use DateTimeImmutable;
use Nata\Email\Address;
use Nata\Email\AddressCollection;
use Nata\ORM\Entity;

/**
 * Value object representing a single notification send/queue request.
 *
 * A request selects a notification definition (by key), a target user, a set of template variables,
 * and optionally any per-send overrides of the definition's own settings.
 *
 * Every override distinguishes "not specified" (null, so the definition and then
 * the global config decide) from an explicit value — including the explicit
 * disabling of a feature, which is why `dedupeKey` and `silentHours` accept
 * `false` rather than treating null as "off".
 *
 * @example
 * $request = new NotificationRequest(
 *     'shift.assigned',
 *     $recipient,
 *     ['shift' => ['id' => 123], 'clinic' => ['name' => 'Downtown Clinic']],
 *     ['email', 'push']
 * );
 */
final class NotificationRequest {
    /**
     * @param array<string,mixed> $vars
     * @param array<int,string>|null $channels
     * @param int|null $ttl Push TTL override in seconds; null defers to the definition.
     * @param string|callable(array<string,mixed>):string|false|null $dedupeKey Key override;
     *   `false` disables dedupe for this send, null defers to the definition.
     * @param array{start?:string,end?:string,timezone?:string}|false|null $silentHours Window
     *   override; `false` ignores silent hours for this send, null defers to the definition
     *   and global config.
     * @param string|null $appName Fallback push title for this send — used only when the push
     *   template renders no title. Null defers to `Notify.push.appName`.
     * @param array<string,string> $headers Extra email headers (e.g. List-Unsubscribe); email only.
     * @param string|null $smsSender SMS sender ID for this send; null defers to `Notify.sms.sender`. sms only.
     * @param int|null $scopeId The app's tenant (e.g. an establishment), stored on the rows for its use and cost.
     * @param string|null $contextModel What the message is about (e.g. "Appointments").
     * @param int|null $contextId Its id.
     * @param string|null $reference The app's own reference, stored and indexed (e.g. the one in signed button payloads).
     * @param array<int,string> $fallback Channels that form a fallback chain, in order: each is held until the one
     *   before it fails, is skipped, or is not confirmed within the wait (see Notify\Service\FallbackReleaser).
     * @param int|null $fallbackAfter A delivery id (of another request) the first fallback channel waits for.
     * @param int $fallbackWaitMinutes How long a sent delivery that awaits confirmation holds the next one.
     * @param DateTimeImmutable|null $releaseBy A held delivery is released by then at the latest.
     * @param DateTimeImmutable|null $expiresAt Not sent after this (skipped as expired).
     */
    public function __construct(
        public readonly string $definitionKey,
        public readonly Entity $recipient,
        public readonly array $vars = [],
        public readonly ?array $channels = null,
        public readonly ?string $url = null,
        public readonly ?string $logo = null,
        public readonly ?string $icon = null,
        public readonly ?string $badge = null,
        public readonly ?string $locale = null,
        public readonly string|Address|null $from = null,
        public readonly string|Address|null $replyTo = null,
        public readonly string|Address|null $sender = null,
        public readonly string|Address|AddressCollection|null $cc = null,
        public readonly string|Address|AddressCollection|null $bcc = null,
        public readonly ?int $ttl = null,
        public readonly mixed $dedupeKey = null,
        public readonly array|false|null $silentHours = null,
        public readonly ?string $appName = null,
        public readonly array $headers = [],
        public readonly ?string $smsSender = null,
        public readonly ?int $scopeId = null,
        public readonly ?string $contextModel = null,
        public readonly ?int $contextId = null,
        public readonly ?string $reference = null,
        public readonly array $fallback = [],
        public readonly ?int $fallbackAfter = null,
        public readonly int $fallbackWaitMinutes = 30,
        public readonly ?DateTimeImmutable $releaseBy = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
    ) {}
}

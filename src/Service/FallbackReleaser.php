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
use DateTimeInterface;
use Nata\ORM\TableRegistry;
use Notify\Core\SilentHours;

/**
 * Releases or cancels the `held` rows of fallback chains
 * (`PendingNotification::fallback()`), run by the worker before it sends.
 *
 * A held row waits for the delivery it backs up (`fallback_of`, its
 * "primary"). decide() is the rule:
 * - the primary was delivered or read, or sent by a channel that does not
 *   confirm deliveries (email, web push): cancelled, and so is the rest of the
 *   chain;
 * - the primary failed, was skipped, or was cancelled for another reason:
 *   released now;
 * - the primary was sent by a channel that confirms deliveries (WhatsApp) and
 *   no confirmation came within the chain's wait: released;
 * - the primary is still waiting after RELEASE_AFTER_ATTEMPTS tries: released;
 * - `release_by` passed: released;
 * - otherwise it keeps waiting.
 * A held row past its `expires_at` is skipped as expired. A released row is
 * queued at once, or at the end of the send's silent hours.
 */
final class FallbackReleaser {

    /**
     * A primary still queued after this many attempts no longer holds its fallback.
     */
    public const RELEASE_AFTER_ATTEMPTS = 2;

    /**
     * Held rows looked at per run.
     */
    public const BATCH = 200;

    /**
     * Decide what happens to a held row.
     *
     * @param array{opts: array<string,mixed>} $held The held row's delivery options.
     * @param array{status: string, reason: ?string, attempts: int, sent_at: ?string, opts: array<string,mixed>}|null $primary The delivery it backs up (null when gone).
     * @param DateTimeImmutable $now Now.
     * @return array{0: string, 1: string} The action (keep, release, cancel, expire) and why.
     */
    public static function decide(array $held, ?array $primary, DateTimeImmutable $now): array {
        $opts = $held['opts'];
        if (!empty($opts['expires_at']) && new DateTimeImmutable((string)$opts['expires_at']) <= $now) {
            return ['expire', 'expired'];
        }
        if ($primary === null) {
            return ['release', 'primary_missing'];
        }
        $status = $primary['status'];
        if (in_array($status, ['delivered', 'read'], true)) {
            return ['cancel', 'primary_delivered'];
        }
        if ($status === 'sent') {
            if (empty($primary['opts']['awaits_confirmation'])) {
                return ['cancel', 'primary_delivered'];
            }
            $waitSeconds = max(0, (int)($opts['fallback_wait_minutes'] ?? 30)) * 60;
            $sentAt = $primary['sent_at'] !== null ? (new DateTimeImmutable((string)$primary['sent_at']))->getTimestamp() : 0;
            if ($now->getTimestamp() - $sentAt >= $waitSeconds) {
                return ['release', 'not_confirmed'];
            }

            return self::_byDeadline($opts, $now);
        }
        if ($status === 'cancelled') {
            return $primary['reason'] === 'primary_delivered' ? ['cancel', 'primary_delivered'] : ['release', 'primary_cancelled'];
        }
        if (in_array($status, ['failed', 'skipped'], true)) {
            return ['release', 'primary_' . $status];
        }
        if (in_array($status, ['queued', 'processing'], true) && $primary['attempts'] >= self::RELEASE_AFTER_ATTEMPTS) {
            return ['release', 'primary_retrying'];
        }

        return self::_byDeadline($opts, $now);
    }

    /**
     * Release or cancel the held rows whose primary decided.
     *
     * @param DateTimeImmutable|null $now Now.
     * @return array{released: int, cancelled: int, expired: int} What happened.
     */
    public function run(?DateTimeImmutable $now = null): array {
        $now = $now ?? new DateTimeImmutable('now');
        $deliveries = TableRegistry::get('Notify.NotificationDeliveries');
        $result = ['released' => 0, 'cancelled' => 0, 'expired' => 0];
        $held = $deliveries->find()
            ->where(['status' => 'held'])
            ->order(['id' => 'ASC'])
            ->limit(self::BATCH)
            ->all();
        foreach ($held as $row) {
            $primaryRow = !empty($row->fallback_of) ? $deliveries->find()->where(['id' => (int)$row->fallback_of])->first() : null;
            $primary = $primaryRow ? [
                'status' => (string)$primaryRow->status,
                'reason' => $primaryRow->reason !== null ? (string)$primaryRow->reason : null,
                'attempts' => (int)$primaryRow->attempts,
                'sent_at' => self::_timeString($primaryRow->sent_at),
                'opts' => self::_options($primaryRow->delivery_opts),
            ] : null;
            $opts = self::_options($row->delivery_opts);
            [$action, $reason] = self::decide(['opts' => $opts], $primary, $now);
            $nowString = $now->format('Y-m-d H:i:s');
            if ($action === 'release') {
                $available = is_array($opts['silent_hours'] ?? null) ? SilentHours::nextAllowedAt($opts['silent_hours'], $now) : null;
                $deliveries->updateAll(
                    ['status' => 'queued', 'reason' => $reason, 'available_at' => ($available ?? $now)->format('Y-m-d H:i:s')],
                    ['id' => (int)$row->id, 'status' => 'held']
                );
                $result['released']++;
            } elseif ($action === 'cancel') {
                $deliveries->updateAll(
                    ['status' => 'cancelled', 'reason' => $reason, 'processed_at' => $nowString],
                    ['id' => (int)$row->id, 'status' => 'held']
                );
                $result['cancelled']++;
            } elseif ($action === 'expire') {
                $deliveries->updateAll(
                    ['status' => 'skipped', 'reason' => $reason, 'processed_at' => $nowString],
                    ['id' => (int)$row->id, 'status' => 'held']
                );
                $result['expired']++;
            }
        }

        return $result;
    }

    /**
     * Keep waiting, unless the chain's `release_by` passed.
     *
     * @param array<string,mixed> $opts The held row's options.
     * @param DateTimeImmutable $now Now.
     * @return array{0: string, 1: string} Action and why.
     */
    private static function _byDeadline(array $opts, DateTimeImmutable $now): array {
        if (!empty($opts['release_by']) && new DateTimeImmutable((string)$opts['release_by']) <= $now) {
            return ['release', 'release_by'];
        }

        return ['keep', 'waiting'];
    }

    /**
     * A row's delivery options as an array.
     *
     * @param mixed $value JSON column value.
     * @return array<string,mixed> Options.
     */
    private static function _options($value): array {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }
        if (is_object($value)) {
            return json_decode((string)json_encode($value), true) ?: [];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * A stored datetime as 'Y-m-d H:i:s' (the app's database time).
     *
     * @param mixed $value DateTime or string.
     * @return string|null Value.
     */
    private static function _timeString($value): ?string {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value !== null && $value !== '' ? (string)$value : null;
    }

}

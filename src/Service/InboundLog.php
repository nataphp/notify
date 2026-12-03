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
use Nata\Core\Configure;
use Nata\ORM\TableRegistry;
use Notify\WhatsApp\InboundMessage;

/**
 * The metadata of what people send to the app's numbers
 * (`notify_inbound_messages`): never the text or the media, and the number
 * only as a keyed hash (phoneHash(), key `Notify.inbound.hashKey`, else the
 * security salt).
 *
 * record() writes a message once (the provider's id is unique, so its webhook
 * retries are ignored); the app then says what it took it for (mark()) and
 * whether it answered automatically, and repliedSince() keeps those answers
 * rare. purge() deletes what is older than a few days.
 *
 * A webhook should answer at once, so what takes longer (answering, acting
 * on a button) can wait in the row itself: record() with `$pending` (what the
 * app needs to do it later, e.g. the button's payload and the number to
 * answer, never the text) leaves it `pending`; the app claims those rows
 * (claimPending(), safe with several workers) and closes each with done(),
 * which empties the pending data.
 */
final class InboundLog {

    /**
     * Days kept by default.
     */
    public const KEEP_DAYS = 30;

    /**
     * A claimed row not closed after this many minutes is claimed again.
     */
    public const STUCK_MINUTES = 10;

    /**
     * Write a message's metadata, once.
     *
     * @param InboundMessage $message Message.
     * @param string $channel Channel (whatsapp).
     * @param string|null $provider Provider.
     * @param DateTimeImmutable|null $now When it arrived.
     * @param array<string,mixed>|null $pending What the app needs to handle it later (left `pending`), or null when nothing is left to do.
     * @return object|null The row, or null when the message was seen before.
     */
    public function record(InboundMessage $message, string $channel = 'whatsapp', ?string $provider = null, ?DateTimeImmutable $now = null, ?array $pending = null): ?object {
        $table = TableRegistry::get('Notify.InboundMessages');
        if ($table->find()->where(['provider_message_id' => $message->messageId])->count() > 0) {
            return null;
        }
        $row = $table->newEntity([
            'channel' => $channel,
            'provider' => $provider,
            'provider_message_id' => $message->messageId,
            'phone_hash' => self::phoneHash($message->from),
            'type' => mb_substr($message->type, 0, 20),
            'auto_replied' => 0,
            'status' => $pending !== null ? 'pending' : 'done',
            'payload' => $pending,
            'received_at' => ($now ?? new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);

        return $table->save($row) ?: null;
    }

    /**
     * Claim the rows left pending (and those claimed too long ago), oldest first.
     *
     * @param int $limit Most rows.
     * @param DateTimeImmutable|null $now Now.
     * @return array<int, object> The claimed rows, with their pending data in `payload`.
     */
    public function claimPending(int $limit = 50, ?DateTimeImmutable $now = null): array {
        $now = $now ?? new DateTimeImmutable('now');
        $table = TableRegistry::get('Notify.InboundMessages');
        $table->updateAll(
            ['status' => 'pending', 'claimed_at' => null],
            ['status' => 'processing', 'claimed_at <' => $now->modify('-' . self::STUCK_MINUTES . ' minutes')->format('Y-m-d H:i:s')]
        );
        $claimed = [];
        $candidates = $table->find()->where(['status' => 'pending'])->order(['id' => 'ASC'])->limit($limit)->all();
        foreach ($candidates as $row) {
            $won = $table->updateAll(['status' => 'processing', 'claimed_at' => $now->format('Y-m-d H:i:s')], ['id' => (int)$row->id, 'status' => 'pending']);
            if ($won > 0) {
                $row->payload = is_string($row->payload) ? json_decode($row->payload, true) : $row->payload;
                $claimed[] = $row;
            }
        }

        return $claimed;
    }

    /**
     * Close a claimed row: what it was taken for, and no pending data left.
     *
     * @param int $id Row id.
     * @param array{handled_as?: string, auto_replied?: bool, scope_id?: int|null, context_model?: string|null, context_id?: int|null} $fields Columns.
     * @param DateTimeImmutable|null $now Now.
     * @return void
     */
    public function done(int $id, array $fields = [], ?DateTimeImmutable $now = null): void {
        $this->mark($id, $fields + [
            'status' => 'done',
            'payload' => null,
            'claimed_at' => null,
            'processed_at' => ($now ?? new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Say what a message was taken for and what it is about.
     *
     * @param int $id Row id.
     * @param array{handled_as?: string, auto_replied?: bool, scope_id?: int|null, context_model?: string|null, context_id?: int|null} $fields Columns.
     * @return void
     */
    public function mark(int $id, array $fields): void {
        if (isset($fields['auto_replied'])) {
            $fields['auto_replied'] = $fields['auto_replied'] ? 1 : 0;
        }
        TableRegistry::get('Notify.InboundMessages')->updateAll($fields, ['id' => $id]);
    }

    /**
     * Whether a number already got an automatic answer since a moment.
     *
     * @param string $phone E.164.
     * @param DateTimeImmutable $since Moment.
     * @return bool True when it did.
     */
    public function repliedSince(string $phone, DateTimeImmutable $since): bool {
        return TableRegistry::get('Notify.InboundMessages')->find()
            ->where([
                'phone_hash' => self::phoneHash($phone),
                'auto_replied' => 1,
                'received_at >=' => $since->format('Y-m-d H:i:s'),
            ])
            ->count() > 0;
    }

    /**
     * Delete the metadata older than some days.
     *
     * @param int $days Days kept.
     * @param DateTimeImmutable|null $now Now.
     * @return int Rows deleted.
     */
    public function purge(int $days = self::KEEP_DAYS, ?DateTimeImmutable $now = null): int {
        $before = ($now ?? new DateTimeImmutable('now'))->modify('-' . max(0, $days) . ' days')->format('Y-m-d H:i:s');

        return (int)TableRegistry::get('Notify.InboundMessages')->deleteAll(['received_at <' => $before]);
    }

    /**
     * The keyed hash of a number.
     *
     * @param string $phone E.164.
     * @return string 64 hex characters.
     */
    public static function phoneHash(string $phone): string {
        $key = (string)(Configure::read('Notify.inbound.hashKey') ?: Configure::read('Security.salt'));

        return hash_hmac('sha256', 'notify-inbound|' . $phone, $key);
    }

}

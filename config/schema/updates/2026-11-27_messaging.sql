-- Notify 1.2: messaging (WhatsApp, SMS delivery reports, fallback chains).
-- The ledger keeps what the provider confirmed after sending, the app's
-- tenant, context and reference, the billed units and estimated cost, and the
-- fallback link; incoming messages are kept as metadata.
--
-- Apply by hand before deploying an app on this version.

ALTER TABLE `notify_notification_deliveries`
  MODIFY `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'queued|processing|held|sent|delivered|read|failed|skipped|cancelled',
  MODIFY `read_at` datetime NULL DEFAULT NULL COMMENT 'in_app: read in the bell; whatsapp: the read receipt',
  ADD COLUMN `delivered_at` datetime NULL DEFAULT NULL COMMENT 'Delivery confirmed by the provider (webhook or delivery report)' AFTER `read_at`,
  ADD COLUMN `scope_id` int UNSIGNED NULL DEFAULT NULL COMMENT 'The app''s tenant (e.g. the establishment), for its use and cost' AFTER `delivered_at`,
  ADD COLUMN `context_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'What the message is about (e.g. Appointments)' AFTER `scope_id`,
  ADD COLUMN `context_id` int UNSIGNED NULL DEFAULT NULL AFTER `context_model`,
  ADD COLUMN `reference` varchar(64) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'The app''s reference (e.g. the one in signed button payloads)' AFTER `context_id`,
  ADD COLUMN `provider` varchar(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'Gateway or provider that took it (smsonline, meta…)' AFTER `reference`,
  ADD COLUMN `units` smallint UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Billed units (SMS segments; 1 per WhatsApp message)' AFTER `provider`,
  ADD COLUMN `pricing_category` varchar(20) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'Provider pricing category (WhatsApp: utility, service…)' AFTER `units`,
  ADD COLUMN `cost_mills` int UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Estimated cost in thousandths of the currency unit' AFTER `pricing_category`,
  ADD COLUMN `fallback_of` int UNSIGNED NULL DEFAULT NULL COMMENT 'held until this delivery fails or is not confirmed in time (Notify fallback chain)' AFTER `cost_mills`,
  ADD INDEX `idx_transport`(`transport_id` ASC),
  ADD INDEX `idx_fallback`(`fallback_of` ASC),
  ADD INDEX `idx_scope_channel_sent`(`scope_id` ASC, `channel` ASC, `sent_at` ASC),
  ADD INDEX `idx_context`(`context_model` ASC, `context_id` ASC),
  ADD INDEX `idx_reference`(`reference` ASC);

-- ----------------------------
-- Messages people send to the app's numbers (WhatsApp), as metadata only:
-- never the text or the media, and the number as a keyed hash. Kept a few
-- days (Notify\Service\InboundLog::purge). The provider's id makes its webhook
-- retries harmless.
-- ----------------------------
CREATE TABLE IF NOT EXISTS `notify_inbound_messages`  (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `channel` varchar(20) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `provider` varchar(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL,
  `provider_message_id` varchar(190) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `phone_hash` char(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL COMMENT 'HMAC-SHA256 of the E.164 number',
  `type` varchar(20) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL COMMENT 'text, button, image, audio…',
  `scope_id` int UNSIGNED NULL DEFAULT NULL,
  `context_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  `context_id` int UNSIGNED NULL DEFAULT NULL,
  `handled_as` varchar(20) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'What the app took it for',
  `auto_replied` tinyint(1) NOT NULL DEFAULT 0,
  `status` varchar(10) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT 'done' COMMENT 'pending|processing|done (InboundLog::claimPending)',
  `payload` json NULL DEFAULT NULL COMMENT 'What the app needs to handle it later (never the text); emptied once done',
  `claimed_at` datetime NULL DEFAULT NULL,
  `processed_at` datetime NULL DEFAULT NULL,
  `received_at` datetime NOT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uniq_provider_message`(`provider_message_id` ASC) USING BTREE,
  INDEX `idx_phone_replied`(`phone_hash` ASC, `auto_replied` ASC, `received_at` ASC) USING BTREE,
  INDEX `idx_received`(`received_at` ASC) USING BTREE,
  INDEX `idx_status`(`status` ASC, `id` ASC) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci ROW_FORMAT = Dynamic;

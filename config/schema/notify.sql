/*
 Navicat Premium Dump SQL

 Source Server         : localhost
 Source Server Type    : MySQL
 Source Server Version : 80200 (8.2.0)
 Source Host           : localhost:3306
 Source Schema         : proescala

 Target Server Type    : MySQL
 Target Server Version : 80200 (8.2.0)
 File Encoding         : 65001

 Date: 07/05/2026 11:33:42
*/

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for notify_notification_deliveries
-- ----------------------------
CREATE TABLE IF NOT EXISTS `notify_notification_deliveries`  (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` char(36) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'queued|processing|held|sent|delivered|read|failed|skipped|cancelled',
  `reason` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
  `recipient_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_id` int UNSIGNED NOT NULL,
  `definition_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `dedupe_key` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  `attempts` smallint UNSIGNED NOT NULL DEFAULT 0,
  `vars` json NULL,
  `delivery_opts` json NULL,
  `rendered` json NULL,
  `transport_id` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  `claimed_at` datetime NULL DEFAULT NULL,
  `available_at` datetime NOT NULL COMMENT 'When is the row available for processing/dispatch',
  `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated` datetime NULL DEFAULT CURRENT_TIMESTAMP,
  `sent_at` datetime NULL DEFAULT NULL,
  `failed_at` datetime NULL DEFAULT NULL,
  `processed_at` datetime NULL DEFAULT NULL COMMENT 'Legacy/back-compat only: mirrors COALESCE(sent_at, failed_at)',
  `read_at` datetime NULL DEFAULT NULL COMMENT 'in_app: read in the bell; whatsapp: the read receipt',
  `delivered_at` datetime NULL DEFAULT NULL COMMENT 'Delivery confirmed by the provider (webhook or delivery report)',
  `scope_id` int UNSIGNED NULL DEFAULT NULL COMMENT 'The app''s tenant (e.g. the establishment), for its use and cost',
  `context_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL COMMENT 'What the message is about (e.g. Appointments)',
  `context_id` int UNSIGNED NULL DEFAULT NULL,
  `reference` varchar(64) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'The app''s reference (e.g. the one in signed button payloads)',
  `provider` varchar(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'Gateway or provider that took it (smsonline, meta…)',
  `units` smallint UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Billed units (SMS segments; 1 per WhatsApp message)',
  `pricing_category` varchar(20) CHARACTER SET ascii COLLATE ascii_general_ci NULL DEFAULT NULL COMMENT 'Provider pricing category (WhatsApp: utility, service…)',
  `cost_mills` int UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Estimated cost in thousandths of the currency unit',
  `fallback_of` int UNSIGNED NULL DEFAULT NULL COMMENT 'held until this delivery fails or is not confirmed in time (Notify fallback chain)',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `idx_transport`(`transport_id` ASC) USING BTREE,
  INDEX `idx_fallback`(`fallback_of` ASC) USING BTREE,
  INDEX `idx_scope_channel_sent`(`scope_id` ASC, `channel` ASC, `sent_at` ASC) USING BTREE,
  INDEX `idx_context`(`context_model` ASC, `context_id` ASC) USING BTREE,
  INDEX `idx_reference`(`reference` ASC) USING BTREE,
  INDEX `idx_status_available`(`status` ASC, `available_at` ASC, `id` ASC) USING BTREE,
  INDEX `idx_recipient_dedupe`(`recipient_model` ASC, `recipient_id` ASC, `dedupe_key` ASC) USING BTREE,
  INDEX `idx_request`(`request_id` ASC) USING BTREE,
  INDEX `idx_inapp_list`(`recipient_model` ASC, `recipient_id` ASC, `channel` ASC, `created` ASC) USING BTREE,
  INDEX `idx_inapp_unread`(`recipient_model` ASC, `recipient_id` ASC, `channel` ASC, `read_at` ASC, `created` ASC) USING BTREE,
  CONSTRAINT `notify_notification_deliveries_chk_1` CHECK (json_valid(`vars`)),
  CONSTRAINT `notify_notification_deliveries_chk_2` CHECK (json_valid(`delivery_opts`)),
  CONSTRAINT `notify_notification_deliveries_chk_3` CHECK (json_valid(`rendered`))
) ENGINE = InnoDB AUTO_INCREMENT = 7 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci ROW_FORMAT = DYNAMIC;

-- ----------------------------
-- Table structure for notify_notification_preferences
-- ----------------------------
CREATE TABLE IF NOT EXISTS `notify_notification_preferences`  (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_id` int UNSIGNED NOT NULL,
  `definition_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 1,
  `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated` datetime NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uniq_recipient_key`(`recipient_model` ASC, `recipient_id` ASC, `definition_key` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 3 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for notify_push_subscriptions
-- ----------------------------
CREATE TABLE IF NOT EXISTS `notify_push_subscriptions`  (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient_model` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_id` int UNSIGNED NOT NULL,
  `endpoint` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `endpoint_hash` char(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `p256dh` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `auth` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uniq_endpoint_hash`(`endpoint_hash` ASC) USING BTREE,
  INDEX `idx_recipient_created`(`recipient_model` ASC, `recipient_id` ASC, `created` ASC) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 14 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_unicode_ci ROW_FORMAT = Dynamic;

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
SET FOREIGN_KEY_CHECKS = 1;

-- Migration: add group_chats and group_questions tables for Group Q&A & AI Agent integration.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS group_chats (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform         ENUM('telegram', 'bale') NOT NULL,
    group_uid        VARCHAR(64)  NOT NULL,       -- chat.id of the group/supergroup
    group_title      VARCHAR(255) NULL,
    is_active        BOOLEAN      NOT NULL DEFAULT TRUE,
    last_activity_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_platform_group (platform, group_uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS group_questions (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    platform         ENUM('telegram', 'bale') NOT NULL,
    group_uid        VARCHAR(64)  NOT NULL,       -- UID of the group where the question was asked
    group_title      VARCHAR(255) NULL,
    message_id       VARCHAR(64)  NULL,           -- incoming message_id from Telegram/Bale
    sender_user_id   VARCHAR(64)  NULL,
    sender_username  VARCHAR(191) NULL,
    sender_name      VARCHAR(191) NULL,
    raw_text         TEXT         NOT NULL,
    question_text    TEXT         NOT NULL,
    agent_endpoint   VARCHAR(512) NULL,
    agent_response   MEDIUMTEXT   NULL,
    reply_message_id VARCHAR(64)  NULL,
    status           ENUM('pending', 'processing', 'answered', 'failed') NOT NULL DEFAULT 'pending',
    error_message    TEXT         NULL,
    duration_ms      INT UNSIGNED NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at      DATETIME     NULL,

    UNIQUE KEY uq_platform_group_msg (platform, group_uid, message_id),
    INDEX idx_group_uid (platform, group_uid),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

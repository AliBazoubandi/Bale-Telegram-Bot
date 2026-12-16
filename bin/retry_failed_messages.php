<?php

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $db = Db::conn();

    // Recover claims left behind by a worker that was interrupted mid-request.
    $db->query(
        "UPDATE message_logs
         SET status = 'failed',
             retry_at = CASE
                 WHEN retry_count = 0 THEN DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                 WHEN retry_count = 1 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                 ELSE NULL
             END,
             retry_count = LEAST(retry_count + 1, 3),
             retry_started_at = NULL,
             error_message = CONCAT(COALESCE(error_message, ''), ' [retry worker recovered stale claim]')
         WHERE status = 'retrying' AND retry_started_at < DATE_SUB(NOW(), INTERVAL 60 MINUTE)"
    );

    $result = $db->query(
        "SELECT id
         FROM message_logs
         WHERE status = 'failed' AND retry_at IS NOT NULL AND retry_at <= NOW()
         ORDER BY retry_at ASC, id ASC
         LIMIT 50"
    );
    $messageIds = [];
    while ($row = $result->fetch_assoc()) {
        $messageIds[] = (int) $row['id'];
    }
    $result->free();

    $sender = new NotificationSender();
    foreach ($messageIds as $messageId) {
        try {
            $sender->retryMessageLog($messageId);
        } catch (Throwable $e) {
            error_log("[retry_failed_messages #{$messageId}] " . $e->getMessage());
        }
    }
} catch (Throwable $e) {
    error_log('[retry_failed_messages] ' . $e->getMessage());
    exit(1);
}

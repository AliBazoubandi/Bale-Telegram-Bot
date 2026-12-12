<?php

/**
 * Background CLI worker that processes a queued group_questions row:
 * calls the configured AgentClient endpoint and sends the reply back to the group.
 *
 * Usage: php bin/process_group_question.php <question_id> [base64_reply_to_text]
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require_once __DIR__ . '/../src/bootstrap.php';

$questionId = (int) ($argv[1] ?? 0);
if ($questionId <= 0) {
    exit(1);
}

$replyToText = null;
if (!empty($argv[2])) {
    $decoded = base64_decode((string) $argv[2], true);
    if ($decoded !== false && trim($decoded) !== '') {
        $replyToText = $decoded;
    }
}

try {
    $db = Db::conn();
    $stmt = $db->prepare('SELECT platform FROM group_questions WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $questionId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || empty($row['platform'])) {
        exit(0);
    }

    $handler = new GroupQuestionHandler((string) $row['platform']);
    $handler->processQuestionById($questionId, false, $replyToText);
} catch (Throwable $e) {
    error_log("[process_group_question #{$questionId}] " . $e->getMessage());
    exit(1);
}

<?php

require_once __DIR__ . '/src/bootstrap.php';

// Reject any update that does not carry our secret — via the
// X-Telegram-Bot-Api-Secret-Token header (or ?secret= for Bale).
// On mismatch: 403 and total silence (nothing is logged).
WebhookGuard::verify();

// Telegram sends the update as raw JSON in the POST body.
$update = json_decode(file_get_contents('php://input'), true);
if (!is_array($update)) {
    http_response_code(200);
    exit;
}

// Handle bot added/updated in a group (my_chat_member) even if there is no message
if (isset($update['my_chat_member']) && !isset($update['message'])) {
    try {
        (new GroupQuestionHandler('telegram'))->handleGroupUpdate($update);
    } catch (Throwable $e) {
        error_log('[telegram_webhook my_chat_member] ' . $e->getMessage());
    }
    http_response_code(200);
    exit;
}

$message  = $update['message'] ?? $update['edited_message'] ?? null;
$chat     = $message['chat'] ?? [];
$chatId   = $chat['id'] ?? null;
$text     = $message['text'] ?? ($message['caption'] ?? '');
$chatType = $chat['type'] ?? null;

if ($chatId === null) {
    // Not a plain text/contact message (sticker, edited message, etc.) — ignore.
    http_response_code(200);
    exit;
}

// Determine if this update originated from a group, supergroup, or channel
$isGroup = ($chatType !== null && $chatType !== 'private')
    || isset($chat['title'])
    || (is_numeric($chatId) && (int) $chatId < 0);

if ($isGroup) {
    try {
        (new GroupQuestionHandler('telegram'))->handleGroupUpdate($update);
    } catch (Throwable $e) {
        error_log('[telegram_webhook group] ' . $e->getMessage());
    }

    // Never pass group messages to private onboarding ConversationHandler
    http_response_code(200);
    exit;
}

// Extract user profile from the sender.
$from      = $message['from'] ?? [];
$username  = $from['username']   ?? null;
$firstName = $from['first_name'] ?? null;
$lastName  = $from['last_name']  ?? null;

// If the user tapped the "Share phone number" button, Telegram sends a
// 'contact' object instead of text. Only trust it if it's the sender's
// own contact card (Telegram allows forwarding someone else's contact too).
$contactPhone = null;
if (isset($message['contact']['phone_number'])) {
    $contactUserId = $message['contact']['user_id'] ?? null;
    $fromUserId    = $message['from']['id'] ?? null;

    if ($contactUserId !== null && $contactUserId === $fromUserId) {
        $contactPhone = $message['contact']['phone_number'];
    }
}

try {
    (new ConversationHandler('telegram'))->handle(
        (string) $chatId,
        $text,
        $contactPhone,
        $username,
        $firstName,
        $lastName,
        $chatType
    );
} catch (Throwable $e) {
    error_log('[telegram_webhook] ' . $e->getMessage());
}

http_response_code(200);


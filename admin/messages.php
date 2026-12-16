<?php

require_once __DIR__ . '/auth.php';

$db = Db::conn();
$msg = '';
$msgType = '';

// ── Handle Send Message Form Submission ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_message') {
    // CSRF check — reject forged/expired submissions before touching anything.
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['flash_msg'] = 'نشست شما منقضی شده است؛ دوباره تلاش کنید.';
        $_SESSION['flash_type'] = 'error';
        header('Location: messages.php');
        exit;
    }

    $phone          = trim($_POST['phone'] ?? '');
    $appId          = (int)($_POST['app_id'] ?? 0);
    $messageText    = trim($_POST['message'] ?? '');
    $link           = trim($_POST['link'] ?? '') ?: null;
    $attachmentUrl  = trim($_POST['attachment_url'] ?? '') ?: null;
    $attachmentType = trim($_POST['attachment_type'] ?? '') ?: null;

    $attachment = $attachmentUrl;

    // Handle direct file upload — validated by the shared AttachmentValidator
    // BEFORE move_uploaded_file(); failures surface as a loud Persian flash.
    $uploadErrorKey = null;
    if (isset($_FILES['attachment_file']) && $_FILES['attachment_file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $stored = AttachmentValidator::store($_FILES['attachment_file']);

        if ($stored['ok']) {
            $attachment = $stored['path'];
            if (in_array($stored['ext'], ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                $attachmentType = 'photo';
            } elseif ($stored['ext'] === 'pdf') {
                $attachmentType = 'document';
            }
        } else {
            $uploadErrorKey = $stored['error_key'];
        }
    }

    if ($phone === '' || $appId <= 0 || $messageText === '') {
        $msg = 'لطفاً شماره تلفن، اپلیکیشن و متن پیام را وارد کنید.';
        $msgType = 'error';
    } elseif ($uploadErrorKey !== null) {
        $msg = AttachmentValidator::adminErrorMessage($uploadErrorKey);
        $msgType = 'error';
    } elseif ($link !== null && (!filter_var($link, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $link))) {
        $msg = 'آدرس لینک باید یک آدرس اینترنتی معتبر با پروتکل http یا https باشد.';
        $msgType = 'error';
    } elseif ($attachmentUrl !== null && !AttachmentValidator::isAllowedRemoteUrl($attachmentUrl)) {
        // NOTE: checks the URL FIELD only — a successful file upload replaces
        // $attachment with a stored local path, which must not be rejected here.
        $msg = 'آدرس پیوست باید یک لینک معتبر با پروتکل http یا https باشد.';
        $msgType = 'error';
    } else {
        try {
            $sender = new NotificationSender();
            $results = $sender->sendToPhone($phone, $appId, $messageText, $link, $attachment, $attachmentType);

            $anySent = false;
            $errors = [];
            foreach ($results as $r) {
                if (($r['status'] ?? '') === 'sent') {
                    $anySent = true;
                } elseif (!empty($r['error'])) {
                    $errors[] = ($r['platform'] ? "{$r['platform']}: " : '') . $r['error'];
                } elseif (($r['status'] ?? '') === 'no_channel_linked') {
                    $errors[] = 'هیچ کانال تلگرام یا بله‌ای برای این شماره ثبت نشده است.';
                }
            }

            if ($anySent) {
                $maxChunks = 1;
                foreach ($results as $r) {
                    if (!empty($r['chunks']) && $r['chunks'] > $maxChunks) {
                        $maxChunks = (int) $r['chunks'];
                    }
                }
                $msg = ($maxChunks > 1)
                    ? "پیام با موفقیت در {$maxChunks} بخش متوالی ارسال شد."
                    : 'پیام با موفقیت ارسال شد.';
                $msgType = 'success';
            } else {
                $msg = 'ارسال پیام ناموفق بود: ' . implode(' | ', $errors);
                $msgType = 'error';
            }
        } catch (Throwable $e) {
            error_log((string) $e);
            $msg = 'خطای داخلی در ارسال پیام رخ داد.';
            $msgType = 'error';
        }
    }

    $_SESSION['flash_msg'] = $msg;
    $_SESSION['flash_type'] = $msgType;
    header('Location: messages.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'retry_message') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['flash_msg'] = 'نشست شما منقضی شده است؛ دوباره تلاش کنید.';
        $_SESSION['flash_type'] = 'error';
        header('Location: messages.php');
        exit;
    }

    $messageLogId = (int) ($_POST['message_log_id'] ?? 0);
    try {
        if ($messageLogId <= 0) {
            throw new InvalidArgumentException('Invalid message log ID.');
        }

        $result = (new NotificationSender())->retryMessageLog($messageLogId, true);
        if ($result['ok']) {
            $_SESSION['flash_msg'] = 'پیام با موفقیت مجدداً ارسال شد.';
            $_SESSION['flash_type'] = 'success';
        } else {
            $_SESSION['flash_msg'] = 'ارسال مجدد ناموفق بود: ' . ($result['error'] ?? 'خطای نامشخص');
            $_SESSION['flash_type'] = 'error';
        }
    } catch (Throwable $e) {
        error_log('[admin retry_message] ' . $e->getMessage());
        $_SESSION['flash_msg'] = 'خطای داخلی هنگام ارسال مجدد پیام رخ داد.';
        $_SESSION['flash_type'] = 'error';
    }

    header('Location: messages.php');
    exit;
}

if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'];
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ── Filters & Pagination ─────────────────────────────────────────────
$page     = max(1, (int) ($_GET['page'] ?? 1));
$limit    = 30;
$offset   = ($page - 1) * $limit;

$fApp      = $_GET['app'] ?? '';
$fPlatform = $_GET['platform'] ?? '';
$fStatus   = $_GET['status'] ?? '';
$search    = trim($_GET['q'] ?? '');

$whereClauses = [];
$params = [];
$types  = '';

if ($fApp !== '') {
    $whereClauses[] = 'ml.sender_app_id = ?';
    $params[] = (int) $fApp;
    $types .= 'i';
}
if ($fPlatform !== '') {
    $whereClauses[] = 'ml.platform = ?';
    $params[] = $fPlatform;
    $types .= 's';
}
if ($fStatus !== '') {
    $whereClauses[] = 'ml.status = ?';
    $params[] = $fStatus;
    $types .= 's';
}
if ($search !== '') {
    $escapedSearch = addcslashes($search, '%_\\');
    // Match phone numbers regardless of stored ('98912…') vs entered ('0912…') format.
    $phoneLikes = ['ml.phone_number LIKE ? ESCAPE \'\\\\\''];
    $params[] = "%{$escapedSearch}%";
    $types .= 's';

    $normalizedSearch = PhoneNormalizer::normalize($search);
    if ($normalizedSearch !== null && $normalizedSearch !== $search) {
        $phoneLikes[] = 'ml.phone_number LIKE ? ESCAPE \'\\\\\'';
        $params[] = "%" . addcslashes($normalizedSearch, '%_\\') . "%";
        $types .= 's';
    }

    $localSearch = PhoneNormalizer::toLocalDisplay($search);
    if ($localSearch !== $search && preg_match('/^\d+$/', $localSearch)) {
        $phoneLikes[] = 'ml.phone_number LIKE ? ESCAPE \'\\\\\'';
        $params[] = "%" . addcslashes($localSearch, '%_\\') . "%";
        $types .= 's';
    }

    $phoneLikes[] = 'ml.message LIKE ? ESCAPE \'\\\\\'';
    $params[] = "%{$escapedSearch}%";
    $types .= 's';

    $whereClauses[] = '(' . implode(' OR ', $phoneLikes) . ')';
}

$where = '';
if (!empty($whereClauses)) {
    $where = 'WHERE ' . implode(' AND ', $whereClauses);
}

// Count
$countSql = "SELECT COUNT(*) AS c FROM message_logs ml {$where}";
$stmt     = $db->prepare($countSql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$total = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$totalPages = max(1, ceil($total / $limit));

// Fetch messages
$sql = "SELECT ml.*, sa.app_name
        FROM message_logs ml
        JOIN sender_apps sa ON sa.id = ml.sender_app_id
        {$where}
        ORDER BY ml.sent_at DESC
        LIMIT {$limit} OFFSET {$offset}";

$stmt = $db->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch apps for filter dropdown and send modal
$apps = $db->query('SELECT id, app_name FROM sender_apps WHERE is_active = 1 ORDER BY app_name')->fetch_all(MYSQLI_ASSOC);
$allApps = $db->query('SELECT id, app_name FROM sender_apps ORDER BY app_name')->fetch_all(MYSQLI_ASSOC);

// Fetch recent contacts for easy phone selection in modal
$recentContacts = $db->query('SELECT phone_number, display_name FROM contacts ORDER BY created_at DESC LIMIT 30')->fetch_all(MYSQLI_ASSOC);

// Pre-fill phone if coming from contacts list
$prefilledPhone = trim($_GET['phone'] ?? '');
$autoOpenSend   = isset($_GET['open_send']) || $prefilledPhone !== '';

// ── Page setup ───────────────────────────────────────────────────────
$pageTitle    = 'پیام‌ها';
$pageSubtitle = number_format($total) . ' رکورد یافت شد';
$activePage   = 'messages';

$headerAction = '<button type="button" onclick="openSendModal()" class="btn inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-brand text-white text-sm font-medium hover:bg-brand-dark shadow-sm cursor-pointer">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/>
    </svg>
    <span>ارسال پیام جدید</span>
</button>';

ob_start();
?>

<!-- Alerts -->
<?php if ($msg): ?>
    <div class="mb-6 p-4 rounded-xl flex items-center justify-between text-sm <?= $msgType === 'success' ? 'bg-green-50 text-success border border-green-200' : 'bg-red-50 text-danger border border-red-200' ?>">
        <span><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<!-- Filters -->
<div class="mb-6 bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="w-full sm:w-auto flex-1 min-w-[200px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">جستجو</label>
            <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="شماره تلفن یا متن پیام..."
                   class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
        </div>

        <div class="w-full sm:w-auto min-w-[150px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">اپلیکیشن</label>
            <select name="app" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه</option>
                <?php foreach ($allApps as $a): ?>
                    <option value="<?= $a['id'] ?>" <?= $fApp == $a['id'] ? 'selected' : '' ?>><?= htmlspecialchars($a['app_name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[140px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">پلتفرم</label>
            <select name="platform" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه</option>
                <option value="telegram" <?= $fPlatform === 'telegram' ? 'selected' : '' ?>>Telegram (تلگرام)</option>
                <option value="bale" <?= $fPlatform === 'bale' ? 'selected' : '' ?>>Bale (بله)</option>
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[120px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">وضعیت</label>
            <select name="status" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه</option>
                <option value="sent" <?= $fStatus === 'sent' ? 'selected' : '' ?>>Sent</option>
                <option value="failed" <?= $fStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                <option value="retrying" <?= $fStatus === 'retrying' ? 'selected' : '' ?>>Retrying</option>
            </select>
        </div>

        <div class="w-full sm:w-auto flex gap-2">
            <button type="submit" class="btn px-5 py-2 rounded-xl bg-brand text-white text-sm font-medium hover:bg-brand-dark shadow-sm cursor-pointer">
                اعمال فیلتر
            </button>
            <?php if ($search !== '' || $fApp !== '' || $fPlatform !== '' || $fStatus !== ''): ?>
                <a href="messages.php" class="btn px-4 py-2 rounded-xl border border-gray-200 text-gray-600 text-sm font-medium hover:bg-gray-50 transition">
                    پاک کردن
                </a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Messages Table -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <?php if (empty($messages)): ?>
        <div class="p-12 text-center text-gray-400">
            <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" stroke-width="1" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
            </svg>
            <p>رکوردی یافت نشد</p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" dir="ltr">
                <thead>
                    <tr class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wider">
                        <th class="px-6 py-3 text-left font-medium">تاریخ</th>
                        <th class="px-6 py-3 text-left font-medium">اپلیکیشن</th>
                        <th class="px-6 py-3 text-left font-medium">شماره تلفن</th>
                        <th class="px-6 py-3 text-left font-medium">پلتفرم</th>
                        <th class="px-6 py-3 text-left font-medium max-w-md">پیام و رسانه</th>
                        <th class="px-6 py-3 text-left font-medium">وضعیت</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php foreach ($messages as $msg): ?>
                        <?php
                        $isTg = ($msg['platform'] === 'telegram');
                        $fullMessage = (string) $msg['message'];
                        if (!empty($msg['link'])) {
                            $fullMessage .= "\n\n🔗 " . $msg['link'];
                        }
                        ?>
                        <tr class="table-row">
                            <td class="px-6 py-3 whitespace-nowrap text-gray-500" title="<?= htmlspecialchars($msg['sent_at'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= Jalali::format($msg['sent_at']) ?>
                            </td>
                            <td class="px-6 py-3 whitespace-nowrap font-medium"><?= htmlspecialchars($msg['app_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-3 whitespace-nowrap font-mono text-xs text-gray-600" dir="ltr"><?= htmlspecialchars(PhoneNormalizer::toLocalDisplay($msg['phone_number']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="px-6 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium
                                    <?= $isTg ? 'bg-blue-50 text-blue-600 border border-blue-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
                                    <img src="<?= $isTg ? 'assets/images/telegram.webp' : 'assets/images/bale.png' ?>"
                                         alt="<?= htmlspecialchars($msg['platform'], ENT_QUOTES, 'UTF-8') ?>"
                                         class="w-3.5 h-3.5 rounded-full object-contain">
                                    <?= htmlspecialchars(ucfirst($msg['platform']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="px-6 py-3 max-w-md">
                                <div class="text-gray-800 break-words">
                                    <?= nl2br(htmlspecialchars(mb_substr($msg['message'], 0, 100), ENT_QUOTES, 'UTF-8')) ?><?= mb_strlen($msg['message']) > 100 ? '…' : '' ?>
                                </div>
                                
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    <button type="button"
                                            onclick="copyFullMessage(this)"
                                            data-message="<?= htmlspecialchars($fullMessage, ENT_QUOTES, 'UTF-8') ?>"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 text-xs hover:bg-gray-200 transition">
                                        کپی متن کامل
                                    </button>
                                    <details class="text-xs text-gray-600">
                                        <summary class="cursor-pointer hover:text-brand">نمایش متن کامل</summary>
                                        <pre class="mt-2 max-h-64 overflow-auto whitespace-pre-wrap break-words rounded-lg bg-gray-50 p-3 text-xs"><?= htmlspecialchars($fullMessage, ENT_QUOTES, 'UTF-8') ?></pre>
                                    </details>
                                    <?php if (!empty($msg['link'])): ?>
                                        <?php
                                        $rawLink = trim((string) $msg['link']);
                                        $isHttpLink = ($rawLink !== '')
                                            && (bool) filter_var($rawLink, FILTER_VALIDATE_URL)
                                            && (bool) preg_match('#^https?://#i', $rawLink);
                                        ?>
                                        <?php if ($isHttpLink): ?>
                                            <a href="<?= htmlspecialchars($rawLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 text-brand text-xs hover:underline max-w-[220px] truncate"
                                               title="<?= htmlspecialchars($rawLink, ENT_QUOTES, 'UTF-8') ?>">
                                                <span>🔗</span> <span class="truncate"><?= htmlspecialchars($rawLink, ENT_QUOTES, 'UTF-8') ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-gray-100 text-gray-600 text-xs max-w-[220px] truncate"
                                                  title="<?= htmlspecialchars($rawLink, ENT_QUOTES, 'UTF-8') ?>">
                                                <span>🔗</span> <span class="truncate"><?= htmlspecialchars($rawLink, ENT_QUOTES, 'UTF-8') ?></span>
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <?php if (!empty($msg['attachment_url'])): ?>
                                        <?php
                                        $attType = $msg['attachment_type'] ?? '';
                                        $attUrl = (string) $msg['attachment_url'];
                                        $isLocal = !preg_match('/^https?:\/\//i', $attUrl);
                                        // Local files live outside the web root now — serve them
                                        // through the authenticated attachment endpoint only.
                                        $viewUrl = $isLocal ? 'attachment.php?id=' . (int) $msg['id'] : $attUrl;
                                        ?>
                                        <?php if ($attType === 'photo'): ?>
                                            <a href="<?= htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" <?= !$isLocal ? 'rel="noopener noreferrer"' : '' ?>
                                               class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200 text-xs font-medium hover:bg-purple-100 transition">
                                                <span>📷</span> <span>مشاهده تصویر</span>
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" <?= !$isLocal ? 'rel="noopener noreferrer"' : '' ?>
                                               class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200 text-xs font-medium hover:bg-amber-100 transition">
                                                <span>📄</span> <span>دانلود/مشاهده فایل (PDF)</span>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-3 whitespace-nowrap">
                                <?php if ($msg['status'] === 'sent'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-50 text-success border border-green-100">
                                        <span class="w-1.5 h-1.5 rounded-full bg-success"></span> ارسال شده
                                    </span>
                                <?php elseif ($msg['status'] === 'retrying'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-700 border border-amber-100">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> در حال تلاش مجدد
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-50 text-danger border border-red-100 cursor-help" title="<?= htmlspecialchars($msg['error_message'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <span class="w-1.5 h-1.5 rounded-full bg-danger"></span> ناموفق
                                    </span>
                                    <?php if (!empty($msg['retry_at'])): ?>
                                        <div class="mt-1 text-[11px] text-gray-500">
                                            تلاش خودکار: <?= Jalali::format($msg['retry_at']) ?>
                                            (<?= (int) $msg['retry_count'] ?>/3)
                                        </div>
                                    <?php else: ?>
                                        <div class="mt-1 text-[11px] text-gray-500">تلاش خودکار پایان یافته</div>
                                    <?php endif; ?>
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="retry_message">
                                        <input type="hidden" name="message_log_id" value="<?= (int) $msg['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg border border-brand/30 text-xs text-brand bg-brand/5 hover:bg-brand hover:text-white cursor-pointer transition">
                                            ارسال مجدد
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <?php
            $qParams = $_GET;
            unset($qParams['page']);
            $baseQuery = http_build_query($qParams);
            $baseQuery = $baseQuery ? '&' . $baseQuery : '';
            ?>
            <div class="px-6 py-4 border-t border-gray-100 flex items-center justify-between" dir="ltr">
                <p class="text-sm text-gray-500">
                    صفحه <?= $page ?> از <?= $totalPages ?> (مجموع <?= number_format($total) ?>)
                </p>
                <div class="flex gap-2">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?><?= $baseQuery ?>" class="btn px-3 py-1.5 rounded-lg border border-gray-200 text-sm hover:bg-gray-50 transition">→ قبلی</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?><?= $baseQuery ?>" class="btn px-3 py-1.5 rounded-lg border border-gray-200 text-sm hover:bg-gray-50 transition">بعدی ←</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Send Message Modal -->
<div id="sendModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-xs <?= $autoOpenSend ? '' : 'hidden' ?> p-4 transition-all">
    <div class="bg-white rounded-3xl shadow-2xl border border-gray-100 w-full max-w-lg overflow-hidden transform transition-all">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between bg-gradient-to-r from-brand/5 to-transparent">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-brand text-white flex items-center justify-center shadow-md shadow-brand/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/>
                    </svg>
                </div>
                <div>
                    <h3 class="font-bold text-base text-body">ارسال پیام جدید به کاربر</h3>
                    <p class="text-xs text-gray-500">ارسال متن، تصویر یا فایل PDF از طریق ربات</p>
                </div>
            </div>
            <button type="button" onclick="closeSendModal()" class="p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Modal Form -->
        <form method="POST" enctype="multipart/form-data" class="p-6 space-y-4">
            <input type="hidden" name="action" value="send_message">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1.5" for="send_app">انتخاب اپلیکیشن فرستنده</label>
                <select id="send_app" name="app_id" required class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                    <?php foreach ($apps as $a): ?>
                        <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['app_name'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1.5" for="send_phone">شماره تلفن مخاطب</label>
                <div class="relative">
                    <input type="text" id="send_phone" name="phone" required
                           value="<?= htmlspecialchars($prefilledPhone, ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="مثلا 09121234567 یا 989121234567"
                           class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand font-mono transition" dir="ltr">
                </div>
                <?php if (!empty($recentContacts)): ?>
                    <div class="mt-1.5 flex items-center gap-1 overflow-x-auto py-1 text-xs text-gray-500">
                        <span class="text-[11px] text-gray-400 whitespace-nowrap">مخاطبین اخیر:</span>
                        <?php foreach (array_slice($recentContacts, 0, 4) as $rc): ?>
                            <button type="button" data-phone="<?= htmlspecialchars($rc['phone_number'], ENT_QUOTES, 'UTF-8') ?>" onclick="document.getElementById('send_phone').value=this.dataset.phone"
                                    class="px-2 py-0.5 rounded-lg bg-gray-100 hover:bg-brand-light hover:text-brand transition whitespace-nowrap text-[11px] cursor-pointer">
                                <?= htmlspecialchars($rc['display_name'] ?: $rc['phone_number'], ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1.5" for="send_message_text">متن پیام (یا کپشن فایل)</label>
                <textarea id="send_message_text" name="message" rows="3" required
                          placeholder="متن پیام خود را اینجا بنویسید..."
                          class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition"></textarea>
                <div class="flex items-center justify-between mt-1 text-[11px] text-gray-400">
                    <span id="char_counter">۰ کاراکتر</span>
                    <span id="chunk_hint" class="text-brand font-medium hidden"></span>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 mb-1.5" for="send_link">لینک پیوست (اختیاری)</label>
                <input type="url" id="send_link" name="link" placeholder="https://example.com/invoice/123"
                       class="w-full px-4 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand font-mono text-xs transition" dir="ltr">
            </div>

            <!-- Direct File Attachment -->
            <div class="pt-2 border-t border-gray-100">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-gray-700 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-brand" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"/>
                        </svg>
                        <span>پیوست مستقیم فایل (تصویر یا PDF)</span>
                    </label>
                    <span class="text-[11px] text-gray-400">JPG, PNG, WEBP, PDF</span>
                </div>

                <div class="space-y-2">
                    <input type="file" id="attachment_file" name="attachment_file"
                           accept="image/*,application/pdf"
                           class="w-full text-xs text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-brand-light file:text-brand hover:file:bg-brand/20 file:cursor-pointer file:transition">
                    
                    <div class="relative flex items-center gap-2 pt-1">
                        <div class="flex-1 h-px bg-gray-100"></div>
                        <span class="text-[11px] text-gray-400">یا آدرس اینترنتی فایل (URL)</span>
                        <div class="flex-1 h-px bg-gray-100"></div>
                    </div>

                    <input type="url" name="attachment_url" placeholder="https://example.com/photo.jpg یا فایل PDF..."
                           class="w-full px-4 py-2 rounded-xl border border-gray-200 bg-gray-50 text-xs focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand font-mono transition" dir="ltr">
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="pt-4 flex items-center justify-end gap-3 border-t border-gray-100">
                <button type="button" onclick="closeSendModal()" class="btn px-4 py-2.5 rounded-xl border border-gray-200 text-gray-600 text-sm font-medium hover:bg-gray-50 transition cursor-pointer">
                    انصراف
                </button>
                <button type="submit" class="btn px-6 py-2.5 rounded-xl bg-brand text-white text-sm font-medium hover:bg-brand-dark shadow-md shadow-brand/20 transition flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/>
                    </svg>
                    <span>ارسال پیام</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
async function copyFullMessage(button) {
    const text = button.dataset.message ?? '';
    try {
        await navigator.clipboard.writeText(text);
    } catch (error) {
        let copied = false;
        try {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            copied = document.execCommand('copy');
            textarea.remove();
        } catch (fallbackError) {
            copied = false;
        }
        if (!copied) {
            alert('کپی پیام انجام نشد. متن کامل را باز و دستی کپی کنید.');
            return;
        }
    }

    const originalText = button.textContent;
    button.textContent = 'کپی شد';
    window.setTimeout(() => {
        button.textContent = originalText;
    }, 1500);
}

function openSendModal() {
    document.getElementById('sendModal').classList.remove('hidden');
}
function closeSendModal() {
    document.getElementById('sendModal').classList.add('hidden');
}
// Close on outside click
document.getElementById('sendModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeSendModal();
    }
});

// Live character counter & auto-chunk hint
const msgInput = document.getElementById('send_message_text');
const charCounter = document.getElementById('char_counter');
const chunkHint = document.getElementById('chunk_hint');
const fileInput = document.getElementById('send_file');
const urlInput = document.getElementById('send_attachment_url');

function updateCharCounter() {
    if (!msgInput || !charCounter) return;
    const len = msgInput.value.length;
    charCounter.textContent = len.toLocaleString('fa-IR') + ' کاراکتر';

    const hasAttachment = (fileInput && fileInput.files && fileInput.files.length > 0) || (urlInput && urlInput.value.trim() !== '');

    if (len > 4000) {
        const chunks = Math.ceil(len / 4000);
        chunkHint.textContent = '⚡ ارسال خودکار در ' + chunks.toLocaleString('fa-IR') + ' بخش متوالی';
        chunkHint.classList.remove('hidden');
    } else if (hasAttachment && len > 1024) {
        chunkHint.textContent = '📎 ارسال فایل و متن به صورت مستقل';
        chunkHint.classList.remove('hidden');
    } else {
        chunkHint.classList.add('hidden');
    }
}
msgInput?.addEventListener('input', updateCharCounter);
fileInput?.addEventListener('change', updateCharCounter);
urlInput?.addEventListener('input', updateCharCounter);
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';

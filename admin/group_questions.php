<?php

require_once __DIR__ . '/auth.php';

$db = Db::conn();
$msg = '';
$msgType = '';

// ── Handle Admin Actions (Toggle Group / Retry Question) ──────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['flash_msg'] = 'نشست شما منقضی شده است؛ دوباره تلاش کنید.';
        $_SESSION['flash_type'] = 'error';
        header('Location: group_questions.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_group') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        if ($groupId > 0) {
            try {
                $stmt = $db->prepare('UPDATE group_chats SET is_active = NOT is_active WHERE id = ?');
                $stmt->bind_param('i', $groupId);
                $stmt->execute();
                $stmt->close();
                $_SESSION['flash_msg'] = 'وضعیت گروه با موفقیت تغییر کرد.';
                $_SESSION['flash_type'] = 'success';
            } catch (Throwable $e) {
                error_log((string) $e);
                $_SESSION['flash_msg'] = 'خطای داخلی در تغییر وضعیت گروه رخ داد.';
                $_SESSION['flash_type'] = 'error';
            }
        }
        header('Location: group_questions.php');
        exit;
    }

    if ($action === 'retry_question') {
        $questionId = (int) ($_POST['question_id'] ?? 0);
        if ($questionId > 0) {
            try {
                $stmt = $db->prepare('SELECT platform FROM group_questions WHERE id = ? LIMIT 1');
                $stmt->bind_param('i', $questionId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($row && !empty($row['platform'])) {
                    $handler = new GroupQuestionHandler((string) $row['platform']);
                    $res = $handler->processQuestionById($questionId, true);
                    if ($res['ok']) {
                        $_SESSION['flash_msg'] = 'سؤال با موفقیت پردازش شد و پاسخ در گروه ارسال گردید.';
                        $_SESSION['flash_type'] = 'success';
                    } else {
                        error_log('[admin retry_question] ' . (string) ($res['error'] ?? 'unknown error'));
                        $_SESSION['flash_msg'] = 'پردازش مجدد سؤال ناموفق بود؛ جزئیات خطا در جدول و لاگ سرور ثبت شد.';
                        $_SESSION['flash_type'] = 'error';
                    }
                }
            } catch (Throwable $e) {
                error_log((string) $e);
                $_SESSION['flash_msg'] = 'خطای داخلی در پردازش مجدد سؤال رخ داد.';
                $_SESSION['flash_type'] = 'error';
            }
        }
        header('Location: group_questions.php');
        exit;
    }
}

if (isset($_SESSION['flash_msg'])) {
    $msg = $_SESSION['flash_msg'];
    $msgType = $_SESSION['flash_type'];
    unset($_SESSION['flash_msg'], $_SESSION['flash_type']);
}

// ── Agent Config Info (from .env, no secrets printed) ───────────────────
$agentClient    = new AgentClient();
$agentEnabled   = AgentClient::isEnabled();
$agentEndpoint  = $agentClient->getEndpoint();
$agentFormat    = $agentClient->getEffectiveFormat();
$agentConfigured = $agentClient->isConfigured();

// ── Filters & Pagination ────────────────────────────────────────────────
$page      = max(1, (int) ($_GET['page'] ?? 1));
$limit     = 25;
$offset    = ($page - 1) * $limit;

$fPlatform = $_GET['platform'] ?? '';
$fGroupUid = trim((string) ($_GET['group_uid'] ?? ''));
$fStatus   = $_GET['status'] ?? '';
$search    = trim((string) ($_GET['q'] ?? ''));

$tablesMissing = false;
$groups = [];
$questions = [];
$total = 0;
$totalPages = 1;
$stats = [
    'total'    => 0,
    'answered' => 0,
    'failed'   => 0,
    'groups'   => 0,
];

try {
    $stats['groups']   = (int) ($db->query('SELECT COUNT(*) AS c FROM group_chats')->fetch_assoc()['c'] ?? 0);
    $stats['total']    = (int) ($db->query('SELECT COUNT(*) AS c FROM group_questions')->fetch_assoc()['c'] ?? 0);
    $stats['answered'] = (int) ($db->query("SELECT COUNT(*) AS c FROM group_questions WHERE status = 'answered'")->fetch_assoc()['c'] ?? 0);
    $stats['failed']   = (int) ($db->query("SELECT COUNT(*) AS c FROM group_questions WHERE status = 'failed'")->fetch_assoc()['c'] ?? 0);

    $groups = $db->query('SELECT * FROM group_chats ORDER BY last_activity_at DESC LIMIT 100')->fetch_all(MYSQLI_ASSOC);

    $conditions = [];
    $params = [];
    $types  = '';

    if ($fPlatform === 'telegram' || $fPlatform === 'bale') {
        $conditions[] = 'platform = ?';
        $params[] = $fPlatform;
        $types .= 's';
    }
    if ($fGroupUid !== '') {
        $conditions[] = 'group_uid = ?';
        $params[] = $fGroupUid;
        $types .= 's';
    }
    if (in_array($fStatus, ['pending', 'processing', 'answered', 'failed'], true)) {
        $conditions[] = 'status = ?';
        $params[] = $fStatus;
        $types .= 's';
    }
    if ($search !== '') {
        $escapedSearch = addcslashes($search, '%_\\');
        $like = "%{$escapedSearch}%";
        $conditions[] = '(question_text LIKE ? OR agent_response LIKE ? OR group_title LIKE ? OR group_uid LIKE ? OR sender_name LIKE ? OR sender_username LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like);
        $types .= 'ssssss';
    }

    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) AS c FROM group_questions {$where}");
    if ($types) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $total = (int) ($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
    $countStmt->close();
    $totalPages = max(1, (int) ceil($total / $limit));

    $sql = "SELECT * FROM group_questions {$where} ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?";
    $stmt = $db->prepare($sql);
    $qTypes = $types . 'ii';
    $qParams = [...$params, $limit, $offset];
    $stmt->bind_param($qTypes, ...$qParams);
    $stmt->execute();
    $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Throwable $e) {
    error_log((string) $e);
    $tablesMissing = true;
}

// ── Page setup ──────────────────────────────────────────────────────────
$pageTitle    = 'پرسش‌های گروهی و هوش مصنوعی';
$pageSubtitle = 'دریافت سؤالات گروه‌ها با شناسه گروه (UID) و پاسخ‌گویی از طریق Agent API';
$activePage   = 'group_questions';

ob_start();
?>

<?php if ($msg): ?>
    <div class="mb-6 p-4 rounded-xl flex items-center justify-between text-sm <?= $msgType === 'success' ? 'bg-green-50 text-success border border-green-200' : 'bg-red-50 text-danger border border-red-200' ?>">
        <span><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
<?php endif; ?>

<?php if ($tablesMissing): ?>
    <div class="mb-6 p-5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
        <p class="font-bold mb-1">جداول پرسش‌های گروهی در دیتابیس یافت نشدند.</p>
        <p>لطفاً اسکریپت <code class="px-1.5 py-0.5 rounded bg-amber-100 font-mono text-xs" dir="ltr">php bin/setup_db.php</code> یا فایل <code class="px-1.5 py-0.5 rounded bg-amber-100 font-mono text-xs" dir="ltr">database/migrate_group_qa.sql</code> را اجرا کنید.</p>
    </div>
<?php endif; ?>

<!-- Agent Endpoint Status Banner -->
<div class="mb-6 bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $agentConfigured ? 'bg-green-50 text-success border border-green-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?>">
                    <span class="w-1.5 h-1.5 rounded-full <?= $agentConfigured ? 'bg-success' : 'bg-amber-500' ?>"></span>
                    <?= $agentConfigured ? 'سرویس ایجنت فعال' : ($agentEnabled ? 'آدرس ایجنت تنظیم نشده' : 'سرویس ایجنت غیرفعال') ?>
                </span>
                <span class="text-xs text-gray-500">فرمت درخواست: <code class="px-1.5 py-0.5 rounded bg-gray-100 font-mono text-gray-700" dir="ltr"><?= htmlspecialchars($agentFormat, ENT_QUOTES, 'UTF-8') ?></code></span>
            </div>
            <div class="text-xs text-gray-600 flex flex-wrap items-center gap-2 pt-1">
                <span>آدرس اندپوینت (<code class="font-mono text-gray-800" dir="ltr">AGENT_API_URL</code> در <code class="font-mono" dir="ltr">.env</code>):</span>
                <code class="px-2 py-0.5 rounded-lg bg-gray-100 text-gray-800 font-mono text-xs" dir="ltr">
                    <?= htmlspecialchars($agentEndpoint !== '' ? $agentEndpoint : 'تنظیم نشده', ENT_QUOTES, 'UTF-8') ?>
                </code>
            </div>
        </div>
        <div class="text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-xl px-4 py-2.5 leading-relaxed">
            در گروه‌ها کاربران می‌توانند با تگ کردن نام ربات (<code class="font-mono text-gray-700" dir="ltr">@bot_username</code>)، دستور <code class="font-mono text-gray-700" dir="ltr">/ask</code> یا ریپلای روی پیام ربات سؤال بپرسند.
        </div>
    </div>
</div>

<!-- Stats Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
        <p class="text-2xl font-bold text-body"><?= number_format($stats['groups']) ?></p>
        <p class="text-xs text-gray-500 mt-1">گروه‌های شناسایی‌شده</p>
    </div>
    <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
        <p class="text-2xl font-bold text-body"><?= number_format($stats['total']) ?></p>
        <p class="text-xs text-gray-500 mt-1">کل سؤالات دریافتی</p>
    </div>
    <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
        <p class="text-2xl font-bold text-success"><?= number_format($stats['answered']) ?></p>
        <p class="text-xs text-gray-500 mt-1">پاسخ‌داده‌شده</p>
    </div>
    <div class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm">
        <p class="text-2xl font-bold text-danger"><?= number_format($stats['failed']) ?></p>
        <p class="text-xs text-gray-500 mt-1">ناموفق</p>
    </div>
</div>

<!-- Registered Groups -->
<?php if (!empty($groups)): ?>
<div class="mb-6 bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold text-body text-sm">گروه‌های متصل‌شده (شناسه گروه / UID)</h2>
        <span class="text-xs text-gray-400"><?= count($groups) ?> گروه</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-xs" dir="ltr">
            <thead>
                <tr class="bg-gray-50 text-gray-500 uppercase tracking-wider">
                    <th class="px-5 py-2.5 text-left font-medium">پلتفرم</th>
                    <th class="px-5 py-2.5 text-left font-medium">Group UID</th>
                    <th class="px-5 py-2.5 text-left font-medium">نام گروه</th>
                    <th class="px-5 py-2.5 text-left font-medium">آخرین فعالیت</th>
                    <th class="px-5 py-2.5 text-left font-medium">وضعیت</th>
                    <th class="px-5 py-2.5 text-right font-medium">عملیات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php foreach ($groups as $g): ?>
                    <?php $isTg = ($g['platform'] === 'telegram'); ?>
                    <tr class="table-row">
                        <td class="px-5 py-2.5 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-xs font-medium <?= $isTg ? 'bg-blue-50 text-blue-600 border border-blue-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100' ?>">
                                <img src="<?= $isTg ? 'assets/images/telegram.webp' : 'assets/images/bale.png' ?>" alt="<?= htmlspecialchars($g['platform'], ENT_QUOTES, 'UTF-8') ?>" class="w-3.5 h-3.5 rounded-full object-contain">
                                <?= htmlspecialchars(ucfirst($g['platform']), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                        <td class="px-5 py-2.5 font-mono text-gray-700 whitespace-nowrap">
                            <a href="?group_uid=<?= urlencode((string) $g['group_uid']) ?>" class="hover:text-brand hover:underline" title="فیلتر سؤالات این گروه">
                                <?= htmlspecialchars($g['group_uid'], ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        </td>
                        <td class="px-5 py-2.5 font-medium text-gray-800" dir="auto"><?= htmlspecialchars($g['group_title'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="px-5 py-2.5 text-gray-500 whitespace-nowrap"><?= Jalali::format($g['last_activity_at']) ?></td>
                        <td class="px-5 py-2.5 whitespace-nowrap">
                            <?php if ((int) $g['is_active'] === 1): ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-green-50 text-success border border-green-100">فعال</span>
                            <?php else: ?>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 border border-gray-200">غیرفعال</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            <form method="POST" class="inline">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="toggle_group">
                                <input type="hidden" name="group_id" value="<?= (int) $g['id'] ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-lg border text-xs font-medium cursor-pointer transition <?= (int) $g['is_active'] === 1 ? 'text-orange-600 border-orange-200 hover:bg-orange-50' : 'text-green-600 border-green-200 hover:bg-green-50' ?>">
                                    <?= (int) $g['is_active'] === 1 ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="mb-6 bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="w-full sm:w-auto flex-1 min-w-[200px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">جستجو</label>
            <input type="text" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="متن سؤال، پاسخ، نام گروه یا شناسه گروه..."
                   class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
        </div>

        <div class="w-full sm:w-auto min-w-[140px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">گروه (UID)</label>
            <select name="group_uid" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه گروه‌ها</option>
                <?php foreach ($groups as $g): ?>
                    <option value="<?= htmlspecialchars($g['group_uid'], ENT_QUOTES, 'UTF-8') ?>" <?= $fGroupUid === $g['group_uid'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars(($g['group_title'] ?: $g['group_uid']) . ' (' . $g['platform'] . ')', ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[120px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">پلتفرم</label>
            <select name="platform" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه</option>
                <option value="telegram" <?= $fPlatform === 'telegram' ? 'selected' : '' ?>>Telegram</option>
                <option value="bale" <?= $fPlatform === 'bale' ? 'selected' : '' ?>>Bale</option>
            </select>
        </div>

        <div class="w-full sm:w-auto min-w-[130px]">
            <label class="block text-xs font-medium text-gray-500 mb-1">وضعیت</label>
            <select name="status" class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30 focus:border-brand transition">
                <option value="">همه</option>
                <option value="answered" <?= $fStatus === 'answered' ? 'selected' : '' ?>>پاسخ‌داده‌شده</option>
                <option value="pending" <?= $fStatus === 'pending' ? 'selected' : '' ?>>در انتظار</option>
                <option value="processing" <?= $fStatus === 'processing' ? 'selected' : '' ?>>در حال پردازش</option>
                <option value="failed" <?= $fStatus === 'failed' ? 'selected' : '' ?>>ناموفق</option>
            </select>
        </div>

        <button type="submit" class="btn px-5 py-2 rounded-xl bg-brand text-white text-sm font-medium hover:bg-brand-dark shadow-sm cursor-pointer">
            فیلتر
        </button>

        <?php if ($fPlatform !== '' || $fGroupUid !== '' || $fStatus !== '' || $search !== ''): ?>
            <a href="group_questions.php" class="btn px-4 py-2 rounded-xl border border-gray-200 text-gray-600 text-sm hover:bg-gray-50 transition">
                پاک کردن
            </a>
        <?php endif; ?>
    </form>
</div>

<!-- Questions Table -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <?php if (empty($questions)): ?>
        <div class="p-12 text-center text-gray-400">
            <p>هنوز سؤالی از گروه‌ها ثبت نشده است.</p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" dir="ltr">
                <thead>
                    <tr class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wider">
                        <th class="px-5 py-3 text-left font-medium">تاریخ</th>
                        <th class="px-5 py-3 text-left font-medium">پلتفرم / گروه (UID)</th>
                        <th class="px-5 py-3 text-left font-medium">پرسشگر</th>
                        <th class="px-5 py-3 text-left font-medium">سؤال</th>
                        <th class="px-5 py-3 text-left font-medium">پاسخ ایجنت</th>
                        <th class="px-5 py-3 text-left font-medium">وضعیت</th>
                        <th class="px-5 py-3 text-right font-medium">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php foreach ($questions as $q): ?>
                        <?php
                        $isTg = ($q['platform'] === 'telegram');
                        $senderLabel = $q['sender_name'] ?: ($q['sender_username'] ? '@' . $q['sender_username'] : ($q['sender_user_id'] ?: '—'));
                        $detailPayload = json_encode([
                            'group'    => ($q['group_title'] ?: 'گروه') . ' (' . $q['group_uid'] . ')',
                            'sender'   => $senderLabel,
                            'question' => (string) $q['question_text'],
                            'response' => (string) ($q['agent_response'] ?? ''),
                            'error'    => (string) ($q['error_message'] ?? ''),
                            'endpoint' => (string) ($q['agent_endpoint'] ?? ''),
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
                        ?>
                        <tr class="table-row">
                            <td class="px-5 py-3 whitespace-nowrap text-gray-500 text-xs" title="<?= htmlspecialchars($q['created_at'], ENT_QUOTES, 'UTF-8') ?>">
                                <?= Jalali::format($q['created_at']) ?>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-1.5">
                                    <img src="<?= $isTg ? 'assets/images/telegram.webp' : 'assets/images/bale.png' ?>" alt="<?= htmlspecialchars($q['platform'], ENT_QUOTES, 'UTF-8') ?>" class="w-3.5 h-3.5 rounded-full object-contain">
                                    <span class="font-medium text-gray-800 text-xs" dir="auto"><?= htmlspecialchars($q['group_title'] ?: 'گروه بدون نام', ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="font-mono text-[11px] text-gray-400 mt-0.5"><?= htmlspecialchars($q['group_uid'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td class="px-5 py-3 text-xs text-gray-700 whitespace-nowrap" dir="auto">
                                <div><?= htmlspecialchars($senderLabel, ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($q['sender_username']) && $q['sender_name']): ?>
                                    <div class="text-[11px] text-gray-400" dir="ltr">@<?= htmlspecialchars($q['sender_username'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 max-w-xs text-xs text-gray-800" dir="auto">
                                <div class="break-words"><?= nl2br(htmlspecialchars(mb_substr($q['question_text'], 0, 120, 'UTF-8'), ENT_QUOTES, 'UTF-8')) ?><?= mb_strlen($q['question_text'], 'UTF-8') > 120 ? '…' : '' ?></div>
                            </td>
                            <td class="px-5 py-3 max-w-xs text-xs text-gray-600" dir="auto">
                                <?php if (!empty($q['agent_response'])): ?>
                                    <div class="break-words"><?= nl2br(htmlspecialchars(mb_substr($q['agent_response'], 0, 120, 'UTF-8'), ENT_QUOTES, 'UTF-8')) ?><?= mb_strlen($q['agent_response'], 'UTF-8') > 120 ? '…' : '' ?></div>
                                <?php elseif (!empty($q['error_message'])): ?>
                                    <span class="text-danger text-[11px]" dir="ltr"><?= htmlspecialchars(mb_substr($q['error_message'], 0, 90, 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php else: ?>
                                    <span class="text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-xs">
                                <?php if ($q['status'] === 'answered'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-medium bg-green-50 text-success border border-green-100">
                                        پاسخ‌داده‌شده
                                    </span>
                                <?php elseif ($q['status'] === 'processing'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-medium bg-blue-50 text-blue-600 border border-blue-100">
                                        در حال پردازش
                                    </span>
                                <?php elseif ($q['status'] === 'pending'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                        در انتظار
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full font-medium bg-red-50 text-danger border border-red-100">
                                        ناموفق
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($q['duration_ms'])): ?>
                                    <div class="text-[11px] text-gray-400 mt-0.5 font-mono"><?= number_format(((int) $q['duration_ms']) / 1000, 2) ?>s</div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" data-detail="<?= htmlspecialchars((string) $detailPayload, ENT_QUOTES, 'UTF-8') ?>" onclick="openQuestionModal(this)"
                                            class="px-2.5 py-1 rounded-lg border border-gray-200 text-xs text-gray-700 hover:bg-gray-50 cursor-pointer transition">
                                        جزئیات
                                    </button>
                                    <?php if (in_array($q['status'], ['failed', 'pending'], true)): ?>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="retry_question">
                                            <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                            <button type="submit" class="px-2.5 py-1 rounded-lg border border-brand/30 text-xs text-brand bg-brand/5 hover:bg-brand hover:text-white cursor-pointer transition">
                                                ارسال مجدد
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="px-6 py-4 border-t border-gray-100 flex items-center justify-between" dir="ltr">
                <p class="text-sm text-gray-500">صفحه <?= $page ?> از <?= $totalPages ?> (مجموع <?= number_format($total) ?>)</p>
                <div class="flex gap-2">
                    <?php if ($page > 1): ?>
                        <a href="?platform=<?= urlencode($fPlatform) ?>&group_uid=<?= urlencode($fGroupUid) ?>&status=<?= urlencode($fStatus) ?>&q=<?= urlencode($search) ?>&page=<?= $page - 1 ?>"
                           class="btn px-3 py-1.5 rounded-lg border border-gray-200 text-sm hover:bg-gray-50 transition">→ قبلی</a>
                    <?php endif; ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="?platform=<?= urlencode($fPlatform) ?>&group_uid=<?= urlencode($fGroupUid) ?>&status=<?= urlencode($fStatus) ?>&q=<?= urlencode($search) ?>&page=<?= $page + 1 ?>"
                           class="btn px-3 py-1.5 rounded-lg border border-gray-200 text-sm hover:bg-gray-50 transition">بعدی ←</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Detail Modal -->
<div id="qaModal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl border border-gray-100 overflow-hidden max-h-[90vh] flex flex-col">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/70">
            <h3 class="font-bold text-gray-800 text-base">جزئیات سؤال و پاسخ گروهی</h3>
            <button type="button" onclick="closeQuestionModal()" class="text-gray-400 hover:text-gray-600 p-1 cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-6 space-y-4 overflow-y-auto text-sm">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="bg-gray-50 p-3 rounded-xl">
                    <span class="text-gray-400 block mb-0.5">گروه:</span>
                    <span id="qaGroup" class="font-medium text-gray-800"></span>
                </div>
                <div class="bg-gray-50 p-3 rounded-xl">
                    <span class="text-gray-400 block mb-0.5">پرسشگر:</span>
                    <span id="qaSender" class="font-medium text-gray-800"></span>
                </div>
            </div>
            <div>
                <p class="text-xs font-bold text-gray-600 mb-1">متن سؤال:</p>
                <div id="qaQuestion" class="p-3.5 rounded-xl bg-blue-50/50 border border-blue-100 text-gray-800 whitespace-pre-wrap break-words"></div>
            </div>
            <div id="qaResponseBox">
                <p class="text-xs font-bold text-gray-600 mb-1">پاسخ ایجنت:</p>
                <div id="qaResponse" class="p-3.5 rounded-xl bg-emerald-50/50 border border-emerald-100 text-gray-800 whitespace-pre-wrap break-words"></div>
            </div>
            <div id="qaErrorBox" class="hidden">
                <p class="text-xs font-bold text-danger mb-1">خطای ثبت‌شده:</p>
                <div id="qaError" class="p-3.5 rounded-xl bg-red-50 border border-red-100 text-danger font-mono text-xs whitespace-pre-wrap break-words" dir="ltr"></div>
            </div>
            <div class="text-[11px] text-gray-400 font-mono" dir="ltr">
                Endpoint: <span id="qaEndpoint"></span>
            </div>
        </div>
    </div>
</div>

<script>
const qaModal = document.getElementById('qaModal');
function openQuestionModal(btn) {
    const data = JSON.parse(btn.dataset.detail);
    document.getElementById('qaGroup').textContent = data.group || '—';
    document.getElementById('qaSender').textContent = data.sender || '—';
    document.getElementById('qaQuestion').textContent = data.question || '';
    document.getElementById('qaEndpoint').textContent = data.endpoint || '—';

    const respBox = document.getElementById('qaResponseBox');
    const errBox = document.getElementById('qaErrorBox');

    if (data.response) {
        document.getElementById('qaResponse').textContent = data.response;
        respBox.classList.remove('hidden');
    } else {
        respBox.classList.add('hidden');
    }

    if (data.error) {
        document.getElementById('qaError').textContent = data.error;
        errBox.classList.remove('hidden');
    } else {
        errBox.classList.add('hidden');
    }

    qaModal.classList.remove('hidden');
}
function closeQuestionModal() {
    qaModal.classList.add('hidden');
}
qaModal?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeQuestionModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';

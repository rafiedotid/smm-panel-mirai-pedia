<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($subject !== '' && $message !== '') {
            $pdo->prepare('INSERT INTO tickets (user_id, subject, status) VALUES (:uid, :s, \'open\')')
                ->execute([':uid' => $user['id'], ':s' => mb_substr($subject, 0, 255)]);
            $ticketId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, message, user_read, admin_read) VALUES (:tid, :uid, :m, 1, 0)')
                ->execute([':tid' => $ticketId, ':uid' => $user['id'], ':m' => $message]);
            logUser((int) $user['id'], 'create ticket #' . $ticketId);
            flash('success', 'Tiket dibuat');
            redirect('/user/tickets.php?view=' . $ticketId);
        }
    }

    if ($action === 'reply') {
        $ticketId = (int) ($_POST['ticket_id'] ?? 0);
        $message = trim((string) ($_POST['message'] ?? ''));
        $stmt = $pdo->prepare('SELECT id FROM tickets WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $ticketId, ':uid' => $user['id']]);
        if ($stmt->fetch() && $message !== '') {
            $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, message, user_read, admin_read) VALUES (:tid, :uid, :m, 1, 0)')
                ->execute([':tid' => $ticketId, ':uid' => $user['id'], ':m' => $message]);
            $pdo->prepare("UPDATE tickets SET status = 'open', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $ticketId]);
            flash('success', 'Pesan terkirim');
            redirect('/user/tickets.php?view=' . $ticketId);
        }
    }
}

$viewId = (int) ($_GET['view'] ?? 0);
$ticket = null;
$messages = [];
if ($viewId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = :id AND user_id = :uid');
    $stmt->execute([':id' => $viewId, ':uid' => $user['id']]);
    $ticket = $stmt->fetch();
    if ($ticket !== false) {
        $pdo->prepare('UPDATE ticket_messages SET user_read = 1 WHERE ticket_id = :tid AND user_read = 0')
            ->execute([':tid' => $viewId]);
        $mstmt = $pdo->prepare('SELECT m.*, u.role, u.name, u.username FROM ticket_messages m JOIN users u ON u.id = m.user_id WHERE m.ticket_id = :tid ORDER BY m.id ASC');
        $mstmt->execute([':tid' => $viewId]);
        $messages = $mstmt->fetchAll();
    }
}

$statusList = ['open', 'answered', 'closed'];
$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$where  = ' WHERE t.user_id = :uid';
$params = [':uid' => $user['id']];
if ($status !== '' && in_array($status, $statusList, true)) {
    $where .= ' AND t.status = :status';
    $params[':status'] = $status;
}
if ($search !== '') {
    $where .= ' AND (t.subject LIKE :s OR t.id LIKE :s2)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
}

$stmt = $pdo->prepare("SELECT COUNT(DISTINCT t.id) FROM tickets t$where");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$sql = "SELECT t.*,
            COALESCE(SUM(CASE WHEN tm.user_read = 0 THEN 1 ELSE 0 END), 0) AS unread,
            COUNT(tm.id) AS total_msgs
       FROM tickets t
       LEFT JOIN ticket_messages tm ON tm.ticket_id = t.id$where
    GROUP BY t.id
    ORDER BY t.id DESC LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$tickets = $stmt->fetchAll();

$totalPages = max(1, (int) ceil($total / $perPage));

user_header('Tiket');
?>
<?php if ($ticket !== null && $ticket !== false): ?>
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 mb-6 max-w-2xl">
    <h2 class="font-bold mb-1"><?= e($ticket['subject']) ?></h2>
    <div class="text-xs text-gray-500 mb-4">Status: <?= e($ticket['status']) ?> Â· <?= e($ticket['created_at']) ?></div>
    <div class="space-y-3">
        <?php foreach ($messages as $m): ?>
            <div class="<?= $m['role'] === 'admin' ? 'bg-gray-100 ml-4 sm:ml-8' : 'bg-primary/10 mr-4 sm:mr-8' ?> p-3 rounded-lg">
                <div class="text-xs text-gray-400 mb-1"><?= e(userDisplayName($m)) ?> · <?= e($m['created_at']) ?></div>
                <div class="whitespace-pre-wrap"><?= e($m['message']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($ticket['status'] !== 'closed'): ?>
        <form method="post" class="mt-4 flex flex-col sm:flex-row gap-2">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
<textarea name="message" required rows="2" class="flex-1 px-3 py-2 border rounded-lg" placeholder="Balas..."></textarea>
            <button type="submit" class="px-4 py-2.5 sm:py-2 rounded-lg text-white text-sm font-semibold w-full sm:w-auto" style="background:var(--primary)">Kirim</button>
        </form>
    <?php endif; ?>
    <a href="/user/tickets.php" class="text-sm text-gray-500 inline-block mt-3">&larr; Semua</a>
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 mb-6 max-w-2xl">
    <h2 class="font-semibold mb-4">Buat Tiket</h2>
    <form method="post" class="space-y-4">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <div><label class="block text-sm font-medium mb-1">Subjek</label><input type="text" name="subject" required class="w-full px-3 py-2 border rounded-lg"></div>
<div><label class="block text-sm font-medium mb-1">Pesan</label><textarea name="message" required rows="4" class="w-full px-3 py-2 border rounded-lg"></textarea></div>
        <button type="submit" class="px-4 py-2 rounded-lg text-white font-semibold" style="background:var(--primary)">Kirim</button>
    </form>
</div>
<?php endif; ?>

<div class="flex flex-wrap gap-2 mb-4">
    <a href="/user/tickets.php" class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap transition-all <?= $status === '' ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>" style="<?= $status === '' ? 'background:var(--primary)' : '' ?>">Semua</a>
    <?php foreach ($statusList as $st): ?>
        <a href="/user/tickets.php?status=<?= $st ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap capitalize transition-all <?= $status === $st ? 'text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' ?>" style="<?= $status === $st ? 'background:var(--primary)' : '' ?>"><?= e($st) ?></a>
    <?php endforeach; ?>
</div>

<form method="get" class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-4 flex flex-wrap gap-2 items-center mb-6">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari ID atau subjek tiket..." class="px-3 py-2 border border-gray-300 rounded-lg text-sm flex-1 min-w-[160px]">
    <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shrink-0" style="background:var(--primary)">Cari</button>
    <a href="/user/tickets.php" class="px-3 py-2 rounded-lg text-sm font-medium text-gray-600 ring-1 ring-gray-200 bg-white hover:bg-gray-50">Reset</a>
</form>

<?php if ($search !== '' || $status !== ''): ?>
    <div class="mb-4 text-sm text-gray-500 bg-blue-50 border border-blue-100 px-4 py-2.5 rounded-lg flex items-center justify-between">
        <span>Menampilkan <b class="text-gray-800"><?= number_format($total) ?></b> tiket</span>
        <a href="/user/tickets.php" class="text-blue-600 font-bold hover:underline">Reset</a>
    </div>
<?php endif; ?>

<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
    <div class="table-scroll">
    <table class="w-full text-sm min-w-[520px]">
        <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">Subjek</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Tanggal</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
            <?php if ($tickets === []): ?><tr><td colspan="4" class="px-4 py-8 text-center text-gray-400"><?= $total === 0 && $search === '' && $status === '' ? 'Belum ada tiket.' : 'Tidak ada tiket yang cocok.' ?></td></tr><?php endif; ?>
            <?php foreach ($tickets as $t): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3">#<?= (int) $t['id'] ?></td>
                <td class="px-4 py-3">
                    <a href="/user/tickets.php?view=<?= (int) $t['id'] ?>" class="inline-flex items-center gap-2 text-primary underline">
                        <span class="<?= (int) $t['unread'] > 0 && $t['status'] !== 'closed' ? 'font-semibold' : '' ?>"><?= e($t['subject']) ?></span>
                        <?php if ((int) $t['unread'] > 0 && $t['status'] !== 'closed'): ?>
                            <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold text-white shrink-0" style="background:var(--primary)"><?= (int) $t['unread'] ?>/<?= (int) $t['total_msgs'] ?></span>
                        <?php endif; ?>
                    </a>
                </td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs bg-gray-100"><?= e($t['status']) ?></span></td>
                <td class="px-4 py-3 text-gray-500"><?= e($t['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="flex justify-center gap-2 mt-6">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
        <a href="?page=<?= $i ?><?= $status !== '' ? '&status=' . $status : '' ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $i === $page ? 'text-white' : 'bg-gray-100 text-gray-600' ?>"
           style="<?= $i === $page ? 'background:var(--primary)' : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php
user_footer();

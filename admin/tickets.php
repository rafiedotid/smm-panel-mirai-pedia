<?php

declare(strict_types=1);

require __DIR__ . '/_init.php';

$pdo = Database::pdo();
$me = Auth::user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');
    $ticketId = (int) ($_POST['ticket_id'] ?? 0);

    if ($action === 'reply') {
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($message !== '' && $ticketId > 0) {
            $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, message, user_read, admin_read) VALUES (:tid, :uid, :m, 0, 1)')
                ->execute([':tid' => $ticketId, ':uid' => $me['id'], ':m' => $message]);
            $pdo->prepare("UPDATE tickets SET status = 'answered', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $ticketId]);
            logAdmin((int) $me['id'], 'reply ticket #' . $ticketId, 'tickets', (string) $ticketId);
            flash('success', 'Balasan dikirim.');
        }
    }

    if ($action === 'close') {
        $pdo->prepare("UPDATE tickets SET status = 'closed', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $ticketId]);
        flash('success', 'Tiket ditutup.');
    }

    redirect('/admin/tickets.php?view=' . $ticketId);
}

$viewId = (int) ($_GET['view'] ?? 0);
$ticket = null;
$messages = [];

if ($viewId > 0) {
    $stmt = $pdo->prepare('SELECT t.*, u.name, u.username FROM tickets t JOIN users u ON u.id = t.user_id WHERE t.id = :id');
    $stmt->execute([':id' => $viewId]);
    $ticket = $stmt->fetch();
    if ($ticket !== false) {
        $pdo->prepare('UPDATE ticket_messages SET admin_read = 1 WHERE ticket_id = :tid AND admin_read = 0')
            ->execute([':tid' => $viewId]);
        $mstmt = $pdo->prepare('SELECT m.*, u.name, u.username, u.role FROM ticket_messages m JOIN users u ON u.id = m.user_id WHERE m.ticket_id = :tid ORDER BY m.id ASC');
        $mstmt->execute([':tid' => $viewId]);
        $messages = $mstmt->fetchAll();
    }
}

$statusList = ['open', 'answered', 'closed'];
$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$where  = ' WHERE 1=1';
$params = [];
if ($status !== '' && in_array($status, $statusList, true)) {
    $where .= ' AND t.status = :status';
    $params[':status'] = $status;
}
if ($search !== '') {
    $where .= ' AND (t.subject LIKE :s OR t.id LIKE :s2 OR u.username LIKE :s3 OR u.name LIKE :s4)';
    $params[':s'] = '%' . $search . '%';
    $params[':s2'] = '%' . $search . '%';
    $params[':s3'] = '%' . $search . '%';
    $params[':s4'] = '%' . $search . '%';
}

$stmt = $pdo->prepare(
    "SELECT COUNT(DISTINCT t.id) FROM tickets t JOIN users u ON u.id = t.user_id$where"
);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$sql =
    'SELECT t.*, u.name, u.username,
            COALESCE(SUM(CASE WHEN tm.admin_read = 0 THEN 1 ELSE 0 END), 0) AS unread,
            COUNT(tm.id) AS total_msgs
       FROM tickets t
       JOIN users u ON u.id = t.user_id
       LEFT JOIN ticket_messages tm ON tm.ticket_id = t.id' . $where .
    ' GROUP BY t.id, u.name, u.username
      ORDER BY t.id DESC LIMIT :lim OFFSET :off';
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
$stmt->execute();
$tickets = $stmt->fetchAll();

$totalPages = max(1, (int) ceil($total / $perPage));

admin_header('Tiket');
?>
<?php if ($ticket !== false && $ticket !== null): ?>
<div class="mb-6 admin-card p-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="min-w-0">
            <h2 class="font-bold break-words"><?= e($ticket['subject']) ?></h2>
            <div class="text-xs text-slate-500 mt-0.5">Oleh <?= e(userDisplayName($ticket)) ?> (@<?= e($ticket['username']) ?>) · <?= e($ticket['created_at']) ?> · Status: <?= e($ticket['status']) ?></div>
        </div>
        <a href="/admin/tickets.php" class="text-sm text-slate-500 shrink-0">&larr; Semua</a>
    </div>
    <div class="space-y-3 mb-6">
        <?php foreach ($messages as $m): ?>
            <div class="<?= $m['role'] === 'admin' ? 'bg-primary/10 ml-6 sm:ml-14' : 'bg-slate-50 mr-6 sm:mr-14' ?> p-3 rounded-lg">
                <div class="text-xs text-slate-400 mb-1"><?= e(userDisplayName($m)) ?> (@<?= e($m['username']) ?> · <?= e($m['role']) ?>) · <?= e($m['created_at']) ?></div>
                <div class="whitespace-pre-wrap"><?= e($m['message']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($ticket['status'] !== 'closed'): ?>
        <form method="post" class="flex flex-col sm:flex-row gap-2">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
            <textarea name="message" required placeholder="Tulis balasan..." rows="2" class="flex-1 admin-input"></textarea>
            <button class="admin-btn-primary text-sm font-semibold sm:self-end" style="background:var(--primary)">Balas</button>
        </form>
        <form method="post" class="mt-2">
            <?= Csrf::field() ?><input type="hidden" name="action" value="close"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
            <button class="text-sm text-red-500 underline">Tutup tiket</button>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="flex flex-wrap gap-2 mb-4">
    <a href="/admin/tickets.php" class="px-4 py-2 rounded-lg text-sm font-bold whitespace-nowrap <?= $status === '' ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200 text-slate-600 hover:bg-slate-50' ?>">Semua</a>
    <?php foreach ($statusList as $st): ?>
        <a href="/admin/tickets.php?status=<?= $st ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="px-4 py-2 rounded-lg text-sm font-bold whitespace-nowrap capitalize <?= $status === $st ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200 text-slate-600 hover:bg-slate-50' ?>"><?= e($st) ?></a>
    <?php endforeach; ?>
</div>

<form class="filter-card flex flex-wrap gap-2 items-center text-sm">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari ID, subjek, atau username..." class="admin-input max-w-xs">
    <button class="admin-btn-primary" style="background:var(--primary)">Cari</button>
    <a href="/admin/tickets.php" class="px-3 py-2 rounded-lg ring-1 ring-slate-200 bg-white text-slate-500">Reset</a>
</form>

<?php if ($search !== '' || $status !== ''): ?>
    <div class="mb-4 text-sm text-slate-500 bg-blue-50 border border-blue-100 px-4 py-2.5 rounded-lg flex items-center justify-between">
        <span>Menampilkan <b class="text-slate-800"><?= number_format($total) ?></b> tiket</span>
        <a href="/admin/tickets.php" class="text-blue-600 font-bold hover:underline">Reset</a>
    </div>
<?php endif; ?>

<div class="admin-card overflow-hidden">
    <div class="table-scroll overflow-x-auto">
    <table class="w-full text-sm min-w-[680px]">
        <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="px-4 py-3">ID</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Subjek</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Tanggal</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            <?php if ($tickets === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-slate-400"><?= $total === 0 && $search === '' && $status === '' ? 'Belum ada tiket.' : 'Tidak ada tiket yang cocok.' ?></td></tr><?php endif; ?>
            <?php foreach ($tickets as $t): ?>
            <tr class="hover:bg-slate-50">
                <td class="px-4 py-3">#<?= (int) $t['id'] ?></td>
                <td class="px-4 py-3">
                    <?= e(userDisplayName($t)) ?>
                    <div class="text-[10px] text-slate-400">@<?= e($t['username']) ?></div>
                </td>
                <td class="px-4 py-3"><a href="/admin/tickets.php?view=<?= (int) $t['id'] ?>" class="inline-flex items-center gap-2 text-primary underline">
                    <span class="<?= (int) $t['unread'] > 0 && $t['status'] !== 'closed' ? 'font-semibold' : '' ?>"><?= e($t['subject']) ?></span>
                    <?php if ((int) $t['unread'] > 0 && $t['status'] !== 'closed'): ?>
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold text-white shrink-0" style="background:var(--primary)"><?= (int) $t['unread'] ?>/<?= (int) $t['total_msgs'] ?></span>
                    <?php endif; ?>
                </a></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-md text-xs font-medium bg-slate-100"><?= e($t['status']) ?></span></td>
                <td class="px-4 py-3 text-slate-500"><?= e($t['created_at']) ?></td>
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
           class="px-3 py-1.5 rounded-lg text-xs font-semibold <?= $i === $page ? 'bg-slate-900 text-white' : 'bg-white ring-1 ring-slate-200 text-slate-600' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php
admin_footer();
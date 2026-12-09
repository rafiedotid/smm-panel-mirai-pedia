<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();
$pdo = Database::pdo();

$uid = (int) $user['id'];
$stmt = $pdo->prepare('SELECT u.user_group_id, g.affiliate_min_withdrawal FROM users u LEFT JOIN user_groups g ON g.id = u.user_group_id WHERE u.id = :id');
$stmt->execute([':id' => $uid]);
$groupRow = $stmt->fetch();
$minWithdraw = $groupRow !== false && $groupRow['affiliate_min_withdrawal'] !== null
    ? (float) $groupRow['affiliate_min_withdrawal']
    : (float) setting('affiliate_min_withdrawal', 50000);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'withdraw') {
        $stmt = $pdo->prepare('SELECT * FROM affiliates WHERE user_id = :uid');
        $stmt->execute([':uid' => $uid]);
        $af = $stmt->fetch();

        if ($af === false) {
            flash('success', 'Anda belum memiliki program afiliasi.');
        } else {
            $pending = $pdo->prepare('SELECT id FROM affiliate_withdrawals WHERE user_id = :uid AND status = \'pending\'');
            $pending->execute([':uid' => $uid]);
            if ($pending->fetch()) {
                flash('success', 'Masih ada pencairan yang menunggu persetujuan.');
            } else {
                $available = (float) $af['commission_earned'] - (float) $af['commission_paid'];
                if ($available < $minWithdraw) {
                    flash('success', 'Komisi belum mencapai minimum pencairan.');
                } else {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare(
                            'INSERT INTO affiliate_withdrawals (user_id, amount, status) VALUES (:uid, :amt, \'pending\')'
                        )->execute([':uid' => $uid, ':amt' => $available]);
                        $pdo->commit();
                        flash('success', 'Permintaan pencairan komisi diajukan sebesar ' . money($available) . '.');
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        flash('success', 'Gagal: ' . $e->getMessage());
                    }
                }
            }
        }
        redirect('/user/affiliate.php');
    }
}

$stmt = $pdo->prepare('SELECT * FROM affiliates WHERE user_id = :uid');
$stmt->execute([':uid' => $uid]);
$affiliate = $stmt->fetch();

$referralCode = (string) ($user['referral_code'] ?? '');
$referralUrl = rtrim((string) setting('app_url', ''), '/') . '/auth/register.php?ref=' . rawurlencode($referralCode);

$earned = 0.0;
$paid = 0.0;
$referrals = [];
$withdrawals = [];

if ($affiliate !== false) {
    $earned = (float) $affiliate['commission_earned'];
    $paid = (float) $affiliate['commission_paid'];

    $stmt = $pdo->prepare(
        'SELECT u.name, u.username, u.created_at, a.commission_earned
           FROM affiliates a JOIN users u ON u.id = a.user_id
          WHERE a.referred_by = :rid
          ORDER BY a.id DESC LIMIT 50'
    );
    $stmt->execute([':rid' => $uid]);
    $referrals = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT * FROM affiliate_withdrawals WHERE user_id = :uid ORDER BY id DESC LIMIT 50'
    );
    $stmt->execute([':uid' => $uid]);
    $withdrawals = $stmt->fetchAll();
}

$available = $earned - $paid;
$stmt = $pdo->prepare('SELECT g.affiliate_commission_percent FROM users u LEFT JOIN user_groups g ON g.id = u.user_group_id WHERE u.id = :id');
$stmt->execute([':id' => $uid]);
$commRow = $stmt->fetch();
$percent = $commRow !== false && $commRow['affiliate_commission_percent'] !== null
    ? (float) $commRow['affiliate_commission_percent']
    : (float) setting('affiliate_commission_percent', 10);

$rankStmt = $pdo->prepare(
    'SELECT COUNT(*) + 1 AS posisi FROM affiliates WHERE commission_earned > :c'
);
$rankStmt->execute([':c' => $earned]);
$rank = (int) $rankStmt->fetchColumn();

$topStmt = $pdo->query(
    'SELECT u.name, u.username, a.commission_earned
       FROM affiliates a JOIN users u ON u.id = a.user_id
      WHERE a.commission_earned > 0
      ORDER BY a.commission_earned DESC LIMIT 10'
);
$topAffiliates = $topStmt->fetchAll();

user_header('Afiliasi', 'Program afiliasi ' . (string) setting('site_name', 'SMM Panel'));
?>
<div class="max-w-4xl mx-auto">
    <h1 class="text-2xl font-bold mb-6">Program Afiliasi</h1>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-gray-200">
            <div class="text-sm text-gray-500">Total Komisi</div>
            <div class="text-xl font-bold mt-1" style="color:var(--primary)"><?= e(money($earned)) ?></div>
        </div>
        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-gray-200">
            <div class="text-sm text-gray-500">Komisi Tersedia</div>
            <div class="text-xl font-bold mt-1"><?= e(money($available)) ?></div>
        </div>
        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-gray-200">
            <div class="text-sm text-gray-500">Referral</div>
            <div class="text-xl font-bold mt-1"><?= count($referrals) ?></div>
        </div>
        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-gray-200">
            <div class="text-sm text-gray-500">Komisi per Deposit</div>
            <div class="text-xl font-bold mt-1"><?= (int) $percent ?>%</div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 mb-8">
        <h2 class="font-semibold mb-1">Link Referral Anda</h2>
        <p class="text-sm text-gray-500 mb-3">Bagikan link ini. Setiap orang yang daftar melalui link ini, Anda mendapat komisi <?= (int) $percent ?>% dari setiap deposit sukses mereka.</p>
        <div class="flex gap-2">
            <input type="text" readonly value="<?= e($referralUrl) ?>" class="flex-1 px-3 py-2 border rounded-lg bg-gray-50 text-sm">
            <button onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>this.textContent='Tersalin').then(()=>setTimeout(()=>this.textContent='Salin',1500))"
                    class="px-4 py-2 rounded-lg text-white text-sm font-semibold" style="background:var(--primary)">Salin</button>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 mb-8">
        <h2 class="font-semibold mb-1">Peringkat Afiliasi</h2>
        <p class="text-sm text-gray-500 mb-3">Posisi Anda: <b style="color:var(--primary)">#<?= $rank ?></b></p>
        <div class="table-scroll -mx-1 px-1">
        <table class="w-full text-sm min-w-[380px]">
            <thead class="text-left text-gray-500 text-xs border-b">
                <tr><th class="py-2">#</th><th class="py-2">Afiliator</th><th class="py-2 text-right">Komisi</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php if ($topAffiliates === []): ?>
                    <tr><td colspan="3" class="py-6 text-center text-gray-400">Belum ada afiliator.</td></tr>
                <?php endif; ?>
                <?php foreach ($topAffiliates as $i => $t): ?>
                <tr>
                    <td class="py-2 font-semibold"><?= $i + 1 ?></td>
                    <td class="py-2"><?= e(userDisplayName($t)) ?></td>
                    <td class="py-2 text-right font-semibold"><?= e(money($t['commission_earned'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
            <div class="px-5 py-4 border-b font-semibold">Referral Saya</div>
            <div class="table-scroll">
            <table class="w-full text-sm min-w-[420px]">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr><th class="px-5 py-3">User</th><th class="px-5 py-3">Bergabung</th><th class="px-5 py-3">Komisi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if ($referrals === []): ?>
                        <tr><td colspan="3" class="px-5 py-8 text-center text-gray-400">Belum ada referral.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($referrals as $r): ?>
                        <tr>
                            <td class="px-5 py-3"><?= e(userDisplayName($r)) ?></td>
                            <td class="px-5 py-3 text-gray-500"><?= e(substr((string) $r['created_at'], 0, 10)) ?></td>
                            <td class="px-5 py-3"><?= e(money($r['commission_earned'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
            <div class="px-5 py-4 border-b flex flex-wrap items-center justify-between gap-2">
                <span class="font-semibold">Riwayat Pencairan</span>
                <form method="post">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="withdraw">
                    <button class="px-3 py-1.5 rounded-lg text-white text-xs font-semibold" style="background:var(--primary)">Cairkan Komisi</button>
                </form>
            </div>
            <div class="table-scroll">
            <table class="w-full text-sm min-w-[420px]">
                <thead class="bg-gray-50 text-left text-gray-500">
                    <tr><th class="px-5 py-3">Jumlah</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Tanggal</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if ($withdrawals === []): ?>
                        <tr><td colspan="3" class="px-5 py-8 text-center text-gray-400">Belum ada pencairan.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($withdrawals as $w): ?>
                        <tr>
                            <td class="px-5 py-3"><?= e(money($w['amount'])) ?></td>
                            <td class="px-5 py-3">
                                <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100"><?= e($w['status']) ?></span>
                            </td>
                            <td class="px-5 py-3 text-gray-500"><?= e(substr((string) $w['created_at'], 0, 10)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>

    <div class="text-sm text-gray-500 bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-5">
        Minimum pencairan komisi: <b><?= e(money($minWithdraw)) ?></b>. Komisi dihitung dari total deposit pengguna yang daftar melalui link Anda.
    </div>
</div>
<?php
user_footer();


<?php

declare(strict_types=1);

require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/user/_layout.php';

Auth::requireLogin();
$user = Auth::user();

$message = null;
$error = null;

$tab = (string) ($_GET['tab'] ?? 'password');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (!password_verify($current, $user['password_hash'])) {
            $error = 'Password saat ini salah.';
        } elseif (strlen($new) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($new !== $confirm) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            Database::pdo()->prepare('UPDATE users SET password_hash = :p WHERE id = :id')
                ->execute([':p' => password_hash($new, PASSWORD_DEFAULT), ':id' => $user['id']]);
            // logout semua sesi lama dengan regenerate
            session_regenerate_id(true);
            logUser((int) $user['id'], 'change password');
            $message = 'Password berhasil diubah.';
        }
    }

    if ($action === 'profile') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Database::pdo()->prepare('UPDATE users SET email = :e, name = :n WHERE id = :id')
                ->execute([':e' => $email, ':n' => $name, ':id' => $user['id']]);
            logUser((int) $user['id'], 'update profile');
            $message = 'Profil diperbarui.';
            redirect('/user/profile.php?tab=profile');
        } else {
            $error = 'Email tidak valid.';
        }
    }
}

user_header('Profil');
?>
<h1 class="text-2xl font-bold mb-6">Profil</h1>

<?php if ($message): ?><div class="mb-4 p-3 rounded-lg bg-green-100 text-green-800 text-sm"><?= e(is_array($message) ? implode(' ', $message) : $message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm"><?= e($error) ?></div><?php endif; ?>

<div class="flex gap-2 mb-6 text-sm">
    <a href="/user/profile.php?tab=profile" class="px-3 py-1.5 rounded-lg <?= $tab === 'profile' ? 'bg-gray-900 text-white' : 'bg-white ring-1 ring-gray-200' ?>">Data Akun</a>
    <a href="/user/profile.php?tab=password" class="px-3 py-1.5 rounded-lg <?= $tab === 'password' ? 'bg-gray-900 text-white' : 'bg-white ring-1 ring-gray-200' ?>">Ganti Password</a>
    <a href="/user/api-keys.php" class="px-3 py-1.5 rounded-lg bg-white ring-1 ring-gray-200">API Keys</a>
</div>

<?php if ($tab === 'profile'): ?>
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 max-w-lg">
    <form method="post">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="profile">
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Nama Tampilan</label>
            <input type="text" name="name" value="<?= e(userDisplayName($user)) ?>" class="w-full px-3 py-2 border rounded-lg">
            <p class="text-xs text-gray-400 mt-1">Nama ini yang tampil di seluruh halaman. Username akun tidak pernah ditampilkan.</p>
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Email</label>
            <input type="email" name="email" value="<?= e($user['email']) ?>" class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Kode Referral</label>
            <input type="text" value="<?= e($user['referral_code'] ?? '-') ?>" disabled class="w-full px-3 py-2 border rounded-lg bg-gray-50">
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Simpan</button>
    </form>
</div>
<?php else: ?>
<div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-6 max-w-lg">
    <form method="post">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="password">
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Password Saat Ini</label>
            <input type="password" name="current_password" required class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Password Baru</label>
            <input type="password" name="new_password" required class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div class="mb-4">
            <label class="block text-sm font-medium mb-1">Konfirmasi Password Baru</label>
            <input type="password" name="confirm_password" required class="w-full px-3 py-2 border rounded-lg">
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Ganti Password</button>
    </form>
</div>
<?php endif; ?>
<?php
user_footer();

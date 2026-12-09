<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/layout.php';

$error = null;
$message = null;
$token = (string) ($_GET['token'] ?? '');

if ($token === '') {
    $error = 'Token reset tidak valid.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '') {
    Csrf::check();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM password_resets
              WHERE token_hash = :th AND used = 0 AND expires_at > NOW()'
        );
        $stmt->execute([':th' => hash('sha256', $token)]);
        $reset = $stmt->fetch();

        if ($reset === false) {
            $error = 'Token reset tidak valid atau sudah kadaluarsa.';
        } else {
            Database::pdo()->prepare(
                'UPDATE users SET password_hash = :p WHERE id = :id'
            )->execute([':p' => password_hash($password, PASSWORD_DEFAULT), ':id' => $reset['user_id']]);
            Database::pdo()->prepare('UPDATE password_resets SET used = 1 WHERE id = :id')
                ->execute([':id' => $reset['id']]);
            $message = 'Password berhasil direset. Silakan login.';
        }
    }
}

site_header('Reset Password');
?>
<div class="max-w-md mx-auto">
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-8">
        <h1 class="text-2xl font-bold mb-6">Reset Password</h1>
        <?php if ($message): ?>
            <div class="mb-4 p-3 rounded-lg bg-green-100 text-green-800 text-sm"><?= e($message) ?></div>
            <a href="/auth/login.php" class="text-primary underline text-sm">Login sekarang</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post" class="space-y-4">
                <?= Csrf::field() ?>
                <div>
                    <label class="block text-sm font-medium mb-1">Password Baru</label>
                    <input type="password" name="password" required
                           class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Konfirmasi Password</label>
                    <input type="password" name="password_confirm" required
                           class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Reset Password</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php
site_footer();
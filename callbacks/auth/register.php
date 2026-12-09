<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/layout.php';

if (Auth::check()) {
    redirect('/user/index.php');
}

$referralCode = trim((string) ($_GET['ref'] ?? ''));
$referrer = false;
if ($referralCode !== '') {
    $stmt = Database::pdo()->prepare('SELECT id FROM users WHERE referral_code = :rc AND status = 1');
    $stmt->execute([':rc' => $referralCode]);
    $referrer = $stmt->fetch();
    if ($referrer !== false) {
        Database::pdo()->prepare(
            'UPDATE affiliates SET clicks = clicks + 1 WHERE user_id = :uid'
        )->execute([':uid' => (int) $referrer['id']]);
    }
}

$errors = [];
$validator = new Validator($_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();

    $validator
        ->rule('name', 'Nama Tampilan', 'required|min:2')
        ->rule('username', 'Username', 'required|min:8')
        ->rule('email', 'Email', 'required|email')
        ->rule('password', 'Password', 'required|min:8');

    if (!$validator->fails()) {
        $data = $validator->validated();
        $name = trim((string) $data['name']);
        $username = trim((string) $data['username']);
        $email = trim((string) $data['email']);

        $stmt = Database::pdo()->prepare('SELECT id FROM users WHERE username = :u OR email = :e');
        $stmt->execute([':u' => $username, ':e' => $email]);
        if ($stmt->fetch()) {
            $errors['username'] = 'Username atau email sudah digunakan.';
        } else {
            Database::pdo()->prepare(
                'INSERT INTO users (user_group_id, role, name, username, email, password_hash, balance, status, referral_code)
                 VALUES (NULL, \'user\', :n, :u, :e, :p, 0, 1, :rc)'
            )->execute([
                ':n' => $name,
                ':u' => $username,
                ':e' => $email,
                ':p' => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                ':rc' => bin2hex(random_bytes(6)),
            ]);
            $newUserId = (int) Database::pdo()->lastInsertId();

            if ($referrer !== false) {
                Database::pdo()->prepare(
                    'INSERT INTO affiliates (user_id, referred_by) VALUES (:uid, NULL)
                     ON DUPLICATE KEY UPDATE user_id = user_id'
                )->execute([':uid' => (int) $referrer['id']]);
                Database::pdo()->prepare(
                    'INSERT INTO affiliates (user_id, referred_by) VALUES (:uid, :rid)'
                )->execute([':uid' => $newUserId, ':rid' => (int) $referrer['id']]);
            }

            flash('success', 'Pendaftaran berhasil. Silakan login.');
            redirect('/auth/login.php');
        }
    }

    $errors = array_merge($errors, $validator->errors());
    rememberOld($_POST);
}

site_header('Daftar');
?>
<div class="max-w-md mx-auto">
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-8">
        <h1 class="text-2xl font-bold mb-1">Daftar Akun</h1>
        <p class="text-sm text-gray-500 mb-6">Buat akun baru untuk mulai order</p>

        <?php if ($errors): ?>
            <div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm">
                <?php foreach ($errors as $msg): ?><div><?= e($msg) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <div>
                <label class="block text-sm font-medium mb-1">Nama Tampilan</label>
                <input type="text" name="name" value="<?= e(old('name')) ?>" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                <p class="text-xs text-gray-400 mt-1">Nama yang tampil di seluruh halaman.</p>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Username</label>
                <input type="text" name="username" value="<?= e(old('username')) ?>" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
                <p class="text-xs text-gray-400 mt-1">Dipakai untuk login. Tidak akan pernah ditampilkan di mana pun.</p>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Email</label>
                <input type="email" name="email" value="<?= e(old('email')) ?>" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Password (min 8 karakter)</label>
                <input type="password" name="password" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Daftar</button>
        </form>

        <p class="text-sm text-center mt-6 text-gray-500">
            Sudah punya akun? <a href="/auth/login.php" class="text-primary underline">Login</a>
        </p>
    </div>
</div>
<?php
site_footer();
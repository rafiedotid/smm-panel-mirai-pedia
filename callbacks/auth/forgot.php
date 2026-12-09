<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/layout.php';
require dirname(__DIR__, 2) . '/includes/MailService.php';
require dirname(__DIR__, 2) . '/includes/MailTemplates.php';

$message = null;
$error = null;
$mailNote = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email tidak valid.';
    } else {
        $stmt = Database::pdo()->prepare('SELECT id, name, username FROM users WHERE email = :e');
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch();

        // Selalu tampilkan pesan sukses agar tidak membocorkan keberadaan email.
        $message = 'Jika email terdaftar, link reset akan dikirim.';

        if ($user !== false) {
            $token = bin2hex(random_bytes(32));
            Database::pdo()->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:uid, :th, :exp)'
            )->execute([
                ':uid' => $user['id'],
                ':th' => hash('sha256', $token),
                ':exp' => date('Y-m-d H:i:s', time() + 3600),
            ]);

            $resetUrl = rtrim((string) setting('app_url', ''), '/') . '/auth/reset.php?token=' . urlencode($token);

            $mailer = new MailService();
            if ($mailer->configured()) {
                $html = mailTemplate(
                    'Reset Password',
                    '<p>Halo <b>' . e(userDisplayName($user)) . '</b>,</p>'
                    . '<p>Kami menerima permintaan reset password untuk akun Anda. Link berikut berlaku 1 jam:</p>'
                    . '<p style="word-break:break-all;font-size:12px;color:#6879ef;">' . e($resetUrl) . '</p>'
                    . '<p>Jika Anda tidak meminta reset, abaikan email ini.</p>',
                    $resetUrl,
                    'Reset Password Sekarang'
                );
                $ok = $mailer->send($email, 'Reset Password - ' . (string) setting('site_name', 'SMM Panel'), $html);
                if ($ok) {
                    $mailNote = 'Email reset sudah dikirim ke <b>' . e($email) . '</b>.';
                } else {
                    $error = 'Gagal mengirim email. Coba lagi nanti atau hubungi admin.';
                    $message = null;
                }
            } else {
                $mailNote = 'SMTP belum dikonfigurasi di admin.';
                // Debug: tampilkan link.
                if (!empty(setting('debug_reset_url', '1'))) {
                    $mailNote .= ' Link reset: <a class="underline" href="' . e($resetUrl) . '">' . e($resetUrl) . '</a>';
                }
            }
        }
    }
}

site_header('Lupa Password');
?>
<div class="max-w-md mx-auto">
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-8">
        <h1 class="text-2xl font-bold mb-6">Reset Password</h1>
        <?php if ($message): ?>
            <div class="mb-4 p-3 rounded-lg bg-green-100 text-green-800 text-sm"><?= $message ?></div>
        <?php endif; ?>
        <?php if ($mailNote): ?>
            <div class="mb-4 p-3 rounded-lg bg-blue-100 text-blue-800 text-sm"><?= $mailNote ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <div>
                <label class="block text-sm font-medium mb-1">Email</label>
                <input type="email" name="email" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Kirim Link Reset</button>
        </form>
        <p class="text-sm text-center mt-6"><a href="/auth/login.php" class="text-primary underline">Kembali ke login</a></p>
    </div>
</div>
<?php
site_footer();
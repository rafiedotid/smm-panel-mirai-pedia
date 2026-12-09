<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require dirname(__DIR__, 2) . '/includes/layout.php';

if (Auth::check()) {
    redirect('/user/index.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::check();

    $identity = trim((string) ($_POST['identity'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($identity === '' || $password === '') {
        $error = 'Username/email dan password wajib diisi.';
    } elseif (!Auth::checkRateLimit('login:' . $identity)) {
        $seconds = Auth::lockoutSeconds('login:' . $identity);
        $error = "Terlalu banyak percobaan. Coba lagi dalam $seconds detik.";
    } elseif (Auth::attempt($identity, $password)) {
        Auth::clearAttempts('login:' . $identity);
        logUser((int) Auth::id(), 'login');
        redirect('/user/index.php');
    } else {
        $error = 'Kredensial salah.';
    }
}

site_header('Login');
?>
<div class="max-w-md mx-auto">
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-gray-200 p-8">
        <h1 class="text-2xl font-bold mb-1">Login</h1>
        <p class="text-sm text-gray-500 mb-6">Masuk ke akun Anda</p>

        <?php if ($error): ?>
            <div class="mb-4 p-3 rounded-lg bg-red-100 text-red-700 text-sm"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="space-y-4">
            <?= Csrf::field() ?>
            <div>
                <label class="block text-sm font-medium mb-1">Username / Email</label>
                <input type="text" name="identity" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Password</label>
                <input type="password" name="password" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-lg text-white font-semibold" style="background:var(--primary)">Login</button>
        </form>

        <p class="text-sm text-center mt-6 text-gray-500">
            Belum punya akun? <a href="/auth/register.php" class="text-primary underline">Daftar sekarang</a>
        </p>
        <p class="text-sm text-center mt-2 text-gray-500">
            <a href="/auth/forgot.php" class="text-gray-400 hover:underline">Lupa password?</a>
        </p>
    </div>
</div>
<?php
site_footer();
<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

// Layanan terbaik: paling banyak di-order.
// Query ini melibatkan JOIN ke seluruh tabel `orders` yang terus bertambah,
// jadi di-cache 10 menit supaya tidak dieksekusi ulang di setiap page view
// beranda (halaman dengan traffic tertinggi di panel).
$bestServices = cacheRemember('home_best_services', 600, function () {
    return Database::pdo()->query(
        'SELECT s.id, s.name, s.type, s.min, s.max, s.price, s.price_unit, s.refill, c.name AS category,
                COUNT(o.id) AS orders_count
           FROM services s
           LEFT JOIN categories c ON c.id = s.category_id
           LEFT JOIN orders o ON o.service_id = s.id
          WHERE s.status = 1
          GROUP BY s.id, s.name, s.type, s.min, s.max, s.price, s.price_unit, s.refill, c.name
          ORDER BY orders_count DESC, s.id ASC
          LIMIT 8'
    )->fetchAll();
});

// Statistik strip juga di-cache: angka total tidak perlu real-time detik ini,
// dan tanpa cache COUNT(*)/COUNT(status) di tabel orders akan full scan
// setiap kali ada pengunjung anonim membuka beranda.
$homeStats = cacheRemember('home_totals', 600, function () {
    $pdo = Database::pdo();
    return [
        'services' => (int) $pdo->query('SELECT COUNT(*) FROM services WHERE status = 1')->fetchColumn(),
        'orders'   => (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status <> 'canceled'")->fetchColumn(),
        'users'    => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    ];
});
$totalServices = $homeStats['services'];
$totalOrders = $homeStats['orders'];
$totalUsers = $homeStats['users'];

$siteName = (string) setting('site_name', 'SMM Panel');
$heroTitle = (string) setting('hero_title', '');
if ($heroTitle === '') {
    $heroTitle = 'Solusi ' . $siteName . ' Terlengkap';
}
$heroTagline = (string) setting('hero_tagline', '');
if ($heroTagline === '') {
    $heroTagline = (string) setting('seo_desc', 'Panel SMM terlengkap untuk kebutuhan social media Anda.');
}
$heroBadge = (string) setting('hero_badge', 'Terpercaya & Otomatis 24/7');
$heroBtn = (string) setting('hero_btn_text', 'Order Sekarang');

$faqs = [
    ['Bagaimana cara deposit saldo?', 'Masuk ke akun, buka menu Deposit, pilih jumlah dan metode pembayaran (gateway otomatis atau transfer manual). Saldo otomatis masuk setelah pembayaran diverifikasi.'],
    ['Berapa lama order diproses?', 'Order mulai diproses otomatis segera setelah dibuat. Estimasi waktu tergantung layanan, umumnya mulai dari beberapa menit hingga beberapa hari untuk layanan bertahap.'],
    ['Apakah tersedia fitur refill?', 'Ya. Layanan yang mendukung refill ditandai pada halaman layanan. Refill dapat diajukan untuk order berstatus completed/partial dalam masa garansi.'],
    ['Bagaimana jika order gagal atau error?', 'Jika provider gagal memproses, order ditandai error dan saldo tidak terpotong. Jika sudah terpotong, sistem akan mengembalikannya otomatis.'],
    ['Apa saja platform yang didukung?', 'Kami mendukung layanan Instagram, TikTok, Facebook, YouTube, Telegram, WhatsApp, dan banyak platform social media lainnya.'],
    ['Apakah bisa jadi reseller atau afiliasi?', 'Bisa. Panel menyediakan program afiliasi dengan komisi per deposit yang berhasil, serta grup harga khusus reseller.'],
];

site_header($siteName, (string) setting('seo_desc', $heroTagline));
?>
<!-- JSON-LD Organization -->
<script type="application/ld+json">
<?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => $siteName,
    'url' => rtrim((string) setting('app_url', ''), '/'),
    'logo' => (string) setting('og_image', ''),
    'description' => (string) setting('seo_desc', $heroTagline),
    'sameAs' => array_values(array_filter([
        (string) setting('social_instagram', ''),
        (string) setting('social_facebook', ''),
        (string) setting('social_twitter', ''),
        (string) setting('social_telegram', ''),
        (string) setting('social_youtube', ''),
    ])),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
</script>

<!-- HERO -->
<section class="pt-4 pb-14 sm:pt-10 sm:pb-20 border-b border-gray-200">
    <div class="grid lg:grid-cols-2 gap-10 lg:gap-14 items-center">
        <!-- Copy -->
        <div>
            <div class="inline-flex items-center gap-2 text-xs font-mono font-medium text-gray-500 mb-5">
                <span class="w-1.5 h-1.5 rounded-full" style="background:var(--primary)"></span>
                <?= e($heroBadge) ?>
            </div>
            <h1 class="font-display text-3xl sm:text-4xl lg:text-[2.75rem] font-extrabold leading-[1.12] tracking-tight text-ink mb-5">
                <?= e($heroTitle) ?>
            </h1>
            <p class="text-gray-500 text-base sm:text-lg leading-relaxed max-w-lg mb-8"><?= e($heroTagline) ?></p>

            <div class="flex flex-col sm:flex-row gap-3 mb-9">
                <a href="#layanan" class="w-full sm:w-auto text-center px-6 py-3.5 sm:py-3 rounded-xl text-white font-semibold text-sm shadow-sm hover:opacity-90 transition" style="background:var(--primary)"><?= e($heroBtn) ?></a>
                <?php if (!Auth::check()): ?>
                    <a href="/auth/register.php" class="w-full sm:w-auto text-center px-6 py-3.5 sm:py-3 rounded-xl ring-1 ring-gray-300 font-semibold text-sm text-ink hover:bg-gray-50 transition">Daftar Gratis</a>
                <?php endif; ?>
            </div>

            <!-- Stat strip -->
            <div class="flex items-center gap-6 sm:gap-8 flex-wrap border-t border-gray-200 pt-6">
                <div>
                    <div class="font-mono text-xl sm:text-2xl font-semibold text-ink"><?= number_format($totalServices) ?>+</div>
                    <div class="text-xs text-gray-500 mt-0.5">Layanan aktif</div>
                </div>
                <div class="w-px h-8 bg-gray-200"></div>
                <div>
                    <div class="font-mono text-xl sm:text-2xl font-semibold text-ink"><?= number_format($totalOrders) ?>+</div>
                    <div class="text-xs text-gray-500 mt-0.5">Order diproses</div>
                </div>
                <div class="w-px h-8 bg-gray-200"></div>
                <div>
                    <div class="font-mono text-xl sm:text-2xl font-semibold text-ink"><?= number_format($totalUsers) ?>+</div>
                    <div class="text-xs text-gray-500 mt-0.5">Member</div>
                </div>
            </div>
        </div>

        <!-- Signature: order ticket mockup -->
        <div class="lg:justify-self-end w-full max-w-sm mx-auto lg:mx-0">
            <div class="relative bg-white rounded-2xl ring-1 ring-gray-200 shadow-[0_1px_0_rgba(0,0,0,0.02)] overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <span class="font-mono text-xs text-gray-400">ORDER #IG-104829</span>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full bg-green-50 text-green-700">
                        <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> Diproses
                    </span>
                </div>
                <div class="border-y border-dashed border-gray-200 relative">
                    <span class="absolute -left-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full bg-[#f6f7f9]"></span>
                    <span class="absolute -right-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full bg-[#f6f7f9]"></span>
                    <dl class="px-5 py-4 space-y-3 font-mono text-xs">
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-400">LAYANAN</dt>
                            <dd class="text-ink text-right">Instagram Followers</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-400">TARGET</dt>
                            <dd class="text-ink">@akun_toko</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-gray-400">JUMLAH</dt>
                            <dd class="text-ink">1.000</dd>
                        </div>
                        <div class="pt-1">
                            <div class="h-1.5 w-full rounded-full bg-gray-100 overflow-hidden">
                                <div class="h-full rounded-full" style="width:64%;background:var(--primary)"></div>
                            </div>
                        </div>
                    </dl>
                </div>
                <div class="px-5 py-4 flex items-center justify-between">
                    <span class="text-xs text-gray-400">Total</span>
                    <span class="font-mono text-sm font-semibold" style="color:var(--primary)">Rp 9.500</span>
                </div>
            </div>
            <div class="flex justify-center gap-5 mt-5 text-xs text-gray-400 flex-wrap">
                <span class="inline-flex items-center gap-1.5"><?= icon('shield', 'w-3.5 h-3.5') ?> Aman &amp; terpercaya</span>
                <span class="inline-flex items-center gap-1.5"><?= icon('refresh', 'w-3.5 h-3.5') ?> Garansi refill</span>
            </div>
        </div>
    </div>
</section>

<!-- KEUNGGULAN -->
<section class="py-14 sm:py-20 border-b border-gray-200">
    <div class="mb-10">
        <h2 class="font-display text-2xl sm:text-3xl font-bold text-ink mb-2">Kenapa pilih kami</h2>
        <p class="text-gray-500 max-w-xl">Platform untuk mengembangkan social media dengan cepat, murah, dan otomatis.</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 lg:gap-8">
        <div class="border-t-2 pt-4" style="border-color:var(--primary)">
            <?= icon('zap', 'w-5 h-5 text-gray-400 mb-3') ?>
            <h3 class="font-semibold text-ink mb-1.5">Proses otomatis 24/7</h3>
            <p class="text-sm text-gray-500 leading-relaxed">Order diproses langsung secara otomatis tanpa antrean manual, kapan pun Anda butuhkan.</p>
        </div>
        <div class="border-t-2 pt-4" style="border-color:var(--primary)">
            <?= icon('coins', 'w-5 h-5 text-gray-400 mb-3') ?>
            <h3 class="font-semibold text-ink mb-1.5">Harga kompetitif</h3>
            <p class="text-sm text-gray-500 leading-relaxed">Harga terjangkau dengan margin terbaik, cocok untuk pemakaian pribadi maupun reseller.</p>
        </div>
        <div class="border-t-2 pt-4" style="border-color:var(--primary)">
            <?= icon('refresh', 'w-5 h-5 text-gray-400 mb-3') ?>
            <h3 class="font-semibold text-ink mb-1.5">Garansi refill</h3>
            <p class="text-sm text-gray-500 leading-relaxed">Layanan mendukung refill otomatis dengan masa garansi untuk hasil yang maksimal.</p>
        </div>
        <div class="border-t-2 pt-4" style="border-color:var(--primary)">
            <?= icon('shield', 'w-5 h-5 text-gray-400 mb-3') ?>
            <h3 class="font-semibold text-ink mb-1.5">Aman &amp; terpercaya</h3>
            <p class="text-sm text-gray-500 leading-relaxed">Transaksi aman, saldo terlindungi, dan dukungan pelanggan siap membantu Anda.</p>
        </div>
    </div>
</section>

<!-- CARA ORDER -->
<section class="py-14 sm:py-20 border-b border-gray-200">
    <div class="mb-10">
        <h2 class="font-display text-2xl sm:text-3xl font-bold text-ink mb-2">Cara order</h2>
        <p class="text-gray-500 max-w-xl">Empat langkah, dari daftar akun sampai order jalan otomatis.</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="font-mono text-2xl font-semibold mb-3" style="color:var(--primary)">01</div>
            <div class="font-semibold text-ink mb-1">Daftar akun</div>
            <p class="text-sm text-gray-500">Buat akun gratis lewat <a href="/auth/register.php" class="text-ink underline underline-offset-2">halaman daftar</a>.</p>
        </div>
        <div class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="font-mono text-2xl font-semibold mb-3" style="color:var(--primary)">02</div>
            <div class="font-semibold text-ink mb-1">Deposit saldo</div>
            <p class="text-sm text-gray-500">Top up lewat <a href="/user/deposit.php" class="text-ink underline underline-offset-2">deposit</a>, berbagai metode tersedia.</p>
        </div>
        <div class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="font-mono text-2xl font-semibold mb-3" style="color:var(--primary)">03</div>
            <div class="font-semibold text-ink mb-1">Pilih &amp; order</div>
            <p class="text-sm text-gray-500">Masukkan target dan jumlah, lalu <a href="/user/order.php" class="text-ink underline underline-offset-2">buat order</a>.</p>
        </div>
        <div class="rounded-xl ring-1 ring-gray-200 bg-white p-5">
            <div class="font-mono text-2xl font-semibold mb-3" style="color:var(--primary)">04</div>
            <div class="font-semibold text-ink mb-1">Proses otomatis</div>
            <p class="text-sm text-gray-500">Order berjalan otomatis, pantau di riwayat order.</p>
        </div>
    </div>
</section>

<!-- LAYANAN TERBAIK -->
<section id="layanan" class="py-14 sm:py-20 border-b border-gray-200">
    <div class="flex items-end justify-between mb-10 gap-4 flex-wrap">
        <div>
            <h2 class="font-display text-2xl sm:text-3xl font-bold text-ink mb-2">Layanan terbaik</h2>
            <p class="text-gray-500">Paling banyak dipesan oleh member kami.</p>
        </div>
        <a href="/services.php" class="text-sm font-semibold text-ink underline underline-offset-2 shrink-0">Semua layanan &rarr;</a>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($bestServices as $s): ?>
        <div class="bg-white rounded-xl ring-1 ring-gray-200 hover:ring-gray-300 transition flex flex-col overflow-hidden">
            <div class="p-5">
                <div class="text-xs font-mono text-gray-400 mb-1.5 flex items-center gap-1"><?= icon('folder', 'w-3 h-3') ?> <?= e($s['category'] ?? 'General') ?></div>
                <div class="text-sm font-semibold text-ink leading-snug"><?= e($s['name']) ?></div>
                <div class="mt-3 text-xs text-gray-500 flex items-center gap-1">
                    Min <?= number_format((int) $s['min']) ?> &ndash; <?= (int) $s['max'] > 999999 ? 'Unlimited' : number_format((int) $s['max']) ?>
                    <?= (int) $s['refill'] === 1 ? ' · Refill' : '' ?>
                </div>
            </div>
            <div class="mt-auto border-t border-dashed border-gray-200 px-5 py-4 flex items-center justify-between">
                <div class="font-mono font-semibold text-ink"><?= e(money($s['price'])) ?><?= (int) $s['price_unit'] > 1 ? '<span class="text-xs font-normal text-gray-400"> / ' . number_format((int) $s['price_unit']) . '</span>' : '' ?></div>
                <?php if (Auth::check()): ?>
                    <a href="/user/order.php?service=<?= (int) $s['id'] ?>" class="px-3.5 py-1.5 rounded-lg text-white text-xs font-semibold" style="background:var(--primary)">Order</a>
                <?php else: ?>
                    <a href="/auth/login.php" class="px-3.5 py-1.5 rounded-lg bg-gray-100 text-xs font-semibold text-ink hover:bg-gray-200 transition">Login</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- CTA -->
<section class="my-14 sm:my-20">
    <div class="rounded-2xl px-6 py-12 sm:px-14 sm:py-16 text-center text-white border-y-2 border-dashed border-white/25" style="background:var(--primary)">
        <h2 class="font-display text-2xl sm:text-3xl font-bold mb-3">Siap meningkatkan social media Anda?</h2>
        <p class="text-white/80 max-w-xl mx-auto mb-8">Mulai sekarang dan rasakan kemudahan order dengan proses 100% otomatis.</p>
        <div class="flex flex-col sm:flex-row justify-center gap-3">
            <a href="#layanan" class="px-6 py-3 rounded-xl bg-white text-ink font-semibold text-sm shadow-sm hover:opacity-90 transition">Mulai order</a>
            <?php if (!Auth::check()): ?>
                <a href="/auth/register.php" class="px-6 py-3 rounded-xl ring-1 ring-white/40 font-semibold text-sm hover:bg-white/10 transition">Daftar gratis</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- FAQ + JSON-LD -->
<section class="pb-4 max-w-2xl mx-auto" itemscope itemtype="https://schema.org/FAQPage">
    <h2 class="font-display text-2xl sm:text-3xl font-bold text-ink mb-8 text-center">Pertanyaan umum</h2>
    <div class="divide-y divide-gray-200 border-t border-b border-gray-200">
        <?php foreach ($faqs as $i => $faq): ?>
        <div itemscope itemprop="mainEntity" itemtype="https://schema.org/Question">
            <button type="button" data-faq-toggle class="w-full flex items-center justify-between gap-4 py-4 text-left font-medium text-ink hover:text-gray-600">
                <span itemprop="name"><?= e($faq[0]) ?></span>
                <span class="text-gray-400 shrink-0 transition-transform" data-faq-icon><?= icon('plus', 'w-4 h-4') ?></span>
            </button>
            <div data-faq-body class="hidden pb-4 text-sm text-gray-500 leading-relaxed" itemscope itemprop="acceptedAnswer" itemtype="https://schema.org/Answer">
                <span itemprop="text"><?= e($faq[1]) ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<script>
document.querySelectorAll('[data-faq-toggle]').forEach(btn => {
    btn.addEventListener('click', () => {
        const body = btn.nextElementSibling;
        const icon = btn.querySelector('[data-faq-icon]');
        const open = !body.classList.contains('hidden');
        body.classList.toggle('hidden', open);
        icon.style.transform = open ? 'rotate(0deg)' : 'rotate(45deg)';
    });
});
</script>
<?php
site_footer();

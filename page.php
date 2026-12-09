<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$slug = trim((string) ($_GET['slug'] ?? ''));

if ($slug === '') {
    redirect('/');
}

$stmt = Database::pdo()->prepare('SELECT * FROM pages WHERE slug = :slug AND status = 1');
$stmt->execute([':slug' => $slug]);
$page = $stmt->fetch();

if ($page === false) {
    http_response_code(404);
    site_header('Halaman Tidak Ditemukan');
    ?>
    <div class="min-h-[60vh] flex items-center justify-center px-4">
        <div class="max-w-md w-full text-center">
            <!-- Ikon 404 Sederhana -->
            <div class="inline-flex items-center justify-center w-24 h-24 rounded-full bg-gray-50 mb-6 text-gray-300">
                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-800 mb-3 tracking-tight">Halaman Tidak Ditemukan</h1>
            <p class="text-gray-500 mb-8 leading-relaxed">Maaf, halaman yang Anda cari mungkin telah dihapus, dipindahkan, atau memang tidak pernah ada.</p>
            <a href="/" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl text-white font-semibold text-sm transition-transform hover:-translate-y-0.5 hover:shadow-lg active:translate-y-0" style="background:var(--primary)">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Kembali ke Beranda
            </a>
        </div>
    </div>
    <?php
    site_footer();
    exit;
}

site_header((string) ($page['meta_title'] !== '' ? $page['meta_title'] : $page['title']), (string) $page['meta_desc']);
?>

<div class="max-w-4xl mx-auto mb-10">
    <!-- Navigasi Breadcrumb / Kembali -->
    <a href="/" class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-gray-800 mb-6 transition-colors group font-medium">
        <svg class="w-4 h-4 transition-transform group-hover:-translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
        </svg>
        Kembali ke Beranda
    </a>

    <!-- Container Artikel -->
    <article class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <!-- Bagian Header (Judul) -->
        <div class="px-6 py-8 md:px-10 md:py-10 bg-gray-50/50 border-b border-gray-100">
            <h1 class="text-3xl md:text-4xl font-extrabold tracking-tight" style="color:var(--primary)">
                <?= e($page['title']) ?>
            </h1>
        </div>
        
        <!-- Bagian Isi Konten -->
        <div class="px-6 py-8 md:px-10 md:py-10">
            <div class="article-content">
                <?= renderContent((string) $page['content']) ?>
            </div>
        </div>
    </article>
</div>

<?php
site_footer();
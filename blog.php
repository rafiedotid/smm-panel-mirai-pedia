<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/SeoService.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$post = null;

function blogExcerpt(string $html, int $max = 160): string
{
    $text = trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? '');
    if (mb_strlen($text) > $max) {
        return rtrim(mb_substr($text, 0, $max - 1)) . '…';
    }
    return $text;
}

function blogReadTime(string $html): int
{
    $words = str_word_count(strip_tags($html));
    return max(1, (int) ceil($words / 200));
}

function blogDate(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts !== false
        ? date('d M Y', $ts)
        : substr((string) $datetime, 0, 10);
}

function blogCover(int $seed): string
{
    $gradients = [
        ['from-indigo-500', 'to-blue-600', 'shadow-indigo-500/20'],
        ['from-pink-500', 'to-rose-500', 'shadow-pink-500/20'],
        ['from-amber-500', 'to-orange-500', 'shadow-amber-500/20'],
        ['from-emerald-400', 'to-teal-500', 'shadow-emerald-500/20'],
        ['from-sky-400', 'to-blue-500', 'shadow-sky-500/20'],
        ['from-fuchsia-500', 'to-purple-600', 'shadow-fuchsia-500/20'],
    ];
    $selected = $gradients[$seed % count($gradients)];
    return $selected[0] . ' ' . $selected[1] . ' ' . $selected[2];
}

if ($slug !== '') {
    $stmt = Database::pdo()->prepare("SELECT * FROM posts WHERE slug = :slug AND status = 1 AND type = 'blog'");
    $stmt->execute([':slug' => $slug]);
    $post = $stmt->fetch();
}

if ($post === null) {
    $stmt = Database::pdo()->query("SELECT * FROM posts WHERE status = 1 AND type = 'blog' ORDER BY created_at DESC LIMIT 12");
    $posts = $stmt->fetchAll();

    site_header('Blog', SeoService::description((string) setting('seo_desc', '')), SeoService::canonical('blog.php'));
    ?>
    
    <!-- Hero Section -->
    <section class="relative overflow-hidden rounded-[2rem] mb-12 p-10 md:p-16 text-white shadow-xl" style="background:linear-gradient(135deg, var(--primary), #4338ca)">
        <div class="absolute inset-0 opacity-[0.08]" style="background-image:radial-gradient(circle at 2px 2px, white 1px, transparent 0); background-size:32px 32px;"></div>
        <!-- Ornamen Dekoratif -->
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-white/10 rounded-full blur-3xl"></div>
        <div class="absolute -bottom-24 -left-24 w-72 h-72 bg-white/10 rounded-full blur-2xl"></div>
        
        <div class="relative max-w-2xl z-10">
            <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-bold bg-white/10 backdrop-blur-md ring-1 ring-white/20 mb-6 tracking-wide uppercase">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                Blog & Artikel
            </span>
            <h1 class="text-4xl md:text-5xl font-extrabold mb-4 tracking-tight text-transparent bg-clip-text bg-gradient-to-r from-white to-white/80">
                Wawasan & Tips
            </h1>
            <p class="text-lg text-white/90 leading-relaxed font-medium">
                Kumpulan artikel, strategi, dan informasi terbaru seputar layanan <?= e((string) setting('site_name', 'SMM Panel')) ?> untuk memaksimalkan pertumbuhan Anda.
            </p>
        </div>
    </section>

    <?php if ($posts === []): ?>
    <div class="flex flex-col items-center justify-center py-20 text-gray-400 bg-white rounded-3xl border border-gray-100 shadow-sm">
        <svg class="w-16 h-16 mb-4 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10l6 6v10a2 2 0 01-2 2z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14 4v6h6m-7 4H9m7 4H9"></path></svg>
        <p class="text-lg font-medium text-gray-500">Belum ada artikel yang dipublikasikan.</p>
    </div>
    <?php else: ?>
    
    <!-- Grid Artikel -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php foreach ($posts as $i => $p):
            $coverClasses = blogCover((int) $p['id']);
            $excerpt = blogExcerpt((string) $p['content'], 120);
        ?>
        <a href="/blog.php?slug=<?= e($p['slug']) ?>" class="group flex flex-col bg-white rounded-2xl border border-gray-100 shadow-sm hover:shadow-xl hover:-translate-y-1.5 transition-all duration-300 overflow-hidden">
            <!-- Cover Image Area -->
            <div class="h-48 bg-gradient-to-br <?= $coverClasses ?> relative flex items-center justify-center overflow-hidden">
                <div class="absolute inset-0 opacity-20" style="background-image:radial-gradient(circle at 10px 10px, white 2px, transparent 0); background-size:30px 30px;"></div>
                
                <!-- Inisial Monogram -->
                <div class="w-16 h-16 rounded-2xl bg-white/20 backdrop-blur-md ring-1 ring-white/40 flex items-center justify-center text-white text-3xl font-black shadow-lg transform group-hover:scale-110 transition-transform duration-500">
                    <?= e(mb_strtoupper(mb_substr((string) $p['title'], 0, 1))) ?>
                </div>
                
                <!-- Badge Kategori -->
                <span class="absolute top-4 left-4 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-black/30 backdrop-blur-sm text-white border border-white/10">
                    <?= e($p['type']) ?>
                </span>
            </div>
            
            <!-- Konten Artikel -->
            <div class="p-6 flex-1 flex flex-col">
                <div class="text-xs text-gray-500 mb-3 flex items-center gap-4 font-medium">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        <?= e(blogDate((string) $p['created_at'])) ?>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= blogReadTime((string) $p['content']) ?> mnt
                    </span>
                </div>
                
                <h2 class="font-bold text-xl leading-snug mb-3 text-gray-800 group-hover:text-blue-600 transition-colors line-clamp-2">
                    <?= e($p['title']) ?>
                </h2>
                
                <?php if ($excerpt !== ''): ?>
                <p class="text-sm text-gray-500 leading-relaxed flex-1 line-clamp-3">
                    <?= e($excerpt) ?>
                </p>
                <?php endif; ?>
            </div>
            
            <!-- Footer Card (Read More) -->
            <div class="px-6 py-4 border-t border-gray-50 bg-gray-50/50 group-hover:bg-blue-50/50 transition-colors flex items-center justify-between">
                <span class="text-sm font-bold text-blue-600">Baca Artikel</span>
                <svg class="w-5 h-5 text-blue-600 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path></svg>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php
} else {
    // Halaman Single Post
    $og = ['type' => 'article', 'url' => SeoService::canonical('blog.php?slug=' . rawurlencode((string) $post['slug']))];
    site_header(
        $post['title'],
        SeoService::description((string) ($post['meta_desc'] ?: strip_tags((string) $post['content']))),
        $og['url'],
        $og
    );
    $coverClasses = blogCover((int) $post['id']);
    $excerpt = blogExcerpt((string) $post['content'], 200);
    ?>
    
    <div class="max-w-4xl mx-auto mb-12">
        <!-- Navigasi Kembali -->
        <a href="/blog.php" class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 hover:text-gray-900 transition-colors group mb-6">
            <svg class="w-4 h-4 transform group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            Kembali ke Artikel
        </a>

        <!-- Container Artikel Utama -->
        <article class="bg-white rounded-[2rem] shadow-sm border border-gray-100 overflow-hidden">
            <!-- Header/Cover Artikel -->
            <div class="h-64 md:h-80 bg-gradient-to-br <?= $coverClasses ?> relative flex items-center justify-center">
                <div class="absolute inset-0 opacity-20" style="background-image:radial-gradient(circle at 15px 15px, white 2px, transparent 0); background-size:40px 40px;"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-black/20 to-transparent"></div>
                
                <div class="w-24 h-24 rounded-[2rem] bg-white/20 backdrop-blur-md ring-2 ring-white/40 flex items-center justify-center text-white text-4xl font-black shadow-2xl relative z-10 transform -translate-y-4">
                    <?= e(mb_strtoupper(mb_substr((string) $post['title'], 0, 1))) ?>
                </div>
            </div>

            <div class="px-6 py-10 md:px-12 md:py-14 -mt-16 relative z-20 bg-white rounded-t-[2.5rem]">
                <!-- Meta Info -->
                <div class="flex items-center gap-4 flex-wrap mb-6 justify-center md:justify-start">
                    <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider text-white shadow-md" style="background:var(--primary)">
                        <?= e($post['type']) ?>
                    </span>
                    <span class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-500">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        <?= e(blogDate((string) $post['created_at'])) ?>
                    </span>
                    <span class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-500">
                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= blogReadTime((string) $post['content']) ?> menit baca
                    </span>
                </div>

                <!-- Judul Artikel -->
                <h1 class="text-3xl md:text-5xl font-extrabold text-gray-900 leading-tight mb-8 text-center md:text-left tracking-tight">
                    <?= e($post['title']) ?>
                </h1>

                <!-- Excerpt / Lead Paragraph -->
                <?php if ($excerpt !== ''): ?>
                <div class="mb-10 text-xl md:text-2xl text-gray-500 leading-relaxed font-medium border-l-4 pl-6" style="border-color:var(--primary)">
                    <?= e($excerpt) ?>…
                </div>
                <?php endif; ?>

                <!-- Konten Utama -->
                <div class="article-content text-[1.05rem]">
                    <?= renderContent((string) $post['content']) ?>
                </div>
                
                <!-- Footer Artikel -->
                <div class="mt-12 pt-8 border-t border-gray-100 flex flex-col md:flex-row items-center justify-between gap-4 bg-gray-50 rounded-2xl p-6">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-gray-200 flex items-center justify-center text-gray-500 font-bold">
                            <?= mb_substr((string) setting('site_name', 'S'), 0, 1) ?>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-gray-900">Tim <?= e((string) setting('site_name', 'SMM Panel')) ?></p>
                            <p class="text-xs text-gray-500">Penulis Artikel</p>
                        </div>
                    </div>
                    
                    <a href="/blog.php" class="inline-flex items-center gap-2 text-sm font-bold text-blue-600 hover:text-blue-700 transition-colors bg-blue-50 px-5 py-2.5 rounded-xl hover:bg-blue-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                        Baca Artikel Lainnya
                    </a>
                </div>
            </div>
        </article>
    </div>
    <?php
}

site_footer();
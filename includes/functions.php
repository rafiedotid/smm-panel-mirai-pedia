<?php

declare(strict_types=1);

function setting(string $key, mixed $default = null): mixed
{
    static $settings = null;

    if ($settings === null) {
        $settings = [];
        $rows = Database::pdo()->query('SELECT skey, svalue FROM site_settings');
        foreach ($rows as $row) {
            $settings[$row['skey']] = $row['svalue'];
        }
    }

    return $settings[$key] ?? $default;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Render konten artikel/halaman. Konten yang berisi HTML tag ditampilkan apa
 * adanya (hasil editor). Konten berupa teks polos (dengan baris baru) diubah
 * otomatis jadi paragraf agar baris baru tidak menyatu.
 */
function renderContent(string $content): string
{
    $trimmed = trim($content);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('/<\/?[a-z][^>]*>/i', $trimmed) === 1) {
        return $content;
    }
    $lines = preg_split('/\r\n|\r|\n/', $trimmed);
    $lines = array_map('trim', $lines);
    $blocks = [];
    $para = [];
    foreach ($lines as $line) {
        if ($line === '') {
            if ($para !== []) {
                $blocks[] = '<p>' . implode("<br>\n", $para) . '</p>';
                $para = [];
            }
            continue;
        }
        $para[] = e($line);
    }
    if ($para !== []) {
        $blocks[] = '<p>' . implode("<br>\n", $para) . '</p>';
    }
    return implode("\n", $blocks);
}

/**
 * Nama tampilan user. Selalu pakai `name` (fallback ke username kalau belum ada)
 * agar username akun TIDAK pernah bocor ke tampilan.
 */
function userDisplayName(array $user, string $fallback = 'Pengguna'): string
{
    $name = trim((string) ($user['name'] ?? ''));
    if ($name === '') {
        $name = trim((string) ($user['username'] ?? ''));
    }
    return $name !== '' ? $name : $fallback;
}

function multiSearch(string $search, array $cols, string $prefix, array &$params): string
{
    $terms = preg_split('/\s*,\s*/', trim($search), -1, PREG_SPLIT_NO_EMPTY);
    if ($terms === []) {
        return '';
    }
    $parts = [];
    $i = 0;
    foreach ($terms as $t) {
        $sub = [];
        foreach ($cols as $col) {
            [$expr, $kind] = $col;
            $key = ':' . $prefix . $i++;
            if ($kind === 'eq') {
                $sub[] = $expr . ' = ' . $key;
                $params[$key] = (int) $t;
            } else {
                $sub[] = $expr . ' LIKE ' . $key;
                $params[$key] = '%' . $t . '%';
            }
        }
        $parts[] = '(' . implode(' OR ', $sub) . ')';
    }
    return ' AND (' . implode(' OR ', $parts) . ')';
}

function statusClause(array $statuses, string $prefix, string $col, array &$params): string
{
    $statuses = array_values(array_filter($statuses, static fn ($s) => is_string($s) && trim($s) !== ''));
    if ($statuses === []) {
        return '';
    }
    $ph = [];
    foreach ($statuses as $i => $s) {
        $key = ':' . $prefix . $i;
        $ph[] = $key;
        $params[$key] = $s;
    }
    return ' AND ' . $col . ' IN (' . implode(', ', $ph) . ')';
}

/**
 * Cache sederhana berbasis file untuk query berat yang dipanggil di
 * halaman dengan traffic tinggi (mis. beranda publik, dashboard admin).
 * Tujuannya: agar query agregat (COUNT/SUM/JOIN besar) di tabel yang
 * terus bertambah (orders, deposits, dst.) tidak dieksekusi ulang di
 * SETIAP page view, cukup sekali per $ttlSeconds.
 *
 * Bukan pengganti Redis/Memcached untuk trafik sangat tinggi multi-server,
 * tapi cukup untuk mengurangi beban database di single-server / traffic
 * menengah tanpa menambah dependency baru.
 */
function cacheRemember(string $key, int $ttlSeconds, callable $compute): mixed
{
    $dir = dirname(__DIR__) . '/storage/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $file = $dir . '/q_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $key) . '.json';

    if (is_file($file) && (time() - filemtime($file)) < $ttlSeconds) {
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
    }

    $value = $compute();
    @file_put_contents($file, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);

    return $value;
}

function icon(string $name, string $class = 'w-4 h-4'): string
{
    return '<svg class="' . $class . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="/assets/icons.svg#i-' . $name . '"></use></svg>';
}

/**
 * Registrasi service worker + tombol "Install App" (PWA) mengambang.
 * Dipanggil sekali di setiap layout (site/user/admin).
 */
function pwaInstallPrompt(): void
{
    ?>
    <div id="pwaInstallBar" class="hidden fixed bottom-4 inset-x-4 sm:inset-x-auto sm:right-4 sm:left-auto sm:w-80 z-50">
        <div class="bg-white rounded-2xl shadow-lg ring-1 ring-gray-200 p-4 flex items-start gap-3">
            <span class="w-9 h-9 rounded-lg flex items-center justify-center text-white shrink-0" style="background:var(--primary,#6879ef)"><?= icon('zap', 'w-4 h-4') ?></span>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-ink">Pasang aplikasi</p>
                <p class="text-xs text-gray-500 mt-0.5 leading-relaxed">Akses lebih cepat dari layar utama, tanpa buka browser.</p>
                <div class="flex items-center gap-2 mt-3">
                    <button type="button" id="pwaInstallBtn" class="px-3 py-1.5 rounded-lg text-white text-xs font-semibold hover:opacity-90 transition" style="background:var(--primary,#6879ef)">Install</button>
                    <button type="button" id="pwaDismissBtn" class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-500 hover:bg-gray-50 transition">Nanti saja</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function () {
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }

        var DISMISS_KEY = 'pwaInstallDismissedAt';
        var DISMISS_DAYS = 14;
        var bar = document.getElementById('pwaInstallBar');
        var installBtn = document.getElementById('pwaInstallBtn');
        var dismissBtn = document.getElementById('pwaDismissBtn');
        var deferredPrompt = null;

        function isStandalone() {
            return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        }

        function wasDismissedRecently() {
            var raw = localStorage.getItem(DISMISS_KEY);
            if (!raw) return false;
            var days = (Date.now() - parseInt(raw, 10)) / 86400000;
            return days < DISMISS_DAYS;
        }

        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            deferredPrompt = event;
            if (!isStandalone() && !wasDismissedRecently() && bar) {
                bar.classList.remove('hidden');
            }
        });

        if (installBtn) {
            installBtn.addEventListener('click', function () {
                if (!deferredPrompt) return;
                deferredPrompt.prompt();
                deferredPrompt.userChoice.finally(function () {
                    deferredPrompt = null;
                    bar.classList.add('hidden');
                });
            });
        }

        if (dismissBtn) {
            dismissBtn.addEventListener('click', function () {
                localStorage.setItem(DISMISS_KEY, String(Date.now()));
                bar.classList.add('hidden');
            });
        }

        window.addEventListener('appinstalled', function () {
            if (bar) bar.classList.add('hidden');
        });
    })();
    </script>
    <?php
}

/**
 * Label tampilan untuk tipe layanan (digunakan di API & admin).
 * Nilai mentah disimpan di services.type, label standar panel SMM di response API.
 */
function serviceTypeLabel(string $type): string
{
    return match (strtolower(trim($type))) {
        'primary', 'default', '' => 'Default',
        'custom_comments', 'custom comments', 'custom_comment' => 'Custom Comments',
        'comment_likes', 'comment likes', 'comment_like' => 'Comment Likes',
        'package' => 'Package',
        'mentions' => 'Mentions',
        'mentions_hashtag' => 'Mentions Hashtag',
        'mentions_user' => 'Mentions User',
        'mentions_media' => 'Mentions Media',
        'mentions_media_like' => 'Mentions Media Like',
        'subscriptions', 'subscription' => 'Subscriptions',
        'vip' => 'VIP',
        default => ucwords(str_replace(['_', '-'], ' ', $type)),
    };
}

/**
 * Balik dari label/alias ke nilai mentah services.type (untuk filter API).
 */
function serviceTypeToRaw(string $type): string
{
    return match (strtolower(trim($type))) {
        'default', 'primary' => 'primary',
        'custom comments', 'custom_comments', 'custom_comment' => 'custom_comments',
        'comment likes', 'comment_likes', 'comment_like' => 'comment_likes',
        'package' => 'package',
        'mentions' => 'mentions',
        'mentions hashtag', 'mentions_hashtag' => 'mentions_hashtag',
        'mentions user', 'mentions_user' => 'mentions_user',
        'mentions media', 'mentions_media' => 'mentions_media',
        'mentions media like', 'mentions_media_like' => 'mentions_media_like',
        'subscriptions', 'subscription' => 'subscriptions',
        'vip' => 'vip',
        default => strtolower(str_replace([' ', '-'], '_', trim($type))),
    };
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash(string $key, mixed $value): void
{
    $_SESSION['flash'][$key] = $value;
}

function flashGet(string $key, mixed $default = null): mixed
{
    $value = $_SESSION['flash'][$key] ?? $default;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function old(string $key, string $default = ''): string
{
    $old = $_SESSION['old'][$key] ?? $default;
    unset($_SESSION['old'][$key]);
    return (string) $old;
}

function rememberOld(array $values): void
{
    $_SESSION['old'] = $values;
}

/**
 * Cari kredensial provider dari config (secret tidak pernah masuk DB plaintext
 * kecuali admin mengisinya langsung di UI; API key dicek ke config fallback).
 */
function providerCredentials(int $providerId): array
{
    $stmt = Database::pdo()->prepare('SELECT * FROM providers WHERE id = :id');
    $stmt->execute([':id' => $providerId]);
    $provider = $stmt->fetch();

    if ($provider === false) {
        return ['api_key' => '', 'secret_key' => ''];
    }

    $config = require dirname(__DIR__) . '/config/config.php';
    $adapterKey = $provider['adapter'];

    $configCreds = $config['provider'][$adapterKey] ?? [];

    $apiKey    = $provider['api_key_encrypted'] ?: ($configCreds['api_key'] ?? '');
    $secretKey = $provider['secret_key_encrypted'] ?: ($configCreds['secret_key'] ?? '');

    if (str_starts_with((string) $apiKey, 'enc:')) {
        $apiKey = decryptValue(substr((string) $apiKey, 4));
    }
    if (str_starts_with((string) $secretKey, 'enc:')) {
        $secretKey = decryptValue(substr((string) $secretKey, 4));
    }

    return [
        'api_key'    => (string) $apiKey,
        'secret_key' => (string) $secretKey,
        'api_url'    => $provider['api_url'],
    ];
}

function encryptValue(string $plain): string
{
    $config = require dirname(__DIR__) . '/config/config.php';
    $key = $config['app']['encryption_key'] ?? '';
    if ($key === '') {
        return 'plain:' . $plain;
    }
    $iv = openssl_random_pseudo_bytes(16);
    $data = openssl_encrypt($plain, 'AES-256-CBC', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv);
    return 'enc:' . base64_encode($iv . $data);
}

function decryptValue(string $payload): string
{
    $config = require dirname(__DIR__) . '/config/config.php';
    $key = $config['app']['encryption_key'] ?? '';
    $raw = base64_decode($payload, true);
    if ($raw === false || $key === '') {
        return '';
    }
    $iv = substr($raw, 0, 16);
    $data = substr($raw, 16);
    return openssl_decrypt($data, 'AES-256-CBC', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv) ?: '';
}

function money(int|float|string $amount): string
{
    $currency = setting('currency', 'IDR');
    return $currency . ' ' . number_format((float) $amount, 0, ',', '.');
}

function clientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function userAgent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

function flashErrors(array $errors): void
{
    foreach ($errors as $field => $message) {
        flash('error_' . $field, $message);
    }
}

function csrfAuthHandler(): void
{
    if (!Csrf::verify($_POST['_token'] ?? '')) {
        http_response_code(419);
        exit('Session kadaluarsa, silakan muat ulang halaman.');
    }
}

function logUser(int $userId, string $action): void
{
    Database::pdo()->prepare(
        'INSERT INTO user_logs (user_id, action, ip_address, user_agent, created_at)
         VALUES (:uid, :action, :ip, :ua, NOW())'
    )->execute([':uid' => $userId, ':action' => $action, ':ip' => clientIp(), ':ua' => userAgent()]);
}

function paginate(int $total, int $perPage = 25): array
{
    $current = max(1, (int) ($_GET['page'] ?? 1));
    $last = max(1, (int) ceil($total / $perPage));
    $current = min($current, $last);

    return [
        'total'   => $total,
        'perPage' => $perPage,
        'current' => $current,
        'last'    => $last,
        'offset'  => ($current - 1) * $perPage,
    ];
}

function renderPagination(array $pg, string $baseUrl): void
{
    if ($pg['last'] <= 1) {
        return;
    }

    $qs = $_GET;
    unset($qs['page']);
    $query = http_build_query($qs);
    $base = $baseUrl . ($query !== '' ? '?' . $query . '&' : '?');
    $cur = $pg['current'];
    $last = $pg['last'];
    $start = max(1, $cur - 2);
    $end = min($last, $cur + 2);

    echo '<div class="flex items-center gap-1.5 mt-4 flex-wrap text-sm">';
    echo '<span class="text-slate-500 mr-1">' . number_format($pg['total']) . ' data</span>';

    if ($cur > 1) {
        echo '<a class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" href="' . e($base) . ($cur - 1) . '">&laquo; Prev</a>';
    }
    if ($start > 1) {
        echo '<a class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" href="' . e($base) . '1">1</a>';
        if ($start > 2) {
            echo '<span class="px-1 text-slate-400">&hellip;</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        if ($i === $cur) {
            echo '<span class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg text-white font-semibold" style="background:var(--primary)">' . $i . '</span>';
        } else {
            echo '<a class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" href="' . e($base) . $i . '">' . $i . '</a>';
        }
    }
    if ($end < $last) {
        if ($end < $last - 1) {
            echo '<span class="px-1 text-slate-400">&hellip;</span>';
        }
        echo '<a class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" href="' . e($base) . $last . '">' . $last . '</a>';
    }
    if ($cur < $last) {
        echo '<a class="min-w-[2.25rem] text-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50" href="' . e($base) . ($cur + 1) . '">Next &raquo;</a>';
    }
    echo '</div>';
}

function multiselectScript(): void
{
    ?>
    <script>
    /* Multi-select & salin data tabel (data-multiselect="1" + td data-copy-key), output dipisah koma */
    (function () {
        var tables = document.querySelectorAll('table[data-multiselect="1"]');
        if (!tables.length) return;
        var selected = [];
        var bar = document.createElement('div');
        bar.style.cssText = 'position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom));z-index:60;display:none;flex-wrap:wrap;align-items:center;gap:8px;background:#111827;color:#fff;border-radius:12px;padding:10px 14px;font-size:13px;box-shadow:0 10px 30px rgba(0,0,0,.35);font-family:ui-sans-serif,system-ui,sans-serif;max-width:640px;margin:0 auto';
        document.body.appendChild(bar);

        var statusCfg = null;
        tables.forEach(function (t) {
            if (t.dataset.msStatusForm) {
                statusCfg = { formId: t.dataset.msStatusForm };
            }
        });

        tables.forEach(function (t) {
            var headRow = t.querySelector('thead tr');
            if (!headRow) return;
            var th = document.createElement('th');
            th.className = 'px-4 py-3 w-10';
            var all = document.createElement('input');
            all.type = 'checkbox'; all.className = 'ms-all';
            th.appendChild(all);
            headRow.insertBefore(th, headRow.firstChild);

            t.querySelectorAll('tbody tr').forEach(function (tr) {
                if (tr.querySelector('td[colspan]')) return;
                var td = document.createElement('td');
                td.className = 'px-4 py-3 w-10';
                var cb = document.createElement('input');
                cb.type = 'checkbox'; cb.className = 'ms-row';
                td.appendChild(cb);
                tr.insertBefore(td, tr.firstChild);
                cb.addEventListener('change', function () { toggleRow(tr, cb.checked); });
            });

            all.addEventListener('change', function () {
                t.querySelectorAll('.ms-row').forEach(function (c) {
                    c.checked = all.checked;
                    toggleRow(c.closest('tr'), all.checked);
                });
            });
        });

        function rowData(tr) {
            var d = {};
            tr.querySelectorAll('td[data-copy-key]').forEach(function (td) {
                d[td.dataset.copyKey] = td.textContent.trim().replace(/^#/, '');
            });
            return d;
        }
        function toggleRow(tr, on) {
            var idx = selected.indexOf(tr);
            if (on && idx < 0) selected.push(tr);
            if (!on && idx >= 0) selected.splice(idx, 1);
            renderBar();
        }
        function copyText(t) {
            function ok() {
                var n = t.split(/[,\n]/).filter(function (s) { return s.trim() !== ''; }).length;
                toast('Tersalin ' + n + ' data');
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(t).then(ok, function () { fallback(t); ok(); });
            } else { fallback(t); ok(); }
        }
        function fallback(t) {
            var ta = document.createElement('textarea');
            ta.value = t; ta.style.cssText = 'position:fixed;opacity:0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
        }
        function toast(m) {
            var f = document.createElement('div');
            f.textContent = m;
            f.style.cssText = 'position:fixed;bottom:70px;right:16px;background:#111827;color:#fff;padding:8px 14px;border-radius:10px;font-size:13px;z-index:70;box-shadow:0 8px 20px rgba(0,0,0,.3)';
            document.body.appendChild(f);
            setTimeout(function () { f.remove(); }, 1400);
        }
        function renderBar() {
            var n = selected.length;
            bar.innerHTML = '';
            if (!n) { bar.style.display = 'none'; return; }
            bar.style.display = 'flex';
            var lbl = document.createElement('span');
            lbl.textContent = n + ' dipilih';
            bar.appendChild(lbl);

            var keys = [];
            selected.forEach(function (tr) {
                Object.keys(rowData(tr)).forEach(function (k) { if (keys.indexOf(k) < 0) keys.push(k); });
            });
            keys.forEach(function (k) {
                var b = document.createElement('button');
                b.textContent = 'Salin ' + k;
                b.style.cssText = 'background:#4f46e5;color:#fff;border:0;border-radius:8px;padding:8px 12px;cursor:pointer;min-height:36px';
                b.onclick = function () {
                    copyText(selected.map(function (tr) { return rowData(tr)[k] || ''; }).join(', '));
                };
                bar.appendChild(b);
            });
            var csv = document.createElement('button');
            csv.textContent = 'Salin baris (CSV)';
            csv.style.cssText = 'background:#374151;color:#fff;border:0;border-radius:8px;padding:8px 12px;cursor:pointer;min-height:36px';
            csv.onclick = function () {
                copyText(selected.map(function (tr) {
                    var d = rowData(tr);
                    return keys.map(function (k) { return d[k] || ''; }).join(', ');
                }).join('\n'));
            };
            bar.appendChild(csv);

            if (statusCfg) {
                var stSel = document.createElement('select');
                stSel.style.cssText = 'background:#1f2937;color:#fff;border:1px solid #4b5563;border-radius:8px;padding:8px 10px;cursor:pointer;min-height:36px';
                ['pending', 'processing', 'in_progress', 'partial', 'completed', 'canceled'].forEach(function (s) {
                    var o = document.createElement('option');
                    o.value = s;
                    o.textContent = s;
                    stSel.appendChild(o);
                });
                bar.appendChild(stSel);
                var stBtn = document.createElement('button');
                stBtn.textContent = 'Ubah Status';
                stBtn.style.cssText = 'background:#16a34a;color:#fff;border:0;border-radius:8px;padding:8px 12px;cursor:pointer;min-height:36px';
                stBtn.onclick = function () {
                    var ids = selected.map(function (tr) { return (rowData(tr)['id'] || '').trim(); })
                        .filter(function (v) { return v !== ''; });
                    if (!ids.length) return;
                    var f = document.getElementById(statusCfg.formId);
                    if (!f) return;
                    f.querySelector('input[name="ids"]').value = ids.join(',');
                    f.querySelector('input[name="status"]').value = stSel.value;
                    f.submit();
                };
                bar.appendChild(stBtn);
            }

            var cl = document.createElement('button');
            cl.textContent = 'Batal';
            cl.style.cssText = 'background:transparent;color:#9ca3af;border:1px solid #4b5563;border-radius:8px;padding:8px 12px;cursor:pointer;min-height:36px';
            cl.onclick = function () {
                selected.forEach(function (tr) { var c = tr.querySelector('.ms-row'); if (c) c.checked = false; });
                selected = []; renderBar();
            };
            bar.appendChild(cl);
        }
    })();
    </script>
    <?php
}

function tableSortScript(): void
{
    ?>
    <script>
    /* Sort tabel asc/desc dengan klik header. Semua tabel dengan <thead> otomatis aktif.
       Baris detail (td colspan) ikut terbawa bersama baris induknya. */
    (function () {
        var style = document.createElement('style');
        style.textContent = 'th.sortable{cursor:pointer;user-select:none;}th.sortable:hover{background:#f3f4f6;}th.sortable .sort-arrow{display:inline-block;width:12px;margin-left:4px;font-size:10px;color:#6b7280;}';
        document.head.appendChild(style);

        function cellVal(cell) {
            if (!cell) return { type: 'str', v: '' };
            var raw = (cell.innerText || cell.textContent || '').replace(/\s+/g, ' ').trim();
            if (/^\d{4}-\d{2}-\d{2}(\s|T)/.test(raw)) {
                var ts = new Date(raw.replace(' ', 'T')).getTime();
                return { type: 'num', v: isNaN(ts) ? raw.toLowerCase() : ts };
            }
            var cleaned = raw.replace(/[^0-9,.\-]/g, '').replace(/\./g, '').replace(',', '.');
            if (cleaned !== '' && cleaned !== '-' && /^-?\d+(\.\d+)?$/.test(cleaned)) {
                return { type: 'num', v: parseFloat(cleaned) };
            }
            return { type: 'str', v: raw.toLowerCase() };
        }

        document.querySelectorAll('table').forEach(function (table) {
            var headRow = table.querySelector('thead tr');
            if (!headRow) return;
            Array.prototype.forEach.call(headRow.children, function (th) {
                if (th.querySelector('input, select')) return;
                th.classList.add('sortable');
                th.title = 'Klik untuk urutkan';
                th.addEventListener('click', function () {
                    var colIdx = Array.prototype.indexOf.call(headRow.children, th);
                    var tbody = table.querySelector('tbody');
                    if (!tbody) return;

                    var groups = [];
                    var cur = null;
                    Array.prototype.forEach.call(tbody.children, function (tr) {
                        if (tr.querySelector('td[colspan]')) {
                            if (cur) cur.detail.push(tr);
                            return;
                        }
                        cur = { main: tr, detail: [tr] };
                        groups.push(cur);
                    });

                    var prevCol = table.dataset.sortCol || '';
                    var prevDir = table.dataset.sortDir || '';
                    var dir = (prevCol === String(colIdx) && prevDir === 'asc') ? 'desc' : 'asc';
                    table.dataset.sortCol = String(colIdx);
                    table.dataset.sortDir = dir;

                    groups.sort(function (a, b) {
                        var va = cellVal(a.main.cells[colIdx]);
                        var vb = cellVal(b.main.cells[colIdx]);
                        var r = va.type === 'num' && vb.type === 'num'
                            ? (va.v - vb.v)
                            : String(va.v).localeCompare(String(vb.v));
                        return dir === 'asc' ? r : -r;
                    });

                    groups.forEach(function (g) {
                        g.detail.forEach(function (tr) { tbody.appendChild(tr); });
                    });

                    Array.prototype.forEach.call(headRow.children, function (h) {
                        var arrow = h.querySelector('.sort-arrow');
                        if (arrow) arrow.remove();
                        h.classList.remove('sort-active');
                    });
                    if (th.querySelector('.sort-arrow')) th.querySelector('.sort-arrow').remove();
                    var arrow = document.createElement('span');
                    arrow.className = 'sort-arrow';
                    arrow.textContent = dir === 'asc' ? '\u25B2' : '\u25BC';
                    th.appendChild(arrow);
                    th.classList.add('sort-active');
                });
            });
        });
    })();
    </script>
    <?php
}

function logAdmin(int $adminId, string $action, ?string $targetType = null, ?string $targetId = null): void
{
    Database::pdo()->prepare(
        'INSERT INTO admin_logs (admin_id, action, target_type, target_id, ip_address, user_agent, created_at)
         VALUES (:aid, :action, :ttype, :tid, :ip, :ua, NOW())'
    )->execute([
        ':aid' => $adminId, ':action' => $action, ':ttype' => $targetType,
        ':tid' => $targetId, ':ip' => clientIp(), ':ua' => userAgent(),
    ]);
}
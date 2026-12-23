<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Statuses that actively hold a court slot. */
const BLOCKING_STATUSES = ['pending', 'confirmed'];

/**
 * Automatically finish reservations whose play time has already ended
 * so courts immediately become available again.
 */
function sync_expired_reservations(): void
{
    static $ran = false;
    if ($ran) return;
    $ran = true;

    $today = date('Y-m-d');
    $now   = date('H:i:s');
    $pdo   = db();

    // Confirmed sessions whose time is up -> completed
    $pdo->prepare("UPDATE reservations
                   SET status = 'completed'
                   WHERE status = 'confirmed'
                     AND (play_date < ? OR (play_date = ? AND end_time <= ?))")
        ->execute([$today, $today, $now]);

    // Unconfirmed pending requests whose time already passed -> cancelled
    $pdo->prepare("UPDATE reservations
                   SET status = 'cancelled'
                   WHERE status = 'pending'
                     AND (play_date < ? OR (play_date = ? AND end_time <= ?))")
        ->execute([$today, $today, $now]);
}

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function peso($amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid request token. Please go back and try again.');
    }
}

function valid_date(?string $d): bool
{
    if (!$d) return false;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

/** "HH:MM" -> minutes since midnight, or null if invalid. */
function time_to_min(?string $t): ?int
{
    if (!$t || !preg_match('/^(\d{2}):(\d{2})(:\d{2})?$/', $t, $m)) return null;
    $h = (int)$m[1];
    $i = (int)$m[2];
    if ($h > 24 || $i > 59) return null;
    return $h * 60 + $i;
}

function min_to_time(int $min): string
{
    return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
}

/** "18:00" -> "6:00 PM" */
function nice_time(string $t): string
{
    $min = time_to_min($t);
    $h = intdiv($min, 60) % 24;
    return sprintf('%d:%02d %s', ($h % 12) ?: 12, $min % 60, $h < 12 ? 'AM' : 'PM');
}

function nice_date(string $d): string
{
    return date('D, M j, Y', strtotime($d));
}

/** Is the court free for [start, end) on that date? */
function court_is_free(int $courtId, string $date, string $start, string $end, ?int $ignoreId = null): bool
{
    sync_expired_reservations();
    $sql = "SELECT COUNT(*) FROM reservations
            WHERE court_id = ? AND play_date = ?
              AND status IN ('pending','confirmed')
              AND start_time < ? AND end_time > ?";
    $params = [$courtId, $date, $end, $start];
    if ($ignoreId) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreId;
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn() === 0;
}

function get_court(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM courts WHERE id = ? AND active = 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function active_courts(): array
{
    return db()->query('SELECT * FROM courts WHERE active = 1 ORDER BY sort_order, name')->fetchAll();
}

function generate_reference(): string
{
    return 'PB-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function status_badge(string $status): string
{
    return '<span class="badge badge-' . e($status) . '">' . e(ucfirst($status)) . '</span>';
}

function payment_badge(string $status): string
{
    $labels = [
        'unpaid'           => 'Unpaid',
        'for_verification' => 'For Verification',
        'paid'             => 'Paid',
    ];
    $label = $labels[$status] ?? ucfirst($status);
    return '<span class="badge badge-pay-' . e($status) . '">' . e($label) . '</span>';
}

function get_settings(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    foreach (db()->query('SELECT k, v FROM settings') as $row) {
        $cache[$row['k']] = $row['v'];
    }
    return $cache;
}

function save_upload_image(array $file, string $destDir, string $prefix): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'file' => null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Image upload failed. Please try again.'];
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image must be 5 MB or smaller.'];
    }
    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, or WEBP images are allowed.'];
    }
    if (!is_dir($destDir)) {
        mkdir($destDir, 0775, true);
    }
    $name = $prefix . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $name)) {
        return ['ok' => false, 'error' => 'Could not save uploaded image.'];
    }
    return ['ok' => true, 'file' => $name];
}

function page_header(string $title, string $active = 'book'): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#062c1e">
    <title><?= e($title) ?> | Greengrove Pickleball</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: 1 ?>">
</head>
<body>
<div class="gg-loader" id="ggLoader" aria-hidden="true" style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:#062c1e">
    <div class="gg-loader-inner">
        <div class="gg-loader-ring">
            <img src="assets/logo.jpg" alt="Greengrove Pickleball Club" width="74" height="74" style="width:74px;height:74px;border-radius:50%;object-fit:cover">
        </div>
        <div class="gg-loader-text">Greengrove Pickleball</div>
        <div class="gg-loader-bar"><span></span></div>
    </div>
</div>
<div class="admin-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <aside class="sidebar sidebar-customer" id="siteSidebar">
        <div class="sidebar-head">
            <a class="brand" href="index.php">
                <img class="sidebar-logo" src="assets/logo.jpg" alt="Greengrove Pickleball Club">
                <span>Greengrove<small>Pickleball Club</small></span>
            </a>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">Booking</div>
            <a href="index.php" class="<?= $active === 'book' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                Book a Court
            </a>
            <a href="lookup.php" class="<?= $active === 'lookup' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                My Booking
            </a>
        </nav>

        <div class="sidebar-foot">
            <div class="sidebar-hours">
                <small>Operating Hours</small>
                <strong><?= e(nice_time(min_to_time(OPEN_HOUR * 60))) ?> – <?= e(nice_time(min_to_time(CLOSE_HOUR * 60))) ?></strong>
                <span>Open Daily</span>
            </div>
            <a class="sidebar-admin-btn" href="admin/login.php">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                Admin Login
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <div class="mobile-bar mobile-bar-customer">
            <button type="button" class="menu-btn" id="menuBtn" aria-label="Open menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <img class="mobile-logo" src="assets/logo.jpg" alt="Greengrove">
            <span class="mobile-title">Greengrove Pickleball</span>
            <a class="mobile-admin-btn" href="admin/login.php">Admin</a>
        </div>
        <main class="admin-content">
<?php
}

function page_footer(): void
{
    ?>
        </main>
        <footer class="footer">© <?= date('Y') ?> Greengrove Pickleball Club</footer>
    </div>
</div>
<script>
(function () {
    const sb = document.getElementById('siteSidebar');
    const bg = document.getElementById('sidebarBackdrop');
    const btn = document.getElementById('menuBtn');
    const toggle = (open) => { sb.classList.toggle('open', open); bg.classList.toggle('open', open); };
    if (btn) btn.addEventListener('click', () => toggle(!sb.classList.contains('open')));
    if (bg) bg.addEventListener('click', () => toggle(false));

    const loader = document.getElementById('ggLoader');
    const hideLoader = () => {
        if (!loader || loader.dataset.hidden) return;
        loader.dataset.hidden = '1';
        loader.classList.add('done');
        loader.style.opacity = '0';
        loader.style.pointerEvents = 'none';
        setTimeout(() => { loader.style.display = 'none'; }, 320);
    };
    window.addEventListener('load', () => setTimeout(hideLoader, 180));
    setTimeout(hideLoader, 1800);
})();
</script>
</body>
</html>
<?php
}

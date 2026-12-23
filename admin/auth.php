<?php
require_once __DIR__ . '/../includes/functions.php';

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_admin(bool $json = false): void
{
    if (admin_logged_in()) return;
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not logged in']);
    } else {
        header('Location: login.php');
    }
    exit;
}

function admin_header(string $title, string $active = 'board'): void
{
    $loggedIn = admin_logged_in();
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title><?= e($title) ?> | Greengrove Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/style.css?v=<?= @filemtime(__DIR__ . '/../assets/style.css') ?: 1 ?>">
</head>
<body class="<?= $loggedIn ? 'admin-body' : '' ?>">
<div class="gg-loader gg-loader-admin" id="ggLoader" aria-hidden="true" style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:#0f172a">
    <div class="gg-loader-inner">
        <div class="gg-loader-ring">
            <img src="../assets/logo.jpg" alt="Greengrove Admin" width="74" height="74" style="width:74px;height:74px;border-radius:50%;object-fit:cover">
        </div>
        <div class="gg-loader-text">Greengrove Admin</div>
        <div class="gg-loader-bar"><span></span></div>
    </div>
</div>
<?php if ($loggedIn): ?>
<div class="admin-shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <aside class="sidebar" id="adminSidebar">
        <div class="sidebar-head">
            <a class="brand" href="index.php">
                <img class="sidebar-logo" src="../assets/logo.jpg" alt="Greengrove Pickleball Club">
                <span>Greengrove<small>Pickleball Club · Admin</small></span>
            </a>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">Operations</div>
            <a href="index.php" class="<?= $active === 'board' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                Court Schedule
            </a>
            <a href="courts.php" class="<?= $active === 'courts' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><line x1="12" y1="4" x2="12" y2="20"/><line x1="2" y1="12" x2="22" y2="12"/></svg>
                Manage Courts
            </a>
            <a href="payment_settings.php" class="<?= $active === 'payment' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                Payment Settings
            </a>

            <div class="nav-label">Account & Site</div>
            <a href="password.php" class="<?= $active === 'password' ? 'active' : '' ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Change Password
            </a>
            <a href="../index.php" target="_blank">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                View Booking Site
            </a>
        </nav>

        <div class="sidebar-foot">
            <div class="sidebar-user">
                <span class="avatar"><?= e(strtoupper(substr($_SESSION['admin_user'], 0, 1))) ?></span>
                <div>
                    <strong><?= e($_SESSION['admin_user']) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
            <a class="sidebar-logout" href="logout.php" title="Logout">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Logout
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <div class="mobile-bar">
            <button type="button" class="menu-btn" id="menuBtn" aria-label="Open menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <span class="mobile-title"><?= e($title) ?></span>
        </div>
        <main class="admin-content">
<?php else: ?>
<main class="container">
<?php endif;
}

function admin_footer(): void
{
    if (admin_logged_in()): ?>
        </main>
    </div>
</div>
<script>
(function () {
    const sb = document.getElementById('adminSidebar');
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
<?php else: ?>
</main>
<script>
(function () {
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
<?php endif; ?>
</body>
</html>
<?php
}

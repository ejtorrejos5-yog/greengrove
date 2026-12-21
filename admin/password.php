<?php
require_once __DIR__ . '/auth.php';
require_admin();

$msg = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $st->execute([$_SESSION['admin_id']]);
    $hash = $st->fetchColumn();
    $new = $_POST['new'] ?? '';

    if (!password_verify($_POST['current'] ?? '', $hash)) {
        $msg = 'Current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $msg = 'New password must be at least 8 characters.';
    } elseif ($new !== ($_POST['confirm'] ?? '')) {
        $msg = 'New passwords do not match.';
    } else {
        db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['admin_id']]);
        $msg = 'Password updated.';
        $ok = true;
    }
}

admin_header('Change Password', 'password');
?>
<div class="card login-box">
    <h2>Change Password</h2>
    <?php if ($msg): ?><div class="alert <?= $ok ? 'alert-success' : 'alert-error' ?>"><?= e($msg) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <label>Current password <input type="password" name="current" required></label>
        <label>New password <input type="password" name="new" minlength="8" required></label>
        <label>Confirm new password <input type="password" name="confirm" minlength="8" required></label>
        <button class="btn" type="submit" style="width:100%">Update Password</button>
    </form>
</div>
<?php admin_footer(); ?>

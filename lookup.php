<?php
require_once __DIR__ . '/includes/functions.php';

sync_expired_reservations();

$email    = trim($_POST['email'] ?? '');
$bookings = [];
$msg      = '';
$searched = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $searched = true;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Please enter a valid Gmail / email address.';
    } else {
        $st = db()->prepare('SELECT r.*, c.name AS court_name, c.surface
                             FROM reservations r
                             JOIN courts c ON c.id = r.court_id
                             WHERE LOWER(r.email) = LOWER(?)
                             ORDER BY r.play_date DESC, r.start_time DESC
                             LIMIT 25');
        $st->execute([$email]);
        $bookings = $st->fetchAll();
        if (!$bookings) {
            $msg = 'No bookings found for ' . $email . '.';
        }
    }
}

page_header('My Booking', 'lookup');
?>
<div class="card" style="max-width:760px;margin:0 auto">
    <h2>Check My Booking</h2>
    <p style="color:var(--text-muted);font-size:.9rem;margin-top:-6px">Enter the Gmail / email address you used when booking to view your reservations.</p>

    <form method="post" class="search-form" style="margin-bottom:20px">
        <?= csrf_field() ?>
        <label style="flex:1;min-width:220px">Gmail / Email address
            <input type="email" name="email" value="<?= e($email) ?>" placeholder="yourname@gmail.com" required autofocus>
        </label>
        <button class="btn" type="submit">Find My Bookings</button>
    </form>

    <?php if ($msg): ?>
        <div class="alert alert-error"><?= e($msg) ?></div>
    <?php endif; ?>

    <?php if ($bookings): ?>
        <p style="font-size:.86rem;color:var(--text-muted);margin-bottom:14px">
            Found <strong><?= count($bookings) ?></strong> booking<?= count($bookings) > 1 ? 's' : '' ?> for <strong><?= e($email) ?></strong>
        </p>
        <div style="display:flex;flex-direction:column;gap:14px">
        <?php foreach ($bookings as $b): ?>
            <div style="border:1px solid var(--border);border-radius:12px;padding:16px;background:var(--surface-subtle)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
                    <div>
                        <strong style="font-family:var(--font-display);font-size:1rem"><?= e($b['court_name']) ?></strong>
                        <small style="color:var(--text-muted)"> · <?= e($b['surface']) ?> · Ref: <?= e($b['reference']) ?></small>
                    </div>
                    <?= status_badge($b['status']) ?>
                </div>
                <table>
                    <tr><th style="width:120px">Player</th><td><?= e($b['player_name']) ?> (<?= (int)$b['players'] ?> players)</td></tr>
                    <tr><th>Date</th><td><?= e(nice_date($b['play_date'])) ?></td></tr>
                    <tr><th>Time</th><td><strong><?= e(nice_time($b['start_time'])) ?> – <?= e(nice_time($b['end_time'])) ?></strong></td></tr>
                    <tr><th>Total</th><td class="num"><strong><?= peso($b['total']) ?></strong></td></tr>
                    <tr><th>Payment</th><td><?= ($b['payment_method'] ?? 'cash') === 'gcash' ? 'GCash' : 'Cash at Court' ?> <?= payment_badge($b['payment_status'] ?? 'unpaid') ?><?php if (!empty($b['payment_ref'])): ?><br><small style="color:var(--text-muted)">GCash Ref: <?= e($b['payment_ref']) ?></small><?php endif; ?></td></tr>
                </table>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php page_footer(); ?>

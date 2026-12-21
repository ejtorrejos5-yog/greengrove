<?php
require_once __DIR__ . '/includes/functions.php';

$ref = trim($_GET['ref'] ?? '');
$st = db()->prepare('SELECT r.*, c.name AS court_name, c.surface FROM reservations r JOIN courts c ON c.id = r.court_id WHERE r.reference = ?');
$st->execute([$ref]);
$b = $st->fetch();

page_header('Booking Received');
if (!$b): ?>
    <div class="alert alert-error">Booking not found.</div>
    <p><a href="index.php">← Back to booking</a></p>
<?php else: ?>
    <div class="card" style="max-width:600px;margin:0 auto">
        <div class="alert alert-success">Thank you, <strong><?= e($b['player_name']) ?></strong>! Your court reservation request has been received.</div>
        <div class="ref-box">
            <small>Booking Reference</small>
            <strong><?= e($b['reference']) ?></strong>
        </div>
        <p style="color:var(--text-muted);font-size:.88rem;text-align:center;margin-top:-6px">You can check your booking status anytime on <a href="lookup.php">My Booking</a> using your Gmail / email address.</p>
        <table>
            <tr><th>Court</th><td><?= e($b['court_name']) ?> (<?= e($b['surface']) ?>)</td></tr>
            <tr><th>Date</th><td><?= e(nice_date($b['play_date'])) ?></td></tr>
            <tr><th>Time</th><td><?= e(nice_time($b['start_time'])) ?> – <?= e(nice_time($b['end_time'])) ?></td></tr>
            <tr><th>Players</th><td><?= (int)$b['players'] ?></td></tr>
            <tr><th>Total</th><td><strong><?= peso($b['total']) ?></strong></td></tr>
            <tr><th>Payment</th><td><?= $b['payment_method'] === 'gcash' ? 'GCash' : 'Cash at Court' ?> <?= payment_badge($b['payment_status'] ?? 'unpaid') ?><?php if (!empty($b['payment_ref'])): ?><br><small style="color:var(--text-muted)">Ref: <?= e($b['payment_ref']) ?></small><?php endif; ?></td></tr>
            <tr><th>Status</th><td><?= status_badge($b['status']) ?></td></tr>
        </table>
        <p style="margin-top:20px"><a class="btn" href="index.php?date=<?= e($b['play_date']) ?>">Book Another Slot</a></p>
    </div>
<?php endif;
page_footer();

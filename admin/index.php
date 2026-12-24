<?php
require_once __DIR__ . '/auth.php';
require_admin();
sync_expired_reservations();

$pdo    = db();
$today  = date('Y-m-d');
$nowT   = date('H:i:s');
$courts = active_courts();

$q = function (string $sql, array $p = []) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchColumn();
};

$openHours   = (CLOSE_HOUR - OPEN_HOUR) * max(1, count($courts));
$bookedHours = (float)$q("SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))) / 3600, 0)
                          FROM reservations WHERE play_date = ? AND status IN ('pending','confirmed','completed')", [$today]);

$stats = [
    'today'    => (int)$q("SELECT COUNT(*) FROM reservations WHERE play_date = ? AND status <> 'cancelled'", [$today]),
    'pending'  => (int)$q("SELECT COUNT(*) FROM reservations WHERE status = 'pending' AND play_date >= ?", [$today]),
    'playing'  => (int)$q("SELECT COUNT(*) FROM reservations WHERE play_date = ? AND status IN ('pending','confirmed')
                           AND start_time <= ? AND end_time > ?", [$today, $nowT, $nowT]),
    'util'     => round($bookedHours / $openHours * 100),
    'revenue'  => (float)$q("SELECT COALESCE(SUM(total), 0) FROM reservations WHERE play_date = ? AND status IN ('confirmed','completed')", [$today]),
];

admin_header('Court Schedule', 'board');
?>
<div class="page-head">
    <div>
        <h1>Court Schedule</h1>
        <p>Live court monitoring, reservations, and daily utilization.</p>
    </div>
    <a href="courts.php" class="btn btn-outline btn-sm">Manage Courts & Prices</a>
</div>
<div class="stats">
    <div class="stat"><div class="lbl">Bookings today</div><div class="num"><?= $stats['today'] ?></div></div>
    <div class="stat accent-amber"><div class="lbl">Pending approval</div><div class="num"><?= $stats['pending'] ?></div></div>
    <div class="stat accent-green"><div class="lbl">Courts in use now</div><div class="num"><?= $stats['playing'] ?> / <?= count($courts) ?></div></div>
    <div class="stat"><div class="lbl">Court utilization today</div><div class="num"><?= $stats['util'] ?>%</div></div>
    <div class="stat"><div class="lbl">Confirmed revenue today</div><div class="num" style="font-size:1.5rem"><?= peso($stats['revenue']) ?></div></div>
</div>

<div class="admin-layout">
    <div>
        <div class="card">
            <div class="toolbar">
                <div class="group">
                    <button class="btn btn-outline btn-sm" id="prevBtn">‹</button>
                    <button class="btn btn-outline btn-sm" id="todayBtn">Today</button>
                    <button class="btn btn-outline btn-sm" id="nextBtn">›</button>
                    <h2 id="dayTitle" style="margin-left:6px"></h2>
                </div>
                <div class="group">
                    <input type="date" id="datePick">
                    <span class="live-pill"><span class="live-dot"></span><span id="lastUpdated">Live</span></span>
                </div>
            </div>
            <div class="timeline-wrap">
                <div class="timeline" id="board"></div>
            </div>
            <div class="state-legend">
                <span class="s-pending">Pending</span>
                <span class="s-verify">GCash to verify</span>
                <span class="s-confirmed">Confirmed (unpaid)</span>
                <span class="s-paid">Paid</span>
                <span class="s-done">Done</span>
            </div>
            <div class="legend" style="margin-top:8px">
                <span style="color:var(--text-muted)">Red line = current time · Click any booking to manage</span>
            </div>
        </div>

        <div class="card">
            <div class="toolbar">
                <h3 style="margin:0" id="listTitle">Reservations</h3>
                <label style="font-size:.88rem"><input type="checkbox" id="showCancelled"> Show cancelled</label>
            </div>
            <div class="table-wrap">
                <table class="resp-table">
                    <thead>
                    <tr><th>Time</th><th>Court</th><th>Player</th><th>Total</th><th>Payment</th><th>Status</th><th>Ref</th><th></th></tr>
                    </thead>
                    <tbody id="rows"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mini-cal" id="miniCal"></div>
</div>

<div class="modal-bg" id="modalBg">
    <div class="modal">
        <h3 id="mTitle"></h3>
        <dl id="mBody"></dl>
        <div id="mError"></div>
        <div class="actions" id="mActions"></div>
    </div>
</div>

<script>
window.ADMIN = {
    csrf: <?= json_encode(csrf_token()) ?>,
    today: <?= json_encode($today) ?>,
    openMin: <?= OPEN_HOUR * 60 ?>,
    closeMin: <?= CLOSE_HOUR * 60 ?>,
    courts: <?= json_encode(array_map(fn($c) => [
        'id' => (int)$c['id'], 'name' => $c['name'], 'surface' => $c['surface'], 'color' => $c['color'],
    ], $courts)) ?>
};
</script>
<script src="../assets/admin-board.js?v=<?= @filemtime(__DIR__ . '/../assets/admin-board.js') ?: 1 ?>"></script>
<?php admin_footer(); ?>

<?php
// JSON: per-day booking counts for a month (admin mini calendar)
require_once __DIR__ . '/auth.php';
require_admin(true);
sync_expired_reservations();
header('Content-Type: application/json');
header('Cache-Control: no-store');

$from = $_GET['from'] ?? '';
$to   = $_GET['to'] ?? '';
if (!valid_date($from) || !valid_date($to) || $from > $to) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid range']);
    exit;
}

$st = db()->prepare("SELECT play_date, COUNT(*) AS total, SUM(status = 'pending') AS pending
                     FROM reservations
                     WHERE play_date BETWEEN ? AND ? AND status <> 'cancelled'
                     GROUP BY play_date");
$st->execute([$from, $to]);

$days = [];
foreach ($st as $r) {
    $days[$r['play_date']] = ['total' => (int)$r['total'], 'pending' => (int)$r['pending']];
}
echo json_encode(['days' => (object)$days]);

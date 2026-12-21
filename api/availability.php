<?php
// Public: which court slots are currently booked on a given date (auto-releases finished bookings).
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$date = $_GET['date'] ?? '';
if (!valid_date($date)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date']);
    exit;
}

sync_expired_reservations();

$today = date('Y-m-d');
$nowT  = date('H:i:s');

if ($date === $today) {
    $st = db()->prepare("SELECT court_id, TIME_FORMAT(start_time, '%H:%i') AS s, TIME_FORMAT(end_time, '%H:%i') AS e
                         FROM reservations
                         WHERE play_date = ? AND status IN ('pending','confirmed') AND end_time > ?");
    $st->execute([$date, $nowT]);
} else {
    $st = db()->prepare("SELECT court_id, TIME_FORMAT(start_time, '%H:%i') AS s, TIME_FORMAT(end_time, '%H:%i') AS e
                         FROM reservations
                         WHERE play_date = ? AND status IN ('pending','confirmed')");
    $st->execute([$date]);
}

$booked = [];
$inUse  = [];
$nowHM  = date('H:i');

foreach ($st as $r) {
    $booked[$r['court_id']][] = [$r['s'], $r['e']];
    if ($date === $today && $r['s'] <= $nowHM && $r['e'] > $nowHM) {
        $inUse[$r['court_id']] = $r['e'];
    }
}

echo json_encode([
    'date'   => $date,
    'now'    => date('Y-m-d H:i'),
    'booked' => (object)$booked,
    'in_use' => (object)$inUse,
]);

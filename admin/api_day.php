<?php
// JSON: all reservations for one day (admin board)
require_once __DIR__ . '/auth.php';
require_admin(true);
sync_expired_reservations();
header('Content-Type: application/json');
header('Cache-Control: no-store');

$date = $_GET['date'] ?? '';
if (!valid_date($date)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date']);
    exit;
}

$st = db()->prepare("SELECT r.id, r.reference, r.court_id, c.name AS court_name, c.color,
                            r.player_name, r.email, r.phone, r.players, r.play_date,
                            TIME_FORMAT(r.start_time, '%H:%i') AS start_time,
                            TIME_FORMAT(r.end_time, '%H:%i') AS end_time,
                            r.total, r.payment_method, r.payment_status, r.payment_ref, r.payment_proof,
                            r.notes, r.status, r.created_at
                     FROM reservations r JOIN courts c ON c.id = r.court_id
                     WHERE r.play_date = ?
                     ORDER BY r.start_time, c.sort_order");
$st->execute([$date]);

echo json_encode(['reservations' => $st->fetchAll(), 'now' => date('Y-m-d H:i')]);

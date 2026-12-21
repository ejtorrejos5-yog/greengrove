<?php
// POST: change a reservation's booking status or payment status
require_once __DIR__ . '/auth.php';
require_admin(true);
header('Content-Type: application/json');

function fail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('POST required', 405);
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) fail('Invalid token', 403);

$id        = (int)($_POST['id'] ?? 0);
$status    = $_POST['status'] ?? '';
$payStatus = $_POST['payment_status'] ?? '';

if ($status === '' && $payStatus === '') fail('Nothing to update');
if ($status !== '' && !in_array($status, ['pending', 'confirmed', 'cancelled', 'completed'], true)) fail('Invalid status');
if ($payStatus !== '' && !in_array($payStatus, ['unpaid', 'for_verification', 'paid'], true)) fail('Invalid payment status');

$pdo = db();
$pdo->beginTransaction();
$st = $pdo->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
$st->execute([$id]);
$r = $st->fetch();
if (!$r) {
    $pdo->rollBack();
    fail('Reservation not found', 404);
}

// Reopening a cancelled reservation must not double-book the court
if ($status !== '' && $r['status'] === 'cancelled' && in_array($status, BLOCKING_STATUSES, true)) {
    $pdo->prepare('SELECT id FROM courts WHERE id = ? FOR UPDATE')->execute([$r['court_id']]);
    if (!court_is_free((int)$r['court_id'], $r['play_date'], $r['start_time'], $r['end_time'], (int)$r['id'])) {
        $pdo->rollBack();
        fail('Cannot reopen: that court and time is already taken by another booking.');
    }
}

if ($status !== '') {
    $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$status, $id]);
}
if ($payStatus !== '') {
    $pdo->prepare('UPDATE reservations SET payment_status = ? WHERE id = ?')->execute([$payStatus, $id]);
}
$pdo->commit();

echo json_encode(['ok' => true]);

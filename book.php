<?php
require_once __DIR__ . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
csrf_check();

$in = [];
foreach (['date', 'court_id', 'start', 'end', 'player_name', 'email', 'phone', 'players', 'notes', 'payment_method', 'payment_ref'] as $k) {
    $in[$k] = trim((string)($_POST[$k] ?? ''));
}
if (!in_array($in['payment_method'], ['gcash', 'cash'], true)) {
    $in['payment_method'] = 'cash';
}

$errors  = [];
$today   = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . BOOK_AHEAD_DAYS . ' days'));
$court   = get_court((int)$in['court_id']);
$startM  = time_to_min($in['start']);
$endM    = time_to_min($in['end']);
if ($endM === 0 && $startM !== null && $startM > 0) $endM = 24 * 60; // "00:00" end = midnight

if ($in['player_name'] === '') $errors[] = 'Full name is required.';
if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $in['phone'])) $errors[] = 'A valid phone number is required.';
$players = (int)$in['players'];
if ($players < 1 || $players > MAX_PLAYERS) $errors[] = 'Number of players must be 1 to ' . MAX_PLAYERS . '.';

if ($in['payment_method'] === 'gcash') {
    if ($in['payment_ref'] === '' || strlen($in['payment_ref']) < 6) {
        $errors[] = 'Please enter your GCash Reference Number.';
    }
} else {
    $in['payment_ref'] = '';
}

$openM  = OPEN_HOUR * 60;
$closeM = CLOSE_HOUR * 60;

if (!valid_date($in['date']) || $in['date'] < $today || $in['date'] > $maxDate) {
    $errors[] = 'Please choose a date between today and ' . nice_date($maxDate) . '.';
} elseif (!$court) {
    $errors[] = 'Please choose a court.';
} elseif ($startM === null || $endM === null) {
    $errors[] = 'Please enter a valid start and end time.';
} elseif ($endM <= $startM) {
    $errors[] = 'End time must be later than start time.';
} elseif ($startM < $openM || $endM > $closeM) {
    $errors[] = 'Courts are open from ' . nice_time(min_to_time($openM)) . ' to ' . nice_time(min_to_time($closeM)) . ' only.';
} elseif ($endM - $startM < MIN_BOOKING_MINUTES) {
    $errors[] = 'Minimum booking is ' . MIN_BOOKING_MINUTES . ' minutes.';
} elseif (MAX_BOOKING_HOURS > 0 && $endM - $startM > MAX_BOOKING_HOURS * 60) {
    $errors[] = 'Maximum booking is ' . MAX_BOOKING_HOURS . ' hours.';
} elseif ($in['date'] === $today && $startM < (int)date('G') * 60 + (int)date('i')) {
    $errors[] = 'That start time has already passed. Please choose a later time.';
}

// Optional receipt upload (only for GCash)
$proofFile = null;
if (!$errors && $in['payment_method'] === 'gcash' && !empty($_FILES['payment_proof'])) {
    $up = save_upload_image($_FILES['payment_proof'], __DIR__ . '/uploads/receipts', 'rcpt');
    if (!$up['ok']) {
        $errors[] = $up['error'];
    } else {
        $proofFile = $up['file'];
    }
}

if (!$errors) {
    $pdo   = db();
    $start = min_to_time($startM);
    $end   = min_to_time($endM);
    try {
        $pdo->beginTransaction();
        $pdo->prepare('SELECT id FROM courts WHERE id = ? FOR UPDATE')->execute([$court['id']]);

        if (!court_is_free((int)$court['id'], $in['date'], $start, $end)) {
            $pdo->rollBack();
            $errors[] = 'Sorry, ' . $court['name'] . ' is already booked during part of ' . nice_time($start) . ' – ' . nice_time($end) . '. Please pick another time.';
        } else {
            $ref       = generate_reference();
            $total     = round((($endM - $startM) / 60) * (float)$court['price_per_hour'], 2);
            $payStatus = $in['payment_method'] === 'gcash' ? 'for_verification' : 'unpaid';
            $pdo->prepare('INSERT INTO reservations
                    (reference, court_id, player_name, email, phone, players, play_date, start_time, end_time, total, payment_method, payment_status, payment_ref, payment_proof, notes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $ref, $court['id'], $in['player_name'], $in['email'], $in['phone'], $players,
                    $in['date'], $start, $end, $total,
                    $in['payment_method'], $payStatus, $in['payment_ref'] ?: null, $proofFile,
                    $in['notes'],
                ]);
            $pdo->commit();
            header('Location: success.php?ref=' . urlencode($ref));
            exit;
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors[] = 'Something went wrong while saving your booking. Please try again.';
    }
}

$_SESSION['flash'] = ['errors' => $errors, 'old' => $in];
$date = valid_date($in['date']) ? $in['date'] : $today;
header('Location: index.php?date=' . urlencode($date));
exit;

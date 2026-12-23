<?php
require_once __DIR__ . '/includes/functions.php';

$today   = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+' . BOOK_AHEAD_DAYS . ' days'));
$date    = $_GET['date'] ?? $today;
if (!valid_date($date) || $date < $today || $date > $maxDate) $date = $today;

$courts   = active_courts();
$settings = get_settings();

// Flash data from book.php after a failed submit
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$errors = $flash['errors'] ?? [];
$old = array_merge(
    ['player_name' => '', 'email' => '', 'phone' => '', 'players' => 4, 'notes' => '', 'court_id' => '', 'start' => '', 'end' => '', 'payment_method' => 'gcash', 'payment_ref' => ''],
    $flash['old'] ?? []
);

page_header('Book a Court');
?>
<section class="hero">
    <div class="hero-top">
        <div>
            <span class="hero-kicker">Open daily · <?= e(nice_time(min_to_time(OPEN_HOUR * 60))) ?> – <?= e(nice_time(min_to_time(CLOSE_HOUR * 60))) ?></span>
            <h1>Book your pickleball court</h1>
            <p>Check live court availability, pick any start and end time, and reserve in seconds — no account needed.</p>
        </div>
    </div>
    <div class="date-strip">
        <?php for ($i = 0; $i < 14; $i++):
            $d = date('Y-m-d', strtotime("+$i days"));
            ?>
            <a href="?date=<?= $d ?>" class="date-chip<?= $d === $date ? ' active' : '' ?>">
                <span><?= $i === 0 ? 'Today' : date('D', strtotime($d)) ?></span>
                <strong><?= date('j', strtotime($d)) ?></strong>
                <span><?= date('M', strtotime($d)) ?></span>
            </a>
        <?php endfor; ?>
        <form method="get" class="date-pick">
            <input type="date" name="date" min="<?= $today ?>" max="<?= $maxDate ?>" value="<?= e($date) ?>" onchange="this.form.submit()">
        </form>
    </div>
</section>

<div class="booking-layout">
    <div class="card">
        <div class="toolbar" style="margin-bottom:12px">
            <h2 style="margin:0;text-align:left"><?= e(nice_date($date)) ?></h2>
            <span class="live-pill"><span class="live-dot"></span><span id="lastUpdated">Live availability</span></span>
        </div>
        <div class="legend" style="margin:0 0 14px">
            <span class="l-free">Available</span>
            <span class="l-partial">Partially booked</span>
            <span class="l-booked">Fully booked</span>
            <span class="l-sel">Your selection</span>
            <span class="l-past">Past</span>
        </div>
        <div class="swipe-hint">← Swipe horizontally to view all courts →</div>
        <div class="table-wrap">
            <table class="slot-grid" id="slotGrid"></table>
        </div>
    </div>

    <div class="card sticky" id="reserveCard">
        <h3>Your Reservation</h3>
        <?php if ($errors): ?>
            <div class="alert alert-error"><?= implode('<br>', array_map('e', $errors)) ?></div>
        <?php endif; ?>

        <form method="post" action="book.php" id="bookingForm" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="date" value="<?= e($date) ?>">
            <div class="form-grid">
                <label class="full">Court
                    <select name="court_id" id="fCourt" required>
                        <option value="">Choose a court…</option>
                        <?php foreach ($courts as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> · <?= e($c['surface']) ?> · <?= peso($c['price_per_hour']) ?>/hr</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Start time
                    <input type="time" name="start" id="fStart" step="60" required>
                </label>
                <label>End time
                    <input type="time" name="end" id="fEnd" step="60" required>
                </label>
                <div class="full quick-dur" id="quickDur">
                    <span>Quick:</span>
                    <button type="button" data-min="30">30 min</button>
                    <button type="button" data-min="60">1 hr</button>
                    <button type="button" data-min="90">1.5 hr</button>
                    <button type="button" data-min="120">2 hr</button>
                    <button type="button" data-min="180">3 hr</button>
                </div>
                <div class="full" id="selSummary"></div>
                <label class="full">Full name
                    <input type="text" name="player_name" maxlength="120" value="<?= e($old['player_name']) ?>" required>
                </label>
                <label>Email
                    <input type="email" name="email" maxlength="120" value="<?= e($old['email']) ?>" required>
                </label>
                <label>Phone
                    <input type="tel" name="phone" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($old['phone']) ?>" required>
                </label>
                <label>No. of players
                    <input type="number" name="players" min="1" max="<?= MAX_PLAYERS ?>" value="<?= (int)$old['players'] ?>" required>
                </label>
                <label class="full">Notes (optional)
                    <textarea name="notes" maxlength="500" placeholder="e.g. paddle rental, open play"><?= e($old['notes']) ?></textarea>
                </label>

                <div class="full">
                    <div class="field-lbl">Payment Method</div>
                    <div class="pay-options">
                        <label class="pay-opt">
                            <input type="radio" name="payment_method" value="gcash" <?= $old['payment_method'] !== 'cash' ? 'checked' : '' ?>>
                            <span><strong>GCash</strong><small>Send via QR / Number</small></span>
                        </label>
                        <label class="pay-opt">
                            <input type="radio" name="payment_method" value="cash" <?= $old['payment_method'] === 'cash' ? 'checked' : '' ?>>
                            <span><strong>Cash at Court</strong><small>Pay upon arrival</small></span>
                        </label>
                    </div>
                </div>

                <div class="full gcash-box" id="gcashBox">
                    <div class="gcash-head">
                        <strong>GCash Payment Details</strong>
                        <span class="gcash-amt" id="gcashAmt">Select time first</span>
                    </div>
                    <?php if (!empty($settings['gcash_qr'])): ?>
                        <div class="gcash-qr-wrap">
                            <img src="uploads/<?= e($settings['gcash_qr']) ?>" alt="Greengrove GCash QR">
                        </div>
                    <?php endif; ?>
                    <div class="gcash-info">
                        <div><span>Account Name</span><strong><?= e($settings['gcash_name'] ?? 'Greengrove Pickleball Club') ?></strong></div>
                        <div>
                            <span>GCash Number</span>
                            <strong>
                                <span id="gcashNumText"><?= e($settings['gcash_number'] ?? '0917 000 0000') ?></span>
                                <button type="button" class="copy-btn" id="copyGcashBtn">Copy</button>
                            </strong>
                        </div>
                    </div>
                    <label style="margin-top:10px">GCash Reference No. *
                        <input type="text" name="payment_ref" id="fPayRef" maxlength="60" placeholder="e.g. 1029 3847 5612" value="<?= e($old['payment_ref']) ?>">
                    </label>
                    <label style="margin-top:8px">Receipt Screenshot (optional, JPG/PNG, max 5MB)
                        <input type="file" name="payment_proof" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>
            </div>
            <button type="submit" class="btn" id="submitBtn" style="width:100%;margin-top:12px" disabled>Reserve Court</button>
            <p style="font-size:.8rem;color:var(--gray);margin-bottom:0">
                Tip: tap the grid to fill in the court and time, then adjust the start/end time to any minute you like.
                Minimum <?= MIN_BOOKING_MINUTES ?> minutes<?= MAX_BOOKING_HOURS > 0 ? ', maximum ' . MAX_BOOKING_HOURS . ' hours' : '' ?>.
                Your booking stays <strong>pending</strong> until the staff confirms it.
            </p>
        </form>
    </div>
</div>

<!-- Mobile floating summary bar when a slot is picked -->
<div class="mobile-cta" id="mobileCta" hidden>
    <div class="mobile-cta-info">
        <strong id="mobileCtaTitle"></strong>
        <small id="mobileCtaSub"></small>
    </div>
    <a href="#reserveCard" class="btn btn-sm">Continue ↓</a>
</div>

<script>
window.GG = {
    date: <?= json_encode($date) ?>,
    openMin: <?= OPEN_HOUR * 60 ?>,
    closeMin: <?= CLOSE_HOUR * 60 ?>,
    minMin: <?= MIN_BOOKING_MINUTES ?>,
    maxMin: <?= MAX_BOOKING_HOURS * 60 ?>,
    courts: <?= json_encode(array_map(fn($c) => [
        'id' => (int)$c['id'], 'name' => $c['name'], 'surface' => $c['surface'],
        'price' => (float)$c['price_per_hour'], 'color' => $c['color'],
    ], $courts)) ?>,
    preselect: <?= json_encode($old['court_id'] ? ['court' => (int)$old['court_id'], 'start' => $old['start'], 'end' => $old['end']] : null) ?>
};
</script>
<script src="assets/slots.js?v=<?= @filemtime(__DIR__ . '/assets/slots.js') ?: 1 ?>"></script>
<?php page_footer(); ?>

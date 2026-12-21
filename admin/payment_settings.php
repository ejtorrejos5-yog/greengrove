<?php
require_once __DIR__ . '/auth.php';
require_admin();

$pdo   = db();
$flash = $_SESSION['pay_flash'] ?? null;
unset($_SESSION['pay_flash']);

function pay_flash(string $type, string $msg): void
{
    $_SESSION['pay_flash'] = ['type' => $type, 'msg' => $msg];
    header('Location: payment_settings.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name   = trim((string)($_POST['gcash_name'] ?? ''));
    $number = trim((string)($_POST['gcash_number'] ?? ''));

    if ($name === '' || $number === '') {
        pay_flash('error', 'GCash Account Name and Number are required.');
    }

    $upSet = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $upSet->execute(['gcash_name', $name]);
    $upSet->execute(['gcash_number', $number]);

    if (!empty($_POST['remove_qr'])) {
        $oldQr = get_settings()['gcash_qr'] ?? '';
        if ($oldQr && is_file(__DIR__ . '/../uploads/' . $oldQr)) {
            @unlink(__DIR__ . '/../uploads/' . $oldQr);
        }
        $upSet->execute(['gcash_qr', '']);
    } elseif (!empty($_FILES['gcash_qr']) && ($_FILES['gcash_qr']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = save_upload_image($_FILES['gcash_qr'], __DIR__ . '/../uploads', 'gcash-qr');
        if (!$up['ok']) pay_flash('error', $up['error']);

        $oldQr = get_settings()['gcash_qr'] ?? '';
        if ($oldQr && is_file(__DIR__ . '/../uploads/' . $oldQr)) {
            @unlink(__DIR__ . '/../uploads/' . $oldQr);
        }
        $upSet->execute(['gcash_qr', $up['file']]);
    }

    pay_flash('success', 'GCash payment details saved.');
}

$settings = get_settings();
admin_header('Payment Settings', 'payment');
?>
<div class="page-head">
    <div>
        <h1>Payment Settings</h1>
        <p>Configure the GCash account name, number, and QR code shown to customers when booking.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= e($flash['msg']) ?></div>
<?php endif; ?>

<div class="courts-layout">
    <div class="card">
        <h3>GCash Details</h3>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="form-grid">
                <label class="full">GCash Account Name
                    <input type="text" name="gcash_name" maxlength="120" value="<?= e($settings['gcash_name'] ?? '') ?>" required>
                </label>
                <label class="full">GCash Mobile Number
                    <input type="text" name="gcash_number" maxlength="30" value="<?= e($settings['gcash_number'] ?? '') ?>" placeholder="0917 000 0000" required>
                </label>
                <label class="full">Upload GCash QR Code (JPG/PNG/WEBP)
                    <input type="file" name="gcash_qr" accept="image/jpeg,image/png,image/webp">
                </label>
                <?php if (!empty($settings['gcash_qr'])): ?>
                    <label class="full" style="flex-direction:row;align-items:center;gap:8px;font-weight:500">
                        <input type="checkbox" name="remove_qr" value="1" style="width:auto"> Remove current QR code image
                    </label>
                <?php endif; ?>
            </div>
            <button type="submit" class="btn" style="width:100%;margin-top:16px">Save GCash Settings</button>
        </form>
    </div>

    <div class="card">
        <h3>Customer Preview</h3>
        <p style="color:var(--text-muted);font-size:.88rem;margin-top:-6px">This is what players will see when they select <strong>GCash</strong> on the booking page.</p>
        <div class="gcash-box" style="max-width:400px">
            <div class="gcash-head">
                <strong>GCash Payment Details</strong>
                <span class="gcash-amt">Pay ₱400.00</span>
            </div>
            <?php if (!empty($settings['gcash_qr'])): ?>
                <div class="gcash-qr-wrap">
                    <img src="../uploads/<?= e($settings['gcash_qr']) ?>" alt="GCash QR">
                </div>
            <?php else: ?>
                <div style="text-align:center;padding:18px;background:#fff;border-radius:8px;border:1px dashed #93c5fd;color:var(--text-muted);font-size:.82rem;margin-bottom:10px">
                    No QR code uploaded yet. Upload one on the left so customers can scan and pay.
                </div>
            <?php endif; ?>
            <div class="gcash-info">
                <div><span>Account Name</span><strong><?= e($settings['gcash_name'] ?? '') ?></strong></div>
                <div><span>GCash Number</span><strong><?= e($settings['gcash_number'] ?? '') ?></strong></div>
            </div>
        </div>
    </div>
</div>
<?php admin_footer(); ?>

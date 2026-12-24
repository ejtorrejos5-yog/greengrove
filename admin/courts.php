<?php
require_once __DIR__ . '/auth.php';
require_admin();

$pdo = db();
$flash = $_SESSION['courts_flash'] ?? null;
unset($_SESSION['courts_flash']);

function set_flash(string $type, string $msg): void
{
    $_SESSION['courts_flash'] = ['type' => $type, 'msg' => $msg];
    header('Location: courts.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $id      = (int)($_POST['id'] ?? 0);
        $name    = trim((string)($_POST['name'] ?? ''));
        $surface = trim((string)($_POST['surface'] ?? 'Outdoor'));
        $desc    = trim((string)($_POST['description'] ?? ''));
        $price   = (float)($_POST['price_per_hour'] ?? -1);
        $color   = trim((string)($_POST['color'] ?? '#2e7d32'));

        if ($name === '' || strlen($name) > 60) set_flash('error', 'Court name is required (max 60 characters).');
        if ($surface === '' || strlen($surface) > 60) $surface = 'Outdoor';
        if ($price < 0 || $price > 999999) set_flash('error', 'Please enter a valid hourly price.');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#2e7d32';

        if ($action === 'add') {
            $nextOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM courts')->fetchColumn();
            $pdo->prepare('INSERT INTO courts (name, surface, description, price_per_hour, color, sort_order, active) VALUES (?,?,?,?,?,?,1)')
                ->execute([$name, $surface, $desc, $price, $color, $nextOrder]);
            set_flash('success', $name . ' has been added.');
        } else {
            $st = $pdo->prepare('UPDATE courts SET name = ?, surface = ?, description = ?, price_per_hour = ?, color = ? WHERE id = ? AND active = 1');
            $st->execute([$name, $surface, $desc, $price, $color, $id]);
            set_flash('success', $name . ' has been updated.');
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $court = get_court($id);
        if (!$court) set_flash('error', 'Court not found.');

        $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM courts WHERE active = 1')->fetchColumn();
        if ($activeCount <= 1) {
            set_flash('error', 'You must keep at least one active court.');
        }

        $resCount = $pdo->prepare('SELECT COUNT(*) FROM reservations WHERE court_id = ?');
        $resCount->execute([$id]);
        if ((int)$resCount->fetchColumn() > 0) {
            // Preserve booking history by archiving instead of violating FK constraints
            $pdo->prepare('UPDATE courts SET active = 0 WHERE id = ?')->execute([$id]);
            set_flash('success', $court['name'] . ' was removed from booking (archived to keep past reservation history).');
        } else {
            $pdo->prepare('DELETE FROM courts WHERE id = ?')->execute([$id]);
            set_flash('success', $court['name'] . ' has been deleted.');
        }
    }
}

$courts = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM reservations r WHERE r.court_id = c.id AND r.status <> 'cancelled' AND r.play_date >= CURDATE()) AS upcoming
    FROM courts c WHERE c.active = 1 ORDER BY c.sort_order, c.id")->fetchAll();

admin_header('Manage Courts', 'courts');
?>
<div class="page-head">
    <div>
        <h1>Manage Courts</h1>
        <p>Add new pickleball courts, update hourly rates, or remove courts from booking.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>"><?= e($flash['msg']) ?></div>
<?php endif; ?>

<div class="courts-layout">
    <div class="card">
        <h3>Add New Court</h3>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <div class="form-grid">
                <label class="full">Court name
                    <input type="text" name="name" maxlength="60" placeholder="e.g. Court 5" required>
                </label>
                <label>Surface / Type
                    <select name="surface">
                        <option value="Indoor">Indoor</option>
                        <option value="Outdoor">Outdoor</option>
                        <option value="Covered">Covered</option>
                    </select>
                </label>
                <label>Price per hour (₱)
                    <input type="number" name="price_per_hour" min="0" step="0.01" placeholder="350" required>
                </label>
                <label class="full">Calendar color
                    <input type="color" name="color" value="#157347" class="color-input">
                </label>
                <label class="full">Description (optional)
                    <textarea name="description" maxlength="255" placeholder="e.g. Covered court with LED lights"></textarea>
                </label>
            </div>
            <button type="submit" class="btn" style="width:100%;margin-top:14px">+ Add Court</button>
        </form>
    </div>

    <div class="card">
        <h3>Active Courts (<?= count($courts) ?>)</h3>
        <div class="table-wrap">
            <table class="resp-table">
                <thead>
                <tr>
                    <th>Court</th>
                    <th>Type</th>
                    <th>Rate / Hour</th>
                    <th>Upcoming</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($courts as $c): ?>
                    <tr>
                        <td data-label="Court">
                            <span>
                                <span class="court-swatch" style="background:<?= e($c['color']) ?>"></span>
                                <strong><?= e($c['name']) ?></strong>
                                <?php if ($c['description']): ?>
                                    <br><small style="color:var(--text-muted)"><?= e($c['description']) ?></small>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Type"><?= e($c['surface']) ?></td>
                        <td data-label="Rate / Hour" class="num" style="font-weight:700;color:var(--brand-dark)"><?= peso($c['price_per_hour']) ?></td>
                        <td data-label="Upcoming" class="num"><?= (int)$c['upcoming'] ?></td>
                        <td class="td-act">
                            <div class="inline-actions">
                                <button type="button" class="btn btn-outline btn-sm edit-court-btn"
                                    data-court='<?= e(json_encode([
                                        'id' => (int)$c['id'],
                                        'name' => $c['name'],
                                        'surface' => $c['surface'],
                                        'price_per_hour' => (float)$c['price_per_hour'],
                                        'color' => $c['color'],
                                        'description' => (string)$c['description'],
                                    ])) ?>'>Edit / Price</button>
                                <form method="post" style="margin:0" onsubmit="return confirm('Delete <?= e(addslashes($c['name'])) ?>? It will no longer appear on the booking page.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-red btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Edit Court Modal -->
<div class="modal-bg" id="editModal">
    <div class="modal">
        <h3><span>Edit Court & Price</span></h3>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="eId">
            <div class="form-grid" style="margin-bottom:18px">
                <label class="full">Court name
                    <input type="text" name="name" id="eName" maxlength="60" required>
                </label>
                <label>Surface / Type
                    <select name="surface" id="eSurface">
                        <option value="Indoor">Indoor</option>
                        <option value="Outdoor">Outdoor</option>
                        <option value="Covered">Covered</option>
                    </select>
                </label>
                <label>Price per hour (₱)
                    <input type="number" name="price_per_hour" id="ePrice" min="0" step="0.01" required>
                </label>
                <label class="full">Calendar color
                    <input type="color" name="color" id="eColor" class="color-input">
                </label>
                <label class="full">Description
                    <textarea name="description" id="eDesc" maxlength="255"></textarea>
                </label>
            </div>
            <div class="actions">
                <button type="button" class="btn btn-outline" id="eCancel">Cancel</button>
                <button type="submit" class="btn">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('editModal');
    const close = () => modal.classList.remove('open');

    document.querySelectorAll('.edit-court-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const c = JSON.parse(btn.dataset.court);
            document.getElementById('eId').value = c.id;
            document.getElementById('eName').value = c.name;
            document.getElementById('eSurface').value = c.surface;
            document.getElementById('ePrice').value = c.price_per_hour;
            document.getElementById('eColor').value = c.color;
            document.getElementById('eDesc').value = c.description;
            modal.classList.add('open');
        });
    });

    document.getElementById('eCancel').addEventListener('click', close);
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
})();
</script>
<?php admin_footer(); ?>

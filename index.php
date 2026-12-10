<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/whapi.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'replace_gallon') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $personId = (int) ($_POST['person_id'] ?? 0);
        $qty = max(1, (int) ($_POST['qty'] ?? 1));
        $replacedAtRaw = trim($_POST['replaced_at'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        $replacedAt = $replacedAtRaw !== '' ? date('Y-m-d H:i:s', strtotime($replacedAtRaw)) : date('Y-m-d H:i:s');

        $stmtGroup = $pdo->prepare("SELECT id, name FROM groups WHERE id = ?");
        $stmtGroup->execute([$groupId]);
        $group = $stmtGroup->fetch();

        $stmtPerson = $pdo->prepare("SELECT id, name, group_id FROM people WHERE id = ? AND group_id = ?");
        $stmtPerson->execute([$personId, $groupId]);
        $person = $stmtPerson->fetch();

        if (!$group || !$person) {
            setFlash('error', 'Pilih Group dan Anggota yang valid.');
            header('Location: index.php');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $stock = getStock($pdo);
            if ((int) $stock['filled_count'] < $qty) {
                $pdo->rollBack();
                setFlash('error', "Stok galon tersedia tidak cukup (tersisa {$stock['filled_count']} galon). Silakan lakukan restock terlebih dahulu.");
                header('Location: index.php');
                exit;
            }

            $now = date('Y-m-d H:i:s');
            $pdo->prepare("UPDATE stock SET filled_count = filled_count - ?, empty_count = empty_count + ?, updated_at = ? WHERE id = 1")
                ->execute([$qty, $qty, $now]);

            $pdo->prepare("INSERT INTO gallon_replacements (group_id, group_name, person_id, person_name, qty, notes, replaced_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$group['id'], $group['name'], $person['id'], $person['name'], $qty, $notes, $replacedAt]);

            $pdo->commit();

            $newFilled = (int) $stock['filled_count'] - $qty;
            $newEmpty = (int) $stock['empty_count'] + $qty;
            $flashMsg = "Berhasil mencatat penggantian {$qty} galon di {$group['name']} oleh {$person['name']}.";
            $alertRes = checkAndSendLowStockAlert($pdo, $newFilled, $newEmpty, $group['name'], $person['name']);
            if ($alertRes !== null) {
                if ($alertRes['ok']) {
                    $flashMsg .= " Notifikasi WhatsApp warning stok terkirim.";
                } else {
                    $flashMsg .= " (Peringatan: gagal kirim notifikasi WA — {$alertRes['error']})";
                }
            }

            setFlash('success', $flashMsg);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }

        header('Location: index.php');
        exit;
    }

    if ($action === 'undo_replacement') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM gallon_replacements WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            if ($row) {
                $qty = (int) $row['qty'];
                $now = date('Y-m-d H:i:s');
                $pdo->prepare("UPDATE stock SET filled_count = filled_count + ?, empty_count = MAX(0, empty_count - ?), updated_at = ? WHERE id = 1")
                    ->execute([$qty, $qty, $now]);
                $pdo->prepare("DELETE FROM gallon_replacements WHERE id = ?")->execute([$id]);
                $pdo->commit();
                setFlash('success', "Catatan penggantian oleh {$row['person_name']} ({$row['group_name']}) dibatalkan dan stok dikembalikan.");
            } else {
                $pdo->rollBack();
                setFlash('error', 'Data penggantian tidak ditemukan.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Gagal membatalkan data: ' . $e->getMessage());
        }

        header('Location: index.php');
        exit;
    }
}

$stock = getStock($pdo);
$groups = getGroupsWithPeople($pdo);

$currentMonth = date('Y-m');
$stmtMonth = $pdo->prepare("SELECT COALESCE(SUM(qty), 0) FROM gallon_replacements WHERE strftime('%Y-%m', replaced_at) = ?");
$stmtMonth->execute([$currentMonth]);
$monthTotal = (int) $stmtMonth->fetchColumn();

$lastRestock = $pdo->query("SELECT * FROM restock_logs ORDER BY restocked_at DESC, id DESC LIMIT 1")->fetch();
$recentReplacements = $pdo->query("SELECT * FROM gallon_replacements ORDER BY replaced_at DESC, id DESC LIMIT 15")->fetchAll();

$settings = getSettings($pdo);
$warningThreshold = max(0, (int) ($settings['warning_threshold'] ?? 1));

$filled = (int) $stock['filled_count'];
$empty = (int) $stock['empty_count'];
$filledClass = $filled === 0 ? 'danger' : ($filled <= $warningThreshold ? 'warn' : 'ok');

$pageTitle = 'Dashboard & Ganti Galon';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Dashboard Galon Kantor</h1>
        <p>Catat penggantian galon dan pantau stok bersama untuk semua lantai.</p>
    </div>
    <a href="restock.php" class="btn btn-primary">+ Restock Galon</a>
</div>

<?php if ($filled <= $warningThreshold): ?>
    <div class="alert alert-warning">
        ⚠️ Stok galon tersedia tinggal <strong><?= $filled ?></strong>. Segera lakukan <a href="restock.php" style="color: inherit; text-decoration: underline;">restock galon</a>!
    </div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Stok Galon Tersedia</div>
        <div class="stat-value <?= $filledClass ?>"><?= $filled ?></div>
        <div class="stat-sub">Galon penuh</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Stok Galon Kosong</div>
        <div class="stat-value primary"><?= $empty ?></div>
        <div class="stat-sub">Siap ditukar</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Penggantian Bulan Ini</div>
        <div class="stat-value"><?= $monthTotal ?></div>
        <div class="stat-sub">Periode <?= date('M Y') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Restock Terakhir</div>
        <?php if ($lastRestock): ?>
            <div class="stat-value" style="font-size: 1.35rem; margin-top: 0.45rem;">+<?= (int) $lastRestock['qty'] ?> galon</div>
            <div class="stat-sub"><?= e(formatDateTime($lastRestock['restocked_at'])) ?></div>
        <?php else: ?>
            <div class="stat-value" style="font-size: 1.35rem; margin-top: 0.45rem;">Belum ada</div>
            <div class="stat-sub">Catat di menu Restock Galon</div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2>Catat Ganti Galon</h2>
        </div>
        <div class="card-body">
            <?php if (empty($groups)): ?>
                <div class="empty-state">
                    Belum ada group/lantai. <a href="groups.php">Tambah Group &amp; Anggota</a> terlebih dahulu.
                </div>
            <?php else: ?>
                <form method="post" action="index.php">
                    <input type="hidden" name="action" value="replace_gallon">

                    <div class="form-group">
                        <label for="group_id">Group / Lantai</label>
                        <select id="group_id" name="group_id" required>
                            <option value="">-- Pilih Group / Lantai --</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?= (int) $g['id'] ?>"><?= e($g['name']) ?> (<?= count($g['people']) ?> orang)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="person_id">Siapa yang Mengganti</label>
                        <select id="person_id" name="person_id" required></select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="qty">Jumlah Galon</label>
                            <input type="number" id="qty" name="qty" value="1" min="1" max="<?= max(1, $filled) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="replaced_at">Waktu Penggantian</label>
                            <input type="datetime-local" id="replaced_at" name="replaced_at" value="<?= date('Y-m-d\TH:i') ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="notes">Catatan (opsional)</label>
                        <input type="text" id="notes" name="notes" placeholder="Misal: Dispenser ruang pantry">
                    </div>

                    <button type="submit" id="submitBtn" class="btn btn-primary btn-block" <?= $filled <= 0 ? 'disabled' : '' ?>>
                        <?= $filled <= 0 ? 'Stok Galon Habis' : 'Simpan Penggantian Galon' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Riwayat Penggantian Terbaru</h2>
            <a href="riwayat.php" class="btn btn-outline btn-sm">Lihat Semua</a>
        </div>
        <div class="table-wrap">
            <?php if (empty($recentReplacements)): ?>
                <div class="empty-state">Belum ada catatan penggantian galon.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Group</th>
                            <th>Diganti Oleh</th>
                            <th>Qty</th>
                            <th>Catatan</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentReplacements as $row): ?>
                            <tr>
                                <td><?= e(formatDateTime($row['replaced_at'])) ?></td>
                                <td><span class="badge badge-blue"><?= e($row['group_name']) ?></span></td>
                                <td><strong><?= e($row['person_name']) ?></strong></td>
                                <td><?= (int) $row['qty'] ?></td>
                                <td><?= $row['notes'] !== '' ? e($row['notes']) : '<span style="color:var(--text-muted)">-</span>' ?></td>
                                <td style="text-align:right;">
                                    <form method="post" action="index.php" onsubmit="return confirm('Batalkan catatan ini dan kembalikan stok?');" style="display:inline;">
                                        <input type="hidden" name="action" value="undo_replacement">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <button type="submit" class="btn btn-danger-ghost" title="Batalkan & kembalikan stok">Batalkan</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
(function () {
    const groupsData = <?= json_encode(array_map(function ($g) {
        return [
            'id' => (int) $g['id'],
            'people' => array_map(function ($p) {
                return ['id' => (int) $p['id'], 'name' => $p['name']];
            }, $g['people']),
        ];
    }, $groups), JSON_UNESCAPED_UNICODE) ?>;

    const groupSelect = document.getElementById('group_id');
    const personSelect = document.getElementById('person_id');
    const submitBtn = document.getElementById('submitBtn');
    const stockAvailable = <?= $filled ?>;

    if (!groupSelect || !personSelect) return;

    function updateSubmitState() {
        if (!submitBtn) return;
        const hasValidSelection = groupSelect.value !== '' && personSelect.value !== '';
        submitBtn.disabled = !hasValidSelection || stockAvailable <= 0;
    }

    function updatePeopleOptions() {
        const selectedGroupId = parseInt(groupSelect.value, 10);
        const group = groupsData.find(g => g.id === selectedGroupId);
        personSelect.innerHTML = '';

        if (!groupSelect.value) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Pilih Group Terlebih Dahulu --';
            personSelect.appendChild(opt);
            personSelect.disabled = true;
            updateSubmitState();
            return;
        }

        if (!group || group.people.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Belum ada anggota di group ini --';
            personSelect.appendChild(opt);
            personSelect.disabled = true;
            updateSubmitState();
            return;
        }

        personSelect.disabled = false;
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Pilih Siapa yang Mengganti --';
        personSelect.appendChild(placeholder);

        group.people.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = p.name;
            personSelect.appendChild(opt);
        });

        updateSubmitState();
    }

    groupSelect.addEventListener('change', updatePeopleOptions);
    personSelect.addEventListener('change', updateSubmitState);
    updatePeopleOptions();
})();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>

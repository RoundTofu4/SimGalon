<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'restock') {
        $type = $_POST['type'] ?? 'tukar_kosong';
        $qty = max(1, (int) ($_POST['qty'] ?? 1));
        $restockedAtRaw = trim($_POST['restocked_at'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $restockedAt = $restockedAtRaw !== '' ? date('Y-m-d H:i:s', strtotime($restockedAtRaw)) : date('Y-m-d H:i:s');

        if (!in_array($type, ['tukar_kosong', 'beli_baru'], true)) {
            setFlash('error', 'Jenis restock tidak valid.');
            header('Location: restock.php');
            exit;
        }

        try {
            $pdo->beginTransaction();
            $stock = getStock($pdo);
            $emptyUsed = 0;

            if ($type === 'tukar_kosong') {
                if ((int) $stock['empty_count'] < $qty) {
                    $pdo->rollBack();
                    setFlash('error', "Stok galon kosong hanya {$stock['empty_count']}, tidak cukup untuk menukar {$qty} galon.");
                    header('Location: restock.php');
                    exit;
                }
                $emptyUsed = $qty;
            }

            $now = date('Y-m-d H:i:s');
            $pdo->prepare("UPDATE stock SET filled_count = filled_count + ?, empty_count = empty_count - ?, updated_at = ? WHERE id = 1")
                ->execute([$qty, $emptyUsed, $now]);

            $pdo->prepare("INSERT INTO restock_logs (type, qty, empty_used, notes, restocked_at) VALUES (?, ?, ?, ?, ?)")
                ->execute([$type, $qty, $emptyUsed, $notes, $restockedAt]);

            $pdo->commit();
            $label = $type === 'tukar_kosong' ? 'tukar galon kosong' : 'tambah galon baru';
            setFlash('success', "Berhasil restock {$qty} galon ({$label}).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Gagal menyimpan restock: ' . $e->getMessage());
        }

        header('Location: restock.php');
        exit;
    }

    if ($action === 'adjust_stock') {
        $newFilled = max(0, (int) ($_POST['filled_count'] ?? 0));
        $newEmpty = max(0, (int) ($_POST['empty_count'] ?? 0));
        $notes = trim($_POST['notes'] ?? '');

        try {
            $pdo->beginTransaction();
            $oldStock = getStock($pdo);
            $now = date('Y-m-d H:i:s');

            $pdo->prepare("UPDATE stock SET filled_count = ?, empty_count = ?, updated_at = ? WHERE id = 1")
                ->execute([$newFilled, $newEmpty, $now]);

            $detailNote = "Penyesuaian manual: Penuh {$oldStock['filled_count']}→{$newFilled}, Kosong {$oldStock['empty_count']}→{$newEmpty}";
            if ($notes !== '') {
                $detailNote .= " ({$notes})";
            }

            $pdo->prepare("INSERT INTO restock_logs (type, qty, empty_used, notes, restocked_at) VALUES ('koreksi', ?, 0, ?, ?)")
                ->execute([$newFilled - (int) $oldStock['filled_count'], $detailNote, $now]);

            $pdo->commit();
            setFlash('success', "Stok berhasil disesuaikan menjadi {$newFilled} penuh dan {$newEmpty} kosong.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Gagal menyesuaikan stok: ' . $e->getMessage());
        }

        header('Location: restock.php');
        exit;
    }

    if ($action === 'undo_restock') {
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM restock_logs WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                setFlash('error', 'Data restock tidak ditemukan.');
                header('Location: restock.php');
                exit;
            }

            if ($row['type'] !== 'koreksi') {
                $now = date('Y-m-d H:i:s');
                $pdo->prepare("UPDATE stock SET filled_count = MAX(0, filled_count - ?), empty_count = empty_count + ?, updated_at = ? WHERE id = 1")
                    ->execute([(int) $row['qty'], (int) $row['empty_used'], $now]);
            }

            $pdo->prepare("DELETE FROM restock_logs WHERE id = ?")->execute([$id]);
            $pdo->commit();
            setFlash('success', 'Catatan restock berhasil dihapus.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Gagal menghapus catatan restock: ' . $e->getMessage());
        }

        header('Location: restock.php');
        exit;
    }
}

$stock = getStock($pdo);
$filled = (int) $stock['filled_count'];
$empty = (int) $stock['empty_count'];
$restockLogs = $pdo->query("SELECT * FROM restock_logs ORDER BY restocked_at DESC, id DESC LIMIT 30")->fetchAll();

$pageTitle = 'Menu Restock Galon';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Menu Restock Galon</h1>
        <p>Catat kapan galon di-restock (isi ulang atau beli baru) dan kelola stok bersama.</p>
    </div>
    <a href="index.php" class="btn btn-outline">← Kembali ke Ganti Galon</a>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Stok Galon Tersisa (Penuh)</div>
        <div class="stat-value <?= $filled === 0 ? 'danger' : ($filled <= 2 ? 'warn' : 'ok') ?>"><?= $filled ?></div>
        <div class="stat-sub">Update terakhir: <?= e(formatDateTime($stock['updated_at'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Stok Galon Kosong</div>
        <div class="stat-value primary"><?= $empty ?></div>
        <div class="stat-sub">Galon kosong tersedia untuk ditukar</div>
    </div>
</div>

<div class="grid-2">
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        <section class="card">
            <div class="card-header">
                <h2>Catat Restock Galon</h2>
            </div>
            <div class="card-body">
                <form method="post" action="restock.php" id="restockForm">
                    <input type="hidden" name="action" value="restock">

                    <div class="form-group">
                        <label for="type">Jenis Restock</label>
                        <select id="type" name="type">
                            <option value="tukar_kosong">Tukar Galon Kosong (Isi Ulang)</option>
                            <option value="beli_baru">Tambah Galon Baru (Beli Galon + Air)</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="qty">Jumlah Galon</label>
                            <input type="number" id="qty" name="qty" value="<?= $empty > 0 ? $empty : 1 ?>" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="restocked_at">Waktu Restock</label>
                            <input type="datetime-local" id="restocked_at" name="restocked_at" value="<?= date('Y-m-d\TH:i') ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="notes">Catatan / Supplier (opsional)</label>
                        <input type="text" id="notes" name="notes" placeholder="Misal: Depot Aqua Pak Budi">
                    </div>

                    <button type="submit" class="btn btn-success btn-block">Simpan Restock Galon</button>
                </form>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2>Penyesuaian Stok Manual</h2>
            </div>
            <div class="card-body">
                <form method="post" action="restock.php" onsubmit="return confirm('Simpan penyesuaian stok manual?');">
                    <input type="hidden" name="action" value="adjust_stock">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="filled_count">Stok Penuh</label>
                            <input type="number" id="filled_count" name="filled_count" value="<?= $filled ?>" min="0" required>
                        </div>
                        <div class="form-group">
                            <label for="empty_count">Stok Kosong</label>
                            <input type="number" id="empty_count" name="empty_count" value="<?= $empty ?>" min="0" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="adj_notes">Alasan Koreksi (opsional)</label>
                        <input type="text" id="adj_notes" name="notes" placeholder="Misal: Stock opname awal bulan">
                    </div>
                    <button type="submit" class="btn btn-outline btn-block">Terapkan Koreksi Stok</button>
                </form>
            </div>
        </section>
    </div>

    <section class="card">
        <div class="card-header">
            <h2>Riwayat Restock Galon</h2>
        </div>
        <div class="table-wrap">
            <?php if (empty($restockLogs)): ?>
                <div class="empty-state">Belum ada catatan restock galon.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Waktu Restock</th>
                            <th>Jenis</th>
                            <th>Masuk</th>
                            <th>Kosong Ditukar</th>
                            <th>Catatan</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($restockLogs as $log): ?>
                            <?php
                            $badgeClass = 'badge-green';
                            $typeLabel = 'Tukar Kosong';
                            if ($log['type'] === 'beli_baru') {
                                $badgeClass = 'badge-blue';
                                $typeLabel = 'Beli Baru';
                            } elseif ($log['type'] === 'koreksi') {
                                $badgeClass = 'badge-gray';
                                $typeLabel = 'Koreksi';
                            }
                            ?>
                            <tr>
                                <td><?= e(formatDateTime($log['restocked_at'])) ?></td>
                                <td><span class="badge <?= $badgeClass ?>"><?= $typeLabel ?></span></td>
                                <td><strong><?= $log['type'] === 'koreksi' ? (int) $log['qty'] : '+' . (int) $log['qty'] ?></strong></td>
                                <td><?= (int) $log['empty_used'] > 0 ? '-' . (int) $log['empty_used'] : '-' ?></td>
                                <td><?= $log['notes'] !== '' ? e($log['notes']) : '<span style="color:var(--text-muted)">-</span>' ?></td>
                                <td style="text-align:right;">
                                    <form method="post" action="restock.php" onsubmit="return confirm('Hapus catatan restock ini?');" style="display:inline;">
                                        <input type="hidden" name="action" value="undo_restock">
                                        <input type="hidden" name="id" value="<?= (int) $log['id'] ?>">
                                        <button type="submit" class="btn btn-danger-ghost">Hapus</button>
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

<?php require __DIR__ . '/includes/footer.php'; ?>

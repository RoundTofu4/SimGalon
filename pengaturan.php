<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/whapi.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings' || $action === 'test_whapi') {
        $existing = getSettings($pdo);
        $enabled = isset($_POST['whapi_enabled']) ? '1' : '0';
        $threshold = max(0, (int) ($_POST['warning_threshold'] ?? 1));
        $url = trim($_POST['whapi_url'] ?? '');
        $submittedApiKey = trim($_POST['whapi_api_key'] ?? '');
        $apiKey = $submittedApiKey !== '' ? $submittedApiKey : ($existing['whapi_api_key'] ?? '');
        $phone = normalizeWhapiPhone($_POST['whapi_phone'] ?? '');

        saveSettings($pdo, [
            'whapi_enabled' => $enabled,
            'warning_threshold' => (string) $threshold,
            'whapi_url' => $url,
            'whapi_api_key' => $apiKey,
            'whapi_phone' => $phone,
        ]);

        if ($action === 'test_whapi') {
            $testMsg = "✅ *TEST NOTIFIKASI SIMGALON*\n\nKoneksi WHAPI berhasil terhubung. Peringatan akan dikirim jika stok galon tersedia <= {$threshold} galon.";
            $res = sendWhapiMessage($pdo, $testMsg, [
                'whapi_url' => $url,
                'whapi_api_key' => $apiKey,
                'whapi_phone' => $phone,
            ]);

            if ($res['ok']) {
                setFlash('success', "Pengaturan disimpan & pesan test WhatsApp berhasil dikirim ke {$phone}.");
            } else {
                setFlash('error', "Pengaturan disimpan, tetapi test kirim WA gagal: {$res['error']}");
            }
        } else {
            setFlash('success', 'Pengaturan notifikasi WHAPI berhasil disimpan.');
        }

        header('Location: pengaturan.php');
        exit;
    }

    if ($action === 'clear_logs') {
        $pdo->exec("DELETE FROM notification_logs");
        setFlash('success', 'Riwayat notifikasi berhasil dibersihkan.');
        header('Location: pengaturan.php');
        exit;
    }
}

$settings = getSettings($pdo);
$hasApiKey = ($settings['whapi_api_key'] ?? '') !== '';
$logs = $pdo->query("SELECT * FROM notification_logs ORDER BY id DESC LIMIT 15")->fetchAll();

$pageTitle = 'Pengaturan WHAPI & Warning';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Pengaturan Notifikasi WHAPI</h1>
        <p>Atur batas jumlah galon warning, nomor WhatsApp tujuan (1 nomor), dan API Key WHAPI.</p>
    </div>
    <a href="index.php" class="btn btn-outline">← Kembali ke Ganti Galon</a>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <h2>Konfigurasi WHAPI (GET API)</h2>
        </div>
        <div class="card-body">
            <form method="post" action="pengaturan.php">
                <div class="form-group" style="display:flex; align-items:center; gap:0.6rem;">
                    <input type="checkbox" id="whapi_enabled" name="whapi_enabled" value="1" <?= $settings['whapi_enabled'] === '1' ? 'checked' : '' ?> style="width:auto; transform:scale(1.2);">
                    <label for="whapi_enabled" style="margin:0; cursor:pointer;">Aktifkan Notifikasi WhatsApp Otomatis</label>
                </div>

                <div class="form-group">
                    <label for="warning_threshold">Jumlah Galon Warning</label>
                    <input type="number" id="warning_threshold" name="warning_threshold" value="<?= (int) $settings['warning_threshold'] ?>" min="0" required>
                    <small style="color:var(--text-muted); display:block; margin-top:0.25rem;">
                        Notifikasi otomatis dikirim ketika stok galon tersedia &le; jumlah ini (default: 1).
                    </small>
                </div>

                <div class="form-group">
                    <label for="whapi_url">URL Server / Endpoint WHAPI</label>
                    <input type="text" id="whapi_url" name="whapi_url" value="<?= e($settings['whapi_url']) ?>" placeholder="https://server-whapi-anda.com/api/sendMessage" required>
                    <small style="color:var(--text-muted); display:block; margin-top:0.25rem;">
                        Bisa isi URL server saja (misal <code>http://192.168.1.10:3000</code>) atau langsung endpoint <code>.../api/sendMessage</code>. Menggunakan metode GET 1 nomor.
                    </small>
                </div>

                <div class="form-group">
                    <label for="whapi_api_key">
                        API Key WHAPI
                        <?php if ($hasApiKey): ?>
                            <span class="badge badge-green" style="margin-left:0.35rem;">Sudah tersimpan</span>
                        <?php endif; ?>
                    </label>
                    <input
                        type="password"
                        id="whapi_api_key"
                        name="whapi_api_key"
                        value=""
                        autocomplete="new-password"
                        placeholder="<?= $hasApiKey ? 'Kosongkan jika tidak ingin mengubah API Key' : 'Masukkan API Key dari server WHAPI Anda' ?>"
                        <?= $hasApiKey ? '' : 'required' ?>
                    >
                    <?php if ($hasApiKey): ?>
                        <small style="color:var(--text-muted); display:block; margin-top:0.25rem;">
                            API Key disembunyikan. Isi field ini hanya jika ingin mengganti dengan API Key baru.
                        </small>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="whapi_phone">Nomor WhatsApp Tujuan (1 Nomor)</label>
                    <input type="text" id="whapi_phone" name="whapi_phone" value="<?= e($settings['whapi_phone']) ?>" placeholder="6281234567890 atau 081234567890" required>
                    <small style="color:var(--text-muted); display:block; margin-top:0.25rem;">
                        Awalan <code>08...</code> akan otomatis dinormalisasi menjadi <code>628...</code>.
                    </small>
                </div>

                <div style="display:flex; gap:0.6rem; flex-wrap:wrap; margin-top:1.25rem;">
                    <button type="submit" name="action" value="save_settings" class="btn btn-primary" style="flex:1;">Simpan Pengaturan</button>
                    <button type="submit" name="action" value="test_whapi" class="btn btn-success" style="flex:1;">Simpan &amp; Test Kirim WA</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2>Riwayat Pengiriman Notifikasi</h2>
            <?php if (!empty($logs)): ?>
                <form method="post" action="pengaturan.php" onsubmit="return confirm('Hapus semua riwayat notifikasi?');">
                    <input type="hidden" name="action" value="clear_logs">
                    <button type="submit" class="btn btn-danger-ghost">Bersihkan</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="table-wrap">
            <?php if (empty($logs)): ?>
                <div class="empty-state">Belum ada riwayat pengiriman notifikasi WhatsApp.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Nomor</th>
                            <th>Status</th>
                            <th>Respon Server</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= e(formatDateTime($log['created_at'])) ?></td>
                                <td><?= e($log['phone']) ?></td>
                                <td>
                                    <?php if ($log['status'] === 'success'): ?>
                                        <span class="badge badge-green">Berhasil</span>
                                    <?php else: ?>
                                        <span class="badge badge-red">Gagal</span>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width:260px; word-break:break-word; font-size:0.82rem; color:var(--text-muted);">
                                    <?= $log['response'] !== '' ? e($log['response']) : '-' ?>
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

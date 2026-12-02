<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = getDB();

$filterGroup = trim($_GET['group'] ?? '');
$filterMonth = trim($_GET['month'] ?? date('Y-m'));

$where = [];
$params = [];

if ($filterGroup !== '') {
    $where[] = "group_name = ?";
    $params[] = $filterGroup;
}
if ($filterMonth !== '') {
    $where[] = "strftime('%Y-%m', replaced_at) = ?";
    $params[] = $filterMonth;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtLogs = $pdo->prepare("SELECT * FROM gallon_replacements {$whereSql} ORDER BY replaced_at DESC, id DESC");
$stmtLogs->execute($params);
$logs = $stmtLogs->fetchAll();

// Summary per group for selected month
$summaryParams = [];
$summaryWhere = '';
if ($filterMonth !== '') {
    $summaryWhere = "WHERE strftime('%Y-%m', replaced_at) = ?";
    $summaryParams[] = $filterMonth;
}
$stmtSummary = $pdo->prepare("
    SELECT group_name, COUNT(*) AS kali_ganti, COALESCE(SUM(qty), 0) AS total_galon
    FROM gallon_replacements
    {$summaryWhere}
    GROUP BY group_name
    ORDER BY total_galon DESC, group_name ASC
");
$stmtSummary->execute($summaryParams);
$groupSummary = $stmtSummary->fetchAll();

$allGroupNames = $pdo->query("
    SELECT name FROM groups
    UNION
    SELECT DISTINCT group_name AS name FROM gallon_replacements
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Laporan & Riwayat Penggantian';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Laporan &amp; Riwayat Penggantian</h1>
        <p>Rekap pemakaian galon per group/lantai dan riwayat lengkap penggantian.</p>
    </div>
</div>

<?php if (!empty($groupSummary)): ?>
    <div class="stats-grid">
        <?php foreach ($groupSummary as $sum): ?>
            <div class="stat-card">
                <div class="stat-label"><?= e($sum['group_name']) ?></div>
                <div class="stat-value primary"><?= (int) $sum['total_galon'] ?></div>
                <div class="stat-sub"><?= (int) $sum['kali_ganti'] ?>x penggantian <?= $filterMonth !== '' ? '(' . e($filterMonth) . ')' : '(semua waktu)' ?></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h2>Riwayat Penggantian Galon</h2>
        <form method="get" action="riwayat.php" class="filter-bar">
            <select name="group">
                <option value="">Semua Group</option>
                <?php foreach ($allGroupNames as $gName): ?>
                    <option value="<?= e($gName) ?>" <?= $filterGroup === $gName ? 'selected' : '' ?>><?= e($gName) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="month" name="month" value="<?= e($filterMonth) ?>">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="riwayat.php?month=" class="btn btn-outline btn-sm">Semua Waktu</a>
        </form>
    </div>
    <div class="table-wrap">
        <?php if (empty($logs)): ?>
            <div class="empty-state">Tidak ada data penggantian galon untuk filter yang dipilih.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Waktu Penggantian</th>
                        <th>Group</th>
                        <th>Diganti Oleh</th>
                        <th>Jumlah</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <tr>
                            <td><?= e(formatDateTime($row['replaced_at'])) ?></td>
                            <td><span class="badge badge-blue"><?= e($row['group_name']) ?></span></td>
                            <td><strong><?= e($row['person_name']) ?></strong></td>
                            <td><?= (int) $row['qty'] ?> galon</td>
                            <td><?= $row['notes'] !== '' ? e($row['notes']) : '<span style="color:var(--text-muted)">-</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>

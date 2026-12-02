<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_group') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            setFlash('error', 'Nama group tidak boleh kosong.');
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO groups (name) VALUES (?)");
                $stmt->execute([$name]);
                setFlash('success', "Group \"{$name}\" berhasil ditambahkan.");
            } catch (PDOException $e) {
                setFlash('error', "Group \"{$name}\" sudah ada.");
            }
        }
        header('Location: groups.php');
        exit;
    }

    if ($action === 'rename_group') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($groupId > 0 && $name !== '') {
            try {
                $pdo->prepare("UPDATE groups SET name = ? WHERE id = ?")->execute([$name, $groupId]);
                setFlash('success', "Nama group berhasil diubah menjadi \"{$name}\".");
            } catch (PDOException $e) {
                setFlash('error', "Nama group \"{$name}\" sudah digunakan.");
            }
        }
        header('Location: groups.php');
        exit;
    }

    if ($action === 'delete_group') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $pdo->prepare("DELETE FROM groups WHERE id = ?")->execute([$groupId]);
        setFlash('success', 'Group dan daftar anggotanya berhasil dihapus.');
        header('Location: groups.php');
        exit;
    }

    if ($action === 'add_person') {
        $groupId = (int) ($_POST['group_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        if ($groupId > 0 && $name !== '') {
            $pdo->prepare("INSERT INTO people (group_id, name) VALUES (?, ?)")->execute([$groupId, $name]);
            setFlash('success', "Anggota \"{$name}\" berhasil ditambahkan.");
        } else {
            setFlash('error', 'Nama anggota tidak boleh kosong.');
        }
        header('Location: groups.php');
        exit;
    }

    if ($action === 'delete_person') {
        $personId = (int) ($_POST['person_id'] ?? 0);
        $pdo->prepare("DELETE FROM people WHERE id = ?")->execute([$personId]);
        setFlash('success', 'Anggota berhasil dihapus dari group.');
        header('Location: groups.php');
        exit;
    }
}

$groups = getGroupsWithPeople($pdo);

$pageTitle = 'Kelola Group & Anggota';
require __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Group &amp; Anggota</h1>
        <p>Atur group (misal Lantai 1, Lantai 2) beserta pilihan orang yang bisa mengganti galon.</p>
    </div>
    <a href="index.php" class="btn btn-outline">← Kembali ke Ganti Galon</a>
</div>

<section class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
        <h2>Tambah Group Baru</h2>
    </div>
    <div class="card-body">
        <form method="post" action="groups.php" class="inline-form">
            <input type="hidden" name="action" value="add_group">
            <input type="text" name="name" placeholder="Nama group baru (misal: Lantai 3 atau Ruang Rapat)" required>
            <button type="submit" class="btn btn-primary">+ Tambah Group</button>
        </form>
    </div>
</section>

<?php if (empty($groups)): ?>
    <div class="card">
        <div class="empty-state">Belum ada group. Tambahkan group pertama Anda di atas.</div>
    </div>
<?php else: ?>
    <div class="grid-equal">
        <?php foreach ($groups as $g): ?>
            <section class="card">
                <div class="card-header">
                    <form method="post" action="groups.php" class="inline-form" style="flex: 1;">
                        <input type="hidden" name="action" value="rename_group">
                        <input type="hidden" name="group_id" value="<?= (int) $g['id'] ?>">
                        <input type="text" name="name" value="<?= e($g['name']) ?>" style="font-weight:700;" required>
                        <button type="submit" class="btn btn-outline btn-sm">Ubah</button>
                    </form>
                    <form method="post" action="groups.php" onsubmit="return confirm('Hapus group <?= e($g['name']) ?> beserta seluruh anggotanya?');">
                        <input type="hidden" name="action" value="delete_group">
                        <input type="hidden" name="group_id" value="<?= (int) $g['id'] ?>">
                        <button type="submit" class="btn btn-danger-ghost">Hapus Group</button>
                    </form>
                </div>
                <div class="card-body">
                    <?php if (empty($g['people'])): ?>
                        <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1rem;">Belum ada anggota di group ini.</p>
                    <?php else: ?>
                        <ul class="member-list">
                            <?php foreach ($g['people'] as $p): ?>
                                <li class="member-item">
                                    <span><?= e($p['name']) ?></span>
                                    <form method="post" action="groups.php" onsubmit="return confirm('Hapus <?= e($p['name']) ?> dari <?= e($g['name']) ?>?');">
                                        <input type="hidden" name="action" value="delete_person">
                                        <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-danger-ghost">Hapus</button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <form method="post" action="groups.php" class="inline-form">
                        <input type="hidden" name="action" value="add_person">
                        <input type="hidden" name="group_id" value="<?= (int) $g['id'] ?>">
                        <input type="text" name="name" placeholder="Tambah nama anggota..." required>
                        <button type="submit" class="btn btn-primary btn-sm">+ Tambah</button>
                    </form>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>SimGalon Kantor</title>
    <link rel="icon" type="image/png" href="assets/favicon.png?v=1">
    <link rel="stylesheet" href="assets/style.css?v=8">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a href="index.php" class="brand">
            <img src="assets/galon.png" alt="Logo SimGalon" class="brand-logo">
            <span>SimGalon</span>
        </a>
        <nav class="nav">
            <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Ganti Galon</a>
            <a href="restock.php" class="<?= $currentPage === 'restock.php' ? 'active' : '' ?>">Restock Galon</a>
            <a href="groups.php" class="<?= $currentPage === 'groups.php' ? 'active' : '' ?>">Group &amp; Anggota</a>
            <a href="riwayat.php" class="<?= $currentPage === 'riwayat.php' ? 'active' : '' ?>">Laporan &amp; Riwayat</a>
            <a href="pengaturan.php" class="<?= $currentPage === 'pengaturan.php' ? 'active' : '' ?>">Pengaturan</a>
        </nav>
    </div>
</header>
<main class="container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

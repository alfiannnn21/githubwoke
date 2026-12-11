<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("restaurant");

$restaurant = currentRestaurant($pdo);

if (!$restaurant) {
    die("Data restoran tidak ditemukan.");
}

if ($restaurant["status"] === "approved") {
    header("Location: dashboard.php");
    exit;
}

$isPending = $restaurant["status"] === "pending";
$building = getRestaurantBuilding($restaurant["image"] ?? null);
$logo = getRestaurantLogo($restaurant["logo"] ?? null, $restaurant["name"]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menunggu Verifikasi | SANTAP+</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container nav-wrap">
        <a href="../index.php" class="brand">
            <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
            <span class="brand-mark" style="display:none;">S+</span>
            <span>SANTAP<span class="brand-plus">+</span></span>
        </a>
        <button class="menu-toggle" id="menuToggle" aria-label="Menu">☰</button>
        <nav class="main-nav" id="mainNav">
            <a href="waiting.php" class="filter-chip active">Status Pengajuan</a>
            <a href="../auth/logout.php" class="nav-login">Logout</a>
        </nav>
    </div>
</header>

<main class="container pending-wrap">
    <article class="pending-hero">
        <div class="pending-cover" style="background-image:url('<?= e($building); ?>')">
            <div class="pending-cover-fade"></div>
            <img class="pending-logo" src="<?= e($logo); ?>" alt="Logo <?= e($restaurant["name"]); ?>">
        </div>
        <div class="pending-body">
            <span class="eyebrow">
                <i class="bi <?= $isPending ? 'bi-hourglass-split' : 'bi-x-octagon' ?>"></i>
                <?= $isPending ? "Menunggu persetujuan admin" : "Pengajuan ditolak" ?>
            </span>
            <h1><?= e($restaurant["name"]); ?></h1>
            <p class="muted">Dashboard restoran belum bisa dibuka. Tim admin SANTAP+ akan meninjau data, alamat, dan foto restoran kamu.</p>

            <div class="pending-steps">
                <div class="pending-step done">
                    <strong>1</strong>
                    <span>Data restoran terkirim</span>
                </div>
                <div class="pending-step <?= $isPending ? 'current' : 'done' ?>">
                    <strong>2</strong>
                    <span>Review admin</span>
                </div>
                <div class="pending-step <?= $isPending ? '' : 'blocked' ?>">
                    <strong>3</strong>
                    <span><?= $isPending ? "Akses dashboard" : "Perlu daftar ulang" ?></span>
                </div>
            </div>

            <div class="pending-info-grid">
                <div>
                    <small>Alamat</small>
                    <p><?= e($restaurant["address"]); ?></p>
                </div>
                <div>
                    <small>Kota</small>
                    <p><?= e($restaurant["city"] ?: "—"); ?></p>
                </div>
                <div>
                    <small>Telepon</small>
                    <p><?= e($restaurant["phone"] ?: "—"); ?></p>
                </div>
                <div>
                    <small>Jam operasional</small>
                    <p><?= e($restaurant["open_hours"] ?: "—"); ?></p>
                </div>
            </div>

            <?php if ($isPending): ?>
                <div class="pending-note">
                    <i class="bi bi-shield-check"></i>
                    <div>
                        <strong>Pengajuan sedang ditinjau</strong>
                        <p>Kamu akan bisa menambah menu, verifikasi pickup, dan membuka dashboard setelah admin menyetujui restoran ini. Refresh halaman ini kapan saja untuk cek status terbaru.</p>
                    </div>
                </div>
            <?php else: ?>
                <div class="pending-note danger">
                    <i class="bi bi-exclamation-triangle"></i>
                    <div>
                        <strong>Pengajuan ditolak</strong>
                        <p>Hubungi admin atau daftar ulang dengan data restoran yang lebih lengkap: alamat jelas, foto bangunan, dan logo.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </article>
</main>
<script src="../assets/js/app.js"></script>
</body>
</html>

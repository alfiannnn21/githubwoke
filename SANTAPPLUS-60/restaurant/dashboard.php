<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

$restaurant = requireApprovedRestaurant($pdo);
$userId = $_SESSION["user"]["id"];

$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";


// =========================
// STATISTIK
// =========================

try {

    // Total makanan
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM foods
         WHERE restaurant_id = ?"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalFoods = (int) $stmt->fetchColumn();


    // Makanan aktif
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM foods
         WHERE restaurant_id = ?
         AND status = 'active'
         AND available_quantity > 0
         AND pickup_end > NOW()"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $activeFoods = (int) $stmt->fetchColumn();


    // Total reservasi
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalReservations =
        (int) $stmt->fetchColumn();


    // Total porsi terselamatkan
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.quantity), 0)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'picked_up'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $rescuedPortions =
        (int) $stmt->fetchColumn();


    // Total pendapatan
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.total_price), 0)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'picked_up'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $revenue =
        (float) $stmt->fetchColumn();


    // Total stok aktif
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(available_quantity), 0)
         FROM foods
         WHERE restaurant_id = ?
         AND status = 'active'
         AND pickup_end > NOW()"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $activeStock =
        (int) $stmt->fetchColumn();


} catch (PDOException $e) {

    $totalFoods = 0;
    $activeFoods = 0;
    $totalReservations = 0;
    $rescuedPortions = 0;
    $revenue = 0;
    $activeStock = 0;

}


// =========================
// MAKANAN TERBARU
// =========================

try {

    $stmt = $pdo->prepare(
        "SELECT
            foods.*,
            categories.name AS category_name
         FROM foods
         LEFT JOIN categories
            ON foods.category_id = categories.id
         WHERE foods.restaurant_id = ?
         ORDER BY foods.created_at DESC
         LIMIT 20"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $foods = $stmt->fetchAll();

} catch (PDOException $e) {

    $foods = [];

}


// =========================
// HELPER STATUS
// =========================

function foodStatusLabel($status)
{
    switch ($status) {

        case "active":
            return "Aktif";

        case "sold_out":
            return "Habis";

        case "expired":
            return "Kedaluwarsa";

        case "closed":
            return "Ditutup";

        default:
            return ucfirst($status);
    }
}


function foodStatusClass($status)
{
    switch ($status) {

        case "active":
            return "status-active";

        case "sold_out":
            return "status-soldout";

        case "expired":
            return "status-expired";

        case "closed":
            return "status-closed";

        default:
            return "";
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Restoran | SANTAP+</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .resto-banner {
            background: linear-gradient(135deg, #200510 0%, #420b1b 50%, #63122c 100%);
            border-radius: 28px;
            padding: 40px 48px;
            color: #fff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 16px 40px rgba(66, 11, 27, 0.22);
            margin-bottom: 36px;
            border: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 24px;
        }
        .resto-banner::after {
            content: "";
            position: absolute;
            right: -60px;
            top: -60px;
            width: 320px;
            height: 320px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(231,111,138,0.22), transparent 70%);
            pointer-events: none;
        }
        .resto-banner h1 {
            color: #fff;
            font-size: clamp(26px, 3.2vw, 36px);
            margin-bottom: 8px;
        }
        .resto-banner p {
            color: rgba(255, 255, 255, 0.82);
            font-size: 15.5px;
            margin: 0;
            line-height: 1.6;
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            border-radius: 999px;
            background: rgba(25, 107, 52, 0.25);
            color: #8ce3a8;
            border: 1px solid rgba(140, 227, 168, 0.35);
            font-size: 13px;
            font-weight: 700;
        }
        .stats-grid-6 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            margin-bottom: 36px;
        }
        .resto-stat-card {
            background: #fff;
            border: 1.5px solid var(--line);
            border-radius: 20px;
            padding: 22px 24px;
            box-shadow: 0 4px 14px rgba(66, 11, 27, 0.04);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .resto-stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(66, 11, 27, 0.09);
        }
        .resto-stat-card span {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 6px;
        }
        .resto-stat-card strong {
            font: 800 28px/1.1 var(--font-display);
            color: var(--wine-950);
        }
        .card-table-wrap {
            background: #fff;
            border: 1.5px solid var(--line);
            border-radius: 24px;
            box-shadow: 0 6px 20px rgba(66, 11, 27, 0.05);
            overflow: hidden;
            margin-bottom: 40px;
        }
        .card-table-header {
            padding: 24px 30px;
            border-bottom: 1.5px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }
        .card-table-header h2 {
            margin: 0;
            font-size: 22px;
            color: var(--wine-950);
        }
        .table-responsive {
            overflow-x: auto;
        }
        .styled-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14.5px;
        }
        .styled-table th {
            background: var(--wine-100);
            color: var(--wine-950);
            font: 700 12px var(--font);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 16px 22px;
            text-align: left;
            border-bottom: 1.5px solid var(--line);
        }
        .styled-table td {
            padding: 18px 22px;
            border-bottom: 1px solid var(--line);
            vertical-align: middle;
            color: var(--text);
        }
        .styled-table tbody tr:hover td {
            background: var(--wine-50);
        }
        .food-item-cell {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .food-item-thumb {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid var(--line);
            flex-shrink: 0;
        }
        .action-links {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .action-btn {
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 12.5px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.18s;
            border: none;
            cursor: pointer;
        }
        .action-edit {
            background: var(--wine-100);
            color: var(--wine-800);
            border: 1px solid var(--wine-200);
        }
        .action-edit:hover {
            background: var(--wine-800);
            color: #fff;
        }
        .action-close {
            background: #fff;
            color: var(--danger);
            border: 1px solid var(--danger-line);
        }
        .action-close:hover {
            background: var(--danger);
            color: #fff;
        }
        .action-open {
            background: var(--ok-bg);
            color: var(--ok);
            border: 1px solid var(--ok-line);
        }
        .action-open:hover {
            background: var(--ok);
            color: #fff;
        }
        .status-badge {
            display: inline-flex;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .badge-active { background: var(--ok-bg); color: var(--ok); border: 1px solid var(--ok-line); }
        .badge-sold_out { background: var(--wine-100); color: var(--muted); border: 1px solid var(--wine-200); }
        .badge-expired { background: #f0f0f0; color: #888; border: 1px solid #ddd; }
        .badge-closed { background: var(--danger-bg); color: var(--danger); border: 1px solid var(--danger-line); }
    </style>
</head>
<body>

<header class="site-header">
    <div class="container nav-wrap">
        <a href="dashboard.php" class="brand">
            <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
            <span class="brand-mark" style="display:none;">S+</span>
            <span>SANTAP<span class="brand-plus">+</span></span>
        </a>

        <button class="menu-toggle" id="menuToggle" aria-label="Menu">☰</button>
        <nav class="main-nav" id="mainNav">
            <a href="dashboard.php" class="filter-chip active"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="food_create.php"><i class="bi bi-plus-circle"></i> Tambah Makanan</a>
            <a href="pickup_history.php"><i class="bi bi-clock-history"></i> Riwayat Pickup</a>
            <a href="profile.php"><i class="bi bi-shop"></i> Profil Restoran</a>
            <a href="../auth/logout.php" class="nav-login"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>
</header>

<main class="container" style="padding-top: 36px; padding-bottom: 80px;">

    <!-- Alert status -->
    <?php if ($success === "food_closed"): ?>
        <div class="alert badge-ok" style="padding: 14px 18px; border-radius: 14px; margin-bottom: 24px; display:flex; gap:10px; align-items:center;">
            <i class="bi bi-check-circle-fill"></i> Makanan berhasil ditutup.
        </div>
    <?php elseif ($success === "food_reopened"): ?>
        <div class="alert badge-ok" style="padding: 14px 18px; border-radius: 14px; margin-bottom: 24px; display:flex; gap:10px; align-items:center;">
            <i class="bi bi-check-circle-fill"></i> Makanan berhasil dibuka kembali.
        </div>
    <?php elseif ($error !== ""): ?>
        <div class="alert badge-danger" style="padding: 14px 18px; border-radius: 14px; margin-bottom: 24px; display:flex; gap:10px; align-items:center;">
            <i class="bi bi-exclamation-triangle-fill"></i> <?= e($error); ?>
        </div>
    <?php endif; ?>

    <!-- Banner -->
    <div class="resto-banner">
        <div>
            <span class="status-pill"><i class="bi bi-patch-check-fill"></i> Restoran Terverifikasi</span>
            <h1 style="margin-top: 12px;">Halo, <?= e($restaurant["name"]); ?>!</h1>
            <p>Kelola menu makanan surplus Anda dan verifikasi pengambilan pesanan konsumen dengan mudah.</p>
        </div>
        <div>
            <a href="food_create.php" class="btn btn-primary" style="background: linear-gradient(135deg, var(--rose) 0%, #f2ba7c 100%); color: var(--wine-950); box-shadow: 0 8px 24px rgba(0,0,0,0.25);">
                <i class="bi bi-plus-lg"></i> Tambah Makanan Surplus
            </a>
        </div>
    </div>

    <!-- Statistik cards -->
    <div class="stats-grid-6">
        <div class="resto-stat-card">
            <span>Total Menu Makanan</span>
            <strong><?= $totalFoods; ?></strong>
        </div>
        <div class="resto-stat-card">
            <span>Menu Aktif Hari Ini</span>
            <strong style="color: var(--ok);"><?= $activeFoods; ?></strong>
        </div>
        <div class="resto-stat-card">
            <span>Stok Tersedia</span>
            <strong><?= $activeStock; ?> Porsi</strong>
        </div>
        <div class="resto-stat-card">
            <span>Total Reservasi</span>
            <strong><?= $totalReservations; ?></strong>
        </div>
        <div class="resto-stat-card">
            <span>Porsi Diselamatkan</span>
            <strong style="color: var(--wine-700);"><?= $rescuedPortions; ?></strong>
        </div>
        <div class="resto-stat-card">
            <span>Pendapatan Pickup</span>
            <strong style="color: var(--wine-950);">Rp <?= number_format($revenue, 0, ",", "."); ?></strong>
        </div>
    </div>

    <!-- Table makanan saya -->
    <div class="card-table-wrap">
        <div class="card-table-header">
            <div>
                <h2>Daftar Makanan Surplus Saya</h2>
                <small style="color: var(--muted);">Daftar makanan surplus yang telah Anda daftarkan</small>
            </div>
            <a href="food_create.php" class="btn btn-outline" style="padding: 9px 20px; font-size: 13.5px;">
                <i class="bi bi-plus-circle"></i> Tambah Menu Baru
            </a>
        </div>

        <?php if (!empty($foods)): ?>
            <div class="table-responsive">
                <table class="styled-table">
                    <thead>
                        <tr>
                            <th>Menu Makanan</th>
                            <th>Harga</th>
                            <th>Stok Sisa</th>
                            <th>Batas Pickup</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($foods as $food): ?>
                            <?php
                                $foodImg = getFoodImage($food["category_name"] ?? '', $food["name"] ?? '', $food["image"] ?? null);
                                $quantity = (int) $food["quantity"];
                                $available = (int) $food["available_quantity"];
                            ?>
                            <tr>
                                <td>
                                    <div class="food-item-cell">
                                        <img src="<?= e($foodImg); ?>" alt="<?= e($food["name"]); ?>" class="food-item-thumb" loading="lazy">
                                        <div>
                                            <strong style="color: var(--wine-950); display: block;"><?= e($food["name"]); ?></strong>
                                            <small style="color: var(--muted); font-size: 12px;"><?= e($food["category_name"] ?? 'Tanpa Kategori'); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($food["method"] === "free"): ?>
                                        <span class="badge badge-ok">GRATIS</span>
                                    <?php else: ?>
                                        <strong>Rp <?= number_format($food["rescue_price"], 0, ",", "."); ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= $available; ?></strong> <small style="color: var(--muted);">/ <?= $quantity; ?> porsi</small>
                                </td>
                                <td>
                                    <i class="bi bi-clock"></i> <?= date("d M Y, H:i", strtotime($food["pickup_end"])); ?> WIB
                                </td>
                                <td>
                                    <span class="status-badge badge-<?= e($food["status"]); ?>">
                                        <?= foodStatusLabel($food["status"]); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-links">
                                        <a href="food_create.php?edit=<?= $food["id"]; ?>" class="action-btn action-edit" title="Edit Makanan">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>

                                        <?php if ($food["status"] === "active"): ?>
                                            <a href="food_action.php?action=close&id=<?= $food["id"]; ?>" class="action-btn action-close" onclick="return confirm('Tutup makanan ini sekarang?');" title="Tutup">
                                                <i class="bi bi-x-circle"></i> Tutup
                                            </a>
                                        <?php elseif ($food["status"] === "closed"): ?>
                                            <a href="food_action.php?action=reopen&id=<?= $food["id"]; ?>" class="action-btn action-open" onclick="return confirm('Buka kembali makanan ini?');" title="Buka">
                                                <i class="bi bi-arrow-repeat"></i> Buka
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="padding: 60px 20px; text-align: center;">
                <div style="font-size: 48px; color: var(--wine-700); margin-bottom: 14px;"><i class="bi bi-basket"></i></div>
                <h3 style="color: var(--wine-950); margin-bottom: 8px;">Belum Ada Makanan Surplus</h3>
                <p style="color: var(--muted); margin-bottom: 20px;">Mulai bagikan makanan surplus restoran Anda sekarang juga.</p>
                <a href="food_create.php" class="btn btn-primary">+ Tambah Makanan Pertama</a>
            </div>
        <?php endif; ?>
    </div>

</main>

<footer class="footer">
    <div class="container footer-bottom">
        &copy; <?= date("Y"); ?> SANTAP+ — Mitra Restoran Food Rescue.
    </div>
<script src="../assets/js/app.js"></script>
</body>
</html>

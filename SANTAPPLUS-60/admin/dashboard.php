<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");

try {

    /*
     * =========================
     * STATISTIK USER
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM users
         WHERE role = 'user'"
    );

    $totalUsers = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK RESTORAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants"
    );

    $totalRestaurants = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants
         WHERE status = 'pending'"
    );

    $pendingRestaurants = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants
         WHERE status = 'approved'"
    );

    $approvedRestaurants = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK MAKANAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods"
    );

    $totalFoods = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods
         WHERE status = 'active'"
    );

    $activeFoods = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK RESERVASI
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM reservations"
    );

    $totalReservations = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $pickedUpReservations = $stmt->fetch()["total"];


    /*
     * =========================
     * MAKANAN TERSELAMATKAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COALESCE(
            SUM(quantity),
            0
         ) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $rescuedPortions = $stmt->fetch()["total"];


    /*
     * =========================
     * TOTAL PENDAPATAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COALESCE(
            SUM(total_price),
            0
         ) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $totalRevenue = $stmt->fetch()["total"];


    /*
     * =========================
     * PENDING RESTAURANT
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT
            restaurants.id,
            restaurants.name,
            restaurants.address,
            restaurants.phone,
            restaurants.created_at,
            users.email
         FROM restaurants
         INNER JOIN users
            ON restaurants.user_id = users.id
         WHERE restaurants.status = 'pending'
         ORDER BY restaurants.created_at DESC
         LIMIT 10"
    );

    $pendingList = $stmt->fetchAll();


    /*
     * =========================
     * AKTIVITAS TERBARU
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT
            activity_logs.*,
            users.name AS user_name
         FROM activity_logs
         LEFT JOIN users
            ON activity_logs.user_id = users.id
         ORDER BY activity_logs.created_at DESC
         LIMIT 8"
    );

    $latestActivities = $stmt->fetchAll();


} catch (PDOException $e) {

    die("Terjadi kesalahan database.");

}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | SANTAP+</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .admin-banner {
            background: linear-gradient(135deg, #160208 0%, #380715 50%, #540c24 100%);
            border-radius: 28px;
            padding: 38px 46px;
            color: #fff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 16px 40px rgba(22, 2, 8, 0.35);
            margin-bottom: 36px;
            border: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        .admin-banner h1 {
            color: #fff;
            font-size: clamp(26px, 3.2vw, 36px);
            margin-bottom: 8px;
        }
        .admin-banner p {
            color: rgba(255, 255, 255, 0.82);
            font-size: 15.5px;
            margin: 0;
            line-height: 1.6;
        }
        .admin-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 38px;
        }
        .admin-stat-card {
            background: #fff;
            border: 1.5px solid var(--line);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 4px 16px rgba(66, 11, 27, 0.04);
            display: flex;
            align-items: center;
            gap: 18px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .admin-stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 24px rgba(66, 11, 27, 0.10);
        }
        .admin-stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(135deg, var(--wine-950), var(--wine-700));
            color: var(--rose);
            display: grid;
            place-items: center;
            font-size: 24px;
            flex-shrink: 0;
        }
        .admin-stat-info small {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 4px;
        }
        .admin-stat-info strong {
            font: 800 28px/1 var(--font-display);
            color: var(--wine-950);
        }
        .admin-sections-grid {
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 28px;
            margin-bottom: 40px;
        }
        @media (max-width: 960px) {
            .admin-sections-grid { grid-template-columns: 1fr; }
        }
        .card-box {
            background: #fff;
            border: 1.5px solid var(--line);
            border-radius: 24px;
            box-shadow: 0 6px 20px rgba(66, 11, 27, 0.05);
            overflow: hidden;
        }
        .card-box-header {
            padding: 22px 28px;
            border-bottom: 1.5px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .card-box-header h2 {
            margin: 0;
            font-size: 20px;
            color: var(--wine-950);
        }
        .styled-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        .styled-table th {
            background: var(--wine-100);
            color: var(--wine-950);
            font: 700 12px var(--font);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 14px 20px;
            text-align: left;
            border-bottom: 1.5px solid var(--line);
        }
        .styled-table td {
            padding: 16px 20px;
            border-bottom: 1px solid var(--line);
            vertical-align: middle;
            color: var(--text);
        }
        .styled-table tbody tr:hover td {
            background: var(--wine-50);
        }
        .activity-feed {
            padding: 16px 24px;
        }
        .activity-item {
            padding: 14px 0;
            border-bottom: 1px solid var(--line);
            display: flex;
            gap: 14px;
            align-items: flex-start;
        }
        .activity-item:last-child { border-bottom: none; }
        .activity-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: var(--rose);
            margin-top: 6px;
            flex-shrink: 0;
        }
        .btn-action-sm {
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
    </style>
</head>
<body>

<header class="site-header">
    <div class="container nav-wrap">
        <a href="dashboard.php" class="brand">
            <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
            <span class="brand-mark" style="display:none;">S+</span>
            <span>SANTAP<span class="brand-plus">+</span> Admin</span>
        </a>

        <button class="menu-toggle" id="menuToggle" aria-label="Menu">☰</button>
        <nav class="main-nav" id="mainNav">
            <a href="dashboard.php" class="filter-chip active"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="restaurant_approval.php"><i class="bi bi-patch-check"></i> Persetujuan</a>
            <a href="restaurants.php"><i class="bi bi-shop"></i> Restoran</a>
            <a href="foods.php"><i class="bi bi-basket2"></i> Makanan</a>
            <a href="reservations.php"><i class="bi bi-ticket-perforated"></i> Reservasi</a>
            <a href="users.php"><i class="bi bi-people"></i> Pengguna</a>
            <a href="statistics.php"><i class="bi bi-graph-up-arrow"></i> Statistik</a>
            <a href="../auth/logout.php" class="nav-login"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>
</header>

<main class="container" style="padding-top: 36px; padding-bottom: 80px;">

    <!-- Banner -->
    <div class="admin-banner">
        <div>
            <span class="eyebrow" style="background: rgba(231,111,138,0.22); color: #ffd6df; border-color: rgba(231,111,138,0.3); margin-bottom: 12px;">
                <i class="bi bi-shield-lock-fill"></i> Panel Administrator
            </span>
            <h1>Pusat Kontrol SANTAP+</h1>
            <p>Pantau seluruh aktivitas ekosistem penyelamatan makanan, verifikasi mitra restoran baru, dan kelola data pengguna.</p>
        </div>
        <div>
            <a href="restaurant_approval.php" class="btn btn-primary" style="background: linear-gradient(135deg, var(--rose) 0%, #f2ba7c 100%); color: var(--wine-950); box-shadow: 0 8px 24px rgba(0,0,0,0.3);">
                <i class="bi bi-bell-fill"></i> Persetujuan Restoran (<?= count($pendingRestaurants); ?>)
            </a>
        </div>
    </div>

    <!-- Statistik Utama -->
    <div class="admin-stats-grid">
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-people-fill"></i></div>
            <div class="admin-stat-info">
                <small>Total Pengguna</small>
                <strong><?= $totalUsers; ?></strong>
            </div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-shop"></i></div>
            <div class="admin-stat-info">
                <small>Mitra Restoran</small>
                <strong><?= $totalRestaurants; ?></strong>
            </div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-basket2-fill"></i></div>
            <div class="admin-stat-info">
                <small>Menu Makanan</small>
                <strong><?= $totalFoods; ?></strong>
            </div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-ticket-detailed-fill"></i></div>
            <div class="admin-stat-info">
                <small>Total Reservasi</small>
                <strong><?= $totalReservations; ?></strong>
            </div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-heart-pulse-fill"></i></div>
            <div class="admin-stat-info">
                <small>Porsi Diselamatkan</small>
                <strong style="color: var(--ok);"><?= $rescuedPortions; ?></strong>
            </div>
        </div>
        <div class="admin-stat-card">
            <div class="admin-stat-icon"><i class="bi bi-cash-stack"></i></div>
            <div class="admin-stat-info">
                <small>Perputaran Donasi</small>
                <strong style="font-size: 24px;">Rp <?= number_format($totalRevenue, 0, ",", "."); ?></strong>
            </div>
        </div>
    </div>

    <!-- Dua Kolom: Restoran Menunggu Persetujuan & Log Aktivitas -->
    <div class="admin-sections-grid">

        <!-- Restoran Pending -->
        <div class="card-box">
            <div class="card-box-header">
                <h2>Restoran Menunggu Persetujuan</h2>
                <a href="restaurant_approval.php" class="btn-action-sm btn-light">Lihat Semua</a>
            </div>

            <?php if (!empty($pendingRestaurants)): ?>
                <div style="overflow-x: auto;">
                    <table class="styled-table">
                        <thead>
                            <tr>
                                <th>Restoran</th>
                                <th>Alamat</th>
                                <th>Kontak</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingRestaurants as $resto): ?>
                                <tr>
                                    <td>
                                        <strong style="color: var(--wine-950); display: block;"><?= e($resto["name"]); ?></strong>
                                        <small style="color: var(--muted);"><?= e($resto["email"]); ?></small>
                                    </td>
                                    <td><?= e($resto["address"]); ?></td>
                                    <td><?= e($resto["phone"] ?? '-'); ?></td>
                                    <td>
                                        <a href="restaurant_approval.php" class="btn-action-sm btn-primary" style="padding: 5px 12px;">
                                            Tinjau
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div style="padding: 40px; text-align: center; color: var(--muted);">
                    <i class="bi bi-check-circle" style="font-size: 36px; color: var(--ok); display: block; margin-bottom: 8px;"></i>
                    Semua restoran pendaftar sudah disetujui!
                </div>
            <?php endif; ?>
        </div>

        <!-- Log Aktivitas -->
        <div class="card-box">
            <div class="card-box-header">
                <h2>Aktivitas Sistem Terbaru</h2>
                <a href="activity_logs.php" class="btn-action-sm btn-light">Semua Log</a>
            </div>

            <div class="activity-feed">
                <?php if (!empty($latestActivities)): ?>
                    <?php foreach ($latestActivities as $act): ?>
                        <div class="activity-item">
                            <div class="activity-dot"></div>
                            <div>
                                <strong style="font-size: 13.5px; color: var(--wine-950); display: block;">
                                    <?= e($act["user_name"] ?? 'Sistem'); ?>
                                </strong>
                                <p style="font-size: 13px; color: var(--muted); margin: 2px 0 4px;">
                                    <?= e($act["description"]); ?>
                                </p>
                                <small style="color: var(--faint); font-size: 11.5px;">
                                    <i class="bi bi-clock"></i> <?= date("d M Y, H:i", strtotime($act["created_at"])); ?>
                                </small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: var(--muted); text-align: center; padding: 20px;">Belum ada log aktivitas.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>

</main>

<footer class="footer">
    <div class="container footer-bottom">
        &copy; <?= date("Y"); ?> SANTAP+ — Panel Administrasi Keamanan &amp; Verifikasi.
    </div>
</footer>

<script src="../assets/js/app.js"></script>
</body>
</html>

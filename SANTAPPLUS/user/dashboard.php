<?php

require_once "../config/database.php";
require_once "../config/auth.php";

loginRequired();

if ($_SESSION["user"]["role"] !== "user") {
    header("Location: ../index.php");
    exit;
}

$userName = $_SESSION["user"]["name"];
$userId = $_SESSION["user"]["id"];

try {
    // Total makanan aktif
    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods
         WHERE status = 'active'
         AND available_quantity > 0
         AND pickup_end > NOW()"
    );
    $activeFoods = $stmt->fetch()["total"];

    // Total reservasi user
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total
         FROM reservations
         WHERE user_id = ?"
    );
    $stmt->execute([$userId]);
    $totalReservations = $stmt->fetch()["total"];

    // Total makanan yang sudah diambil
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(quantity), 0) AS total
         FROM reservations
         WHERE user_id = ?
         AND status = 'picked_up'"
    );
    $stmt->execute([$userId]);
    $rescuedFood = $stmt->fetch()["total"];

    // Notifikasi belum dibaca
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0"
    );
    $stmt->execute([$userId]);
    $unreadCount = (int) $stmt->fetchColumn();

    // Makanan terbaru
    $stmt = $pdo->query(
        "SELECT
            foods.*,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            restaurants.image AS restaurant_image,
            restaurants.logo AS restaurant_logo,
            categories.name AS category_name,
            (SELECT COALESCE(AVG(rating), 0) FROM ratings WHERE restaurant_id = restaurants.id) AS avg_rating,
            (SELECT COUNT(*) FROM ratings WHERE restaurant_id = restaurants.id) AS rating_count
         FROM foods
         INNER JOIN restaurants
            ON foods.restaurant_id = restaurants.id
         LEFT JOIN categories
            ON foods.category_id = categories.id
         WHERE foods.status = 'active'
         AND foods.available_quantity > 0
         AND foods.pickup_end > NOW()
         AND restaurants.status = 'approved'
         ORDER BY foods.created_at DESC
         LIMIT 6"
    );
    $foods = $stmt->fetchAll();

} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pengguna | SANTAP+</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .dashboard-header-banner {
            background: linear-gradient(135deg, #200510 0%, #420b1b 50%, #63122c 100%);
            border-radius: 28px;
            padding: 44px 48px;
            color: #fff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 16px 40px rgba(66, 11, 27, 0.22);
            margin-bottom: 38px;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        .dashboard-header-banner::after {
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
        .dashboard-header-banner h1 {
            color: #fff;
            font-size: clamp(26px, 3.2vw, 36px);
            margin-bottom: 10px;
        }
        .dashboard-header-banner p {
            color: rgba(255, 255, 255, 0.82);
            font-size: 16px;
            margin: 0;
            max-width: 580px;
            line-height: 1.65;
        }
        .dash-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 20px;
            margin-bottom: 44px;
        }
        .dash-stat-box {
            background: #fff;
            border: 1.5px solid var(--line);
            border-radius: 22px;
            padding: 26px 28px;
            display: flex;
            align-items: center;
            gap: 20px;
            box-shadow: 0 4px 16px rgba(66, 11, 27, 0.04);
            transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s, border-color 0.22s;
        }
        .dash-stat-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(66, 11, 27, 0.10);
            border-color: var(--wine-200);
        }
        .dash-stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 18px;
            background: linear-gradient(135deg, var(--wine-950), var(--wine-700));
            color: var(--rose);
            display: grid;
            place-items: center;
            font-size: 26px;
            flex-shrink: 0;
            box-shadow: 0 6px 18px rgba(66, 11, 27, 0.20);
        }
        .dash-stat-info span {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 4px;
        }
        .dash-stat-info strong {
            font: 800 32px/1 var(--font-display);
            color: var(--wine-950);
        }
        .section-bar {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .section-bar h2 {
            margin: 0;
            font-size: 26px;
            color: var(--wine-950);
        }
        .badge-notif {
            position: absolute;
            top: 2px;
            right: 4px;
            background: var(--danger);
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            border-radius: 999px;
            padding: 2px 6px;
            line-height: 1;
        }
    </style>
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
            <a href="dashboard.php" class="filter-chip active"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="reservations.php"><i class="bi bi-ticket-perforated"></i> Reservasi Saya</a>
            <a href="notifications.php" style="position:relative;">
                <i class="bi bi-bell"></i> Notifikasi
                <?php if ($unreadCount > 0): ?>
                    <span class="badge-notif"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                <?php endif; ?>
            </a>
            <a href="../index.php#makanan"><i class="bi bi-search"></i> Jelajah Makanan</a>
            <a href="../auth/logout.php" class="nav-login"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>
</header>

<main class="container" style="padding-top: 36px; padding-bottom: 80px;">

    <div class="dashboard-header-banner">
        <span class="eyebrow" style="background: rgba(231,111,138,0.22); color: #ffd6df; border-color: rgba(231,111,138,0.3); margin-bottom: 14px;">
            <i class="bi bi-person-check-fill"></i> Panel Pengguna
        </span>
        <h1>Selamat Datang, <?= e($userName); ?>!</h1>
        <p>Ayo selamatkan makanan surplus lezat hari ini dari berbagai restoran terpercaya di sekitarmu dengan harga terjangkau atau gratis.</p>
    </div>

    <!-- Stat boxes -->
    <div class="dash-stats-grid">
        <div class="dash-stat-box">
            <div class="dash-stat-icon"><i class="bi bi-basket2-fill"></i></div>
            <div class="dash-stat-info">
                <span>Makanan Tersedia</span>
                <strong><?= e($activeFoods); ?></strong>
            </div>
        </div>

        <div class="dash-stat-box">
            <div class="dash-stat-icon"><i class="bi bi-ticket-detailed-fill"></i></div>
            <div class="dash-stat-info">
                <span>Total Reservasi</span>
                <strong><?= e($totalReservations); ?></strong>
            </div>
        </div>

        <div class="dash-stat-box">
            <div class="dash-stat-icon"><i class="bi bi-heart-pulse-fill"></i></div>
            <div class="dash-stat-info">
                <span>Porsi Diselamatkan</span>
                <strong><?= e($rescuedFood); ?></strong>
            </div>
        </div>
    </div>

    <!-- Makanan Terbaru -->
    <div class="section-bar">
        <div>
            <span class="section-label"><i class="bi bi-fire"></i> TERBARU</span>
            <h2>Makanan Surplus Siap Diambil</h2>
        </div>
        <a href="../index.php#makanan" class="btn btn-outline" style="padding: 10px 22px; font-size: 14px;">
            Lihat Semua Makanan <i class="bi bi-arrow-right"></i>
        </a>
    </div>

    <?php if (count($foods) > 0): ?>
        <div class="food-grid">
            <?php foreach ($foods as $food): ?>
                <?php
                    $cardImg = getFoodImage($food["category_name"] ?? '', $food["name"] ?? '', $food["image"] ?? null);
                    $building = getRestaurantBuilding($food["restaurant_image"] ?? null);
                    $logo = getRestaurantLogo($food["restaurant_logo"] ?? null, $food["restaurant_name"] ?? "Resto");
                ?>
                <article class="food-card">
                    <div class="food-image food-blend">
                        <img class="blend-building" src="<?= e($building); ?>" alt="Bangunan restoran" loading="lazy">
                        <img class="blend-food" src="<?= e($cardImg); ?>" alt="<?= e($food["name"]); ?>" loading="lazy">
                        <img class="blend-logo" src="<?= e($logo); ?>" alt="Logo restoran">
                        <span class="food-badge <?= $food["method"] === "free" ? "food-badge-free" : "food-badge-paid"; ?>">
                            <?= $food["method"] === "free" ? "GRATIS" : "RESCUE PRICE"; ?>
                        </span>
                    </div>

                    <div class="food-body">
                        <div class="food-category">
                            <?= e($food["category_name"] ?? "Lainnya"); ?>
                        </div>

                        <h3><?= e($food["name"]); ?></h3>

                        <p class="restaurant-name">
                            <i class="bi bi-shop"></i>
                            <?= e($food["restaurant_name"]); ?>
                        </p>
                        <?= starsHtml($food["avg_rating"] ?? 0, (int) ($food["rating_count"] ?? 0)); ?>

                        <p class="food-location">
                            <i class="bi bi-geo-alt"></i>
                            <?= e($food["restaurant_address"] ?? "Lokasi restoran"); ?>
                        </p>

                        <div class="food-meta">
                            <div>
                                <span>Harga</span>
                                <strong class="<?= $food["method"] === "free" ? "price-free" : "" ?>">
                                    <?php if ($food["method"] === "free"): ?>
                                        GRATIS
                                    <?php else: ?>
                                        Rp <?= number_format($food["rescue_price"], 0, ",", "."); ?>
                                    <?php endif; ?>
                                </strong>
                            </div>
                            <div>
                                <span>Tersedia</span>
                                <strong><?= e($food["available_quantity"]); ?> porsi</strong>
                            </div>
                        </div>

                        <div class="pickup-info">
                            <i class="bi bi-clock"></i>
                            Batas pickup: <?= date("H:i", strtotime($food["pickup_end"])); ?> WIB
                        </div>

                        <a href="detail.php?id=<?= e($food["id"]); ?>" class="food-button">
                            Lihat Detail &amp; Ambil <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-food">
            <div class="empty-icon"><i class="bi bi-basket"></i></div>
            <h3>Belum Ada Makanan Surplus Saat Ini</h3>
            <p>Tetap pantau halaman ini! Restoran mitra kami rutin membagikan makanan surplus setiap hari menjelang jam tutup.</p>
            <a href="../index.php" class="btn btn-primary" style="margin-top: 16px;">Kembali ke Beranda</a>
        </div>
    <?php endif; ?>

</main>

<footer class="footer">
    <div class="container footer-bottom">
        &copy; <?= date("Y"); ?> SANTAP+ — Platform Food Rescue Berkelanjutan.
    </div>
</footer>

</body>
</html>
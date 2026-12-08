<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$foodId = $_GET["id"] ?? 0;

if (!is_numeric($foodId) || $foodId <= 0) {
    die("Makanan tidak ditemukan.");
}

$user = currentUser();

$message = "";
$messageType = "";

$reservationSuccess = null;

/*
|--------------------------------------------------------------------------
| PROSES RESERVASI
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $quantity = (int) ($_POST["quantity"] ?? 0);

    if ($quantity <= 0) {
        $message = "Jumlah makanan harus lebih dari 0.";
        $messageType = "error";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT
                    foods.*,
                    restaurants.name AS restaurant_name,
                    restaurants.address AS restaurant_address,
                    restaurants.phone AS restaurant_phone,
                    restaurants.image AS restaurant_image,
                    restaurants.logo AS restaurant_logo,
                    restaurants.status AS restaurant_status,
                    categories.name AS category_name,
                    (SELECT COALESCE(AVG(rating), 0) FROM ratings WHERE restaurant_id = restaurants.id) AS avg_rating,
                    (SELECT COUNT(*) FROM ratings WHERE restaurant_id = restaurants.id) AS rating_count
                FROM foods
                INNER JOIN restaurants
                    ON foods.restaurant_id = restaurants.id
                LEFT JOIN categories
                    ON foods.category_id = categories.id
                WHERE foods.id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([$foodId]);
            $food = $stmt->fetch();

            if (!$food) {
                throw new Exception("Makanan tidak ditemukan.");
            }

            if ($food["restaurant_status"] !== "approved") {
                throw new Exception("Restoran belum disetujui oleh admin.");
            }

            if ($food["status"] !== "active") {
                throw new Exception("Makanan sudah tidak tersedia.");
            }

            $now = time();
            $pickupStart = strtotime($food["pickup_start"]);
            $pickupEnd = strtotime($food["pickup_end"]);

            if ($now < $pickupStart) {
                throw new Exception("Waktu pickup belum dimulai.");
            }

            if ($now > $pickupEnd) {
                throw new Exception("Waktu pickup sudah berakhir.");
            }

            if ($quantity > (int) $food["available_quantity"]) {
                throw new Exception("Jumlah melebihi stok yang tersedia.");
            }

            if ($food["method"] === "free") {
                $totalPrice = 0;
            } else {
                $totalPrice = $quantity * (float) $food["rescue_price"];
            }

            $pickupCode = "SNT-" . strtoupper(bin2hex(random_bytes(4)));

            $newStock = (int) $food["available_quantity"] - $quantity;
            $newStatus = $newStock <= 0 ? "sold_out" : "active";

            $updateFood = $pdo->prepare("
                UPDATE foods
                SET
                    available_quantity = ?,
                    status = ?
                WHERE id = ?
            ");
            $updateFood->execute([$newStock, $newStatus, $foodId]);

            $insertReservation = $pdo->prepare("
                INSERT INTO reservations
                (
                    user_id,
                    food_id,
                    quantity,
                    total_price,
                    pickup_code,
                    status,
                    expires_at
                )
                VALUES
                (?, ?, ?, ?, ?, 'reserved', ?)
            ");

            $insertReservation->execute([
                $user["id"],
                $foodId,
                $quantity,
                $totalPrice,
                $pickupCode,
                $food["pickup_end"]
            ]);

            $reservationId = (int) $pdo->lastInsertId();

            $notif = $pdo->prepare("
                INSERT INTO notifications
                (
                    user_id,
                    type,
                    title,
                    message,
                    link
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $notif->execute([
                $user["id"],
                "reservation",
                "Reservasi berhasil",
                "Reservasi makanan berhasil dibuat. Kode pickup kamu: " . $pickupCode,
                "detail.php?id=" . $foodId
            ]);

            $log = $pdo->prepare("
                INSERT INTO activity_logs
                (
                    user_id,
                    action,
                    description
                )
                VALUES (?, 'reservation_created', ?)
            ");

            $log->execute([
                $user["id"],
                "Membuat reservasi makanan ID " . $foodId . " sebanyak " . $quantity . " porsi."
            ]);

            $pdo->commit();

            $reservationSuccess = [
                "id" => $reservationId,
                "code" => $pickupCode,
                "quantity" => $quantity,
                "total" => $totalPrice
            ];

            $stmt = $pdo->prepare("
                SELECT
                    foods.*,
                    restaurants.name AS restaurant_name,
                    restaurants.address AS restaurant_address,
                    restaurants.phone AS restaurant_phone,
                    restaurants.image AS restaurant_image,
                    restaurants.logo AS restaurant_logo,
                    restaurants.status AS restaurant_status,
                    categories.name AS category_name,
                    (SELECT COALESCE(AVG(rating), 0) FROM ratings WHERE restaurant_id = restaurants.id) AS avg_rating,
                    (SELECT COUNT(*) FROM ratings WHERE restaurant_id = restaurants.id) AS rating_count
                FROM foods
                INNER JOIN restaurants
                    ON foods.restaurant_id = restaurants.id
                LEFT JOIN categories
                    ON foods.category_id = categories.id
                WHERE foods.id = ?
                LIMIT 1
            ");
            $stmt->execute([$foodId]);
            $food = $stmt->fetch();

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $messageType = "error";
        }
    }
}

if (!isset($food)) {
    try {
        $stmt = $pdo->prepare("
            SELECT
                foods.*,
                restaurants.name AS restaurant_name,
                restaurants.address AS restaurant_address,
                restaurants.phone AS restaurant_phone,
                restaurants.image AS restaurant_image,
                restaurants.logo AS restaurant_logo,
                restaurants.status AS restaurant_status,
                categories.name AS category_name,
                (SELECT COALESCE(AVG(rating), 0) FROM ratings WHERE restaurant_id = restaurants.id) AS avg_rating,
                (SELECT COUNT(*) FROM ratings WHERE restaurant_id = restaurants.id) AS rating_count
            FROM foods
            INNER JOIN restaurants
                ON foods.restaurant_id = restaurants.id
            LEFT JOIN categories
                ON foods.category_id = categories.id
            WHERE foods.id = ?
            LIMIT 1
        ");
        $stmt->execute([$foodId]);
        $food = $stmt->fetch();

        if (!$food) {
            die("Makanan tidak ditemukan.");
        }
    } catch (PDOException $e) {
        die("Terjadi kesalahan database.");
    }
}

$canReserve = true;

if ($food["status"] !== "active" || (int) $food["available_quantity"] <= 0) {
    $canReserve = false;
}

$currentTime = time();
$pickupStartTime = strtotime($food["pickup_start"]);
$pickupEndTime = strtotime($food["pickup_end"]);

if ($currentTime < $pickupStartTime || $currentTime > $pickupEndTime) {
    $canReserve = false;
}

$foodImg = getFoodImage($food["category_name"] ?? '', $food["name"] ?? '', $food["image"] ?? null);
$buildingImg = getRestaurantBuilding($food["restaurant_image"] ?? null);
$logoImg = getRestaurantLogo($food["restaurant_logo"] ?? null, $food["restaurant_name"] ?? "Resto");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($food["name"]); ?> | SANTAP+</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .detail-page-wrap {
            padding-top: 36px;
            padding-bottom: 80px;
        }
        .detail-card {
            background: #fff;
            border-radius: var(--r-xl);
            border: 1.5px solid var(--line);
            box-shadow: var(--sh-xl);
            overflow: hidden;
        }
        .detail-header-blend {
            position: relative;
            height: clamp(260px, 36vw, 420px);
            background: #140209;
            overflow: hidden;
        }
        .detail-building {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            filter: brightness(0.65) saturate(1.15);
        }
        .detail-food {
            position: absolute;
            right: 0;
            bottom: 0;
            width: 65%;
            height: 100%;
            object-fit: cover;
            clip-path: polygon(25% 0%, 100% 0%, 100% 100%, 0% 100%);
            -webkit-mask-image: linear-gradient(to right, transparent 0%, rgba(0,0,0,0.6) 20%, rgba(0,0,0,1) 40%);
            mask-image: linear-gradient(to right, transparent 0%, rgba(0,0,0,0.6) 20%, rgba(0,0,0,1) 40%);
            filter: drop-shadow(-10px 0 20px rgba(0,0,0,0.5));
        }
        .detail-badge {
            position: absolute;
            top: 20px;
            left: 20px;
            z-index: 4;
        }
        .detail-resto-badge {
            position: absolute;
            bottom: 20px;
            left: 24px;
            z-index: 4;
            display: flex;
            align-items: center;
            gap: 14px;
            background: rgba(20, 2, 9, 0.85);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255,255,255,0.2);
            padding: 10px 18px 10px 10px;
            border-radius: 999px;
            color: #fff;
            box-shadow: 0 8px 24px rgba(0,0,0,0.35);
        }
        .detail-resto-logo {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #fff;
            background: #fff;
        }
        .detail-resto-text strong {
            display: block;
            font-size: 15px;
            color: #fff;
            line-height: 1.2;
        }
        .detail-resto-text small {
            color: rgba(255,255,255,0.75);
            font-size: 12px;
        }
        .detail-body {
            padding: clamp(24px, 4vw, 44px);
        }
        .detail-meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin: 28px 0;
            padding: 22px;
            background: var(--surface-alt);
            border-radius: var(--r-md);
            border: 1.5px solid var(--line);
        }
        .detail-meta-item small {
            display: block;
            font-size: 11px;
            color: var(--faint);
            text-transform: uppercase;
            letter-spacing: .08em;
            margin-bottom: 4px;
        }
        .detail-meta-item strong {
            font-size: 16px;
            color: var(--wine-950);
        }
        .detail-resto-card {
            margin-top: 36px;
            padding: 28px;
            border-radius: var(--r-md);
            background: var(--wine-50);
            border: 1.5px solid var(--wine-200);
            display: flex;
            gap: 20px;
            align-items: center;
            flex-wrap: wrap;
        }
        .detail-resto-card img {
            width: 72px;
            height: 72px;
            border-radius: 18px;
            border: 2px solid #fff;
            box-shadow: var(--sh-sm);
            object-fit: cover;
        }
        .detail-resto-info {
            flex: 1;
            min-width: 220px;
        }
        .detail-resto-info h3 {
            margin: 0 0 4px;
            font-size: 19px;
            color: var(--wine-950);
        }
        .detail-resto-info p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }
        .reservation-panel {
            margin-top: 32px;
            padding: 30px;
            border-radius: var(--r-md);
            background: linear-gradient(135deg, var(--surface-alt) 0%, var(--wine-50) 100%);
            border: 1.5px solid var(--line);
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
            <a href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="reservations.php"><i class="bi bi-ticket-perforated"></i> Reservasi Saya</a>
            <a href="notifications.php"><i class="bi bi-bell"></i> Notifikasi</a>
            <a href="../index.php#makanan"><i class="bi bi-search"></i> Jelajah</a>
            <a href="../auth/logout.php" class="nav-login">Logout</a>
        </nav>
    </div>
</header>

<main class="container detail-page-wrap">
    <a href="dashboard.php" class="btn btn-outline" style="margin-bottom: 22px; padding: 9px 20px; font-size: 13.5px;">
        <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
    </a>

    <article class="detail-card">
        <!-- Blend Gradasi Bangunan + Makanan Genered + Logo Resto -->
        <div class="detail-header-blend">
            <img class="detail-building" src="<?= e($buildingImg); ?>" alt="Bangunan <?= e($food["restaurant_name"]); ?>">
            <img class="detail-food" src="<?= e($foodImg); ?>" alt="Menu <?= e($food["name"]); ?>">

            <div class="detail-badge">
                <span class="food-badge <?= $food["method"] === 'free' ? 'food-badge-free' : 'food-badge-paid'; ?>">
                    <?= $food["method"] === "free" ? "GRATIS" : "RESCUE PRICE"; ?>
                </span>
            </div>

            <div class="detail-resto-badge">
                <img class="detail-resto-logo" src="<?= e($logoImg); ?>" alt="Logo <?= e($food["restaurant_name"]); ?>">
                <div class="detail-resto-text">
                    <strong><?= e($food["restaurant_name"]); ?></strong>
                    <small><i class="bi bi-geo-alt"></i> <?= e($food["restaurant_address"]); ?></small>
                </div>
            </div>
        </div>

        <div class="detail-body">
            <?php if ($message): ?>
                <div class="alert <?= $messageType === 'error' ? 'alert-error' : 'badge-ok'; ?>" style="margin-bottom: 24px; padding: 14px 18px; border-radius: 14px;">
                    <i class="bi bi-info-circle-fill"></i> <?= e($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($reservationSuccess): ?>
                <div class="alert badge-ok" style="margin-bottom: 26px; padding: 22px; border-radius: 18px; background: var(--ok-bg); border: 1.5px solid var(--ok-line);">
                    <div style="font-size: 20px; font-weight: 800; color: var(--ok); margin-bottom: 6px;">
                        <i class="bi bi-check-circle-fill"></i> Reservasi Berhasil Dibuat!
                    </div>
                    <p style="margin: 0 0 14px; color: var(--text);">Tunjukkan kode pickup berikut saat Anda mengambil makanan di restoran:</p>
                    <div style="font: 800 28px var(--font-display); color: var(--wine-900); background:#fff; display:inline-block; padding:8px 20px; border-radius:12px; border:2px dashed var(--wine-700); letter-spacing:0.08em; margin-bottom:12px;">
                        <?= e($reservationSuccess["code"]); ?>
                    </div>
                    <div style="font-size: 14px; color: var(--muted);">
                        Porsi: <strong><?= e($reservationSuccess["quantity"]); ?> porsi</strong> &bull; Total: <strong><?= (float)$reservationSuccess["total"] <= 0 ? 'GRATIS' : 'Rp ' . number_format($reservationSuccess["total"], 0, ',', '.'); ?></strong>
                    </div>
                    <div style="margin-top: 14px;">
                        <a href="reservations.php" class="btn btn-primary" style="padding: 10px 22px; font-size: 13.5px;">
                            <i class="bi bi-ticket-detailed"></i> Buka Tiket Reservasi
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="food-category" style="margin-bottom: 6px;">
                <i class="bi bi-tag-fill"></i> <?= e($food["category_name"] ?? "Kategori"); ?>
            </div>

            <h1 style="font-size: clamp(26px, 3.5vw, 36px); margin-bottom: 8px;"><?= e($food["name"]); ?></h1>

            <div style="margin-bottom: 16px;">
                <?= starsHtml($food["avg_rating"] ?? 0, (int) ($food["rating_count"] ?? 0)); ?>
            </div>

            <p style="font-size: 16px; color: var(--muted); line-height: 1.7; max-width: 820px;">
                <?= nl2br(e($food["description"] ?? "Makanan surplus berkualitas tinggi yang siap diselamatkan. Higienis, terjamin, dan mengurangi limbah makanan.")); ?>
            </p>

            <div class="detail-meta-grid">
                <div class="detail-meta-item">
                    <small>Harga Asli</small>
                    <strong style="text-decoration: line-through; color: var(--faint);">
                        Rp <?= number_format($food["original_price"], 0, ',', '.'); ?>
                    </strong>
                </div>
                <div class="detail-meta-item">
                    <small>Harga Penyelamatan</small>
                    <strong style="font-size: 22px; color: var(--wine-700);">
                        <?= $food["method"] === "free" ? "GRATIS" : "Rp " . number_format($food["rescue_price"], 0, ',', '.'); ?>
                    </strong>
                </div>
                <div class="detail-meta-item">
                    <small>Stok Tersedia</small>
                    <strong><?= e($food["available_quantity"]); ?> Porsi</strong>
                </div>
                <div class="detail-meta-item">
                    <small>Batas Waktu Pickup</small>
                    <strong style="color: var(--danger);">
                        <i class="bi bi-clock"></i> <?= date("d M Y, H:i", strtotime($food["pickup_end"])); ?> WIB
                    </strong>
                </div>
            </div>

            <!-- Panel Reservasi -->
            <?php if ($canReserve): ?>
                <div class="reservation-panel">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
                        <div>
                            <h3 style="margin:0 0 4px; font-size:20px; color:var(--wine-950);">Pesan &amp; Selamatkan Menu Ini</h3>
                            <p style="margin:0; font-size:14px; color:var(--muted);">Tentukan berapa porsi yang ingin Anda selamatkan hari ini.</p>
                        </div>
                        <form method="POST" style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                            <?= csrfField(); ?>
                            <label for="quantity" style="font-weight:700; font-size:14px;">Porsi:</label>
                            <input
                                type="number"
                                id="quantity"
                                name="quantity"
                                min="1"
                                max="<?= e($food["available_quantity"]); ?>"
                                value="1"
                                required
                                style="width:90px; padding:10px 14px; border:1.5px solid var(--line); border-radius:12px; font-weight:700;"
                            >
                            <button type="submit" class="btn btn-primary" style="padding:12px 26px;">
                                <i class="bi bi-bag-check-fill"></i> Ambil Makanan Sekarang
                            </button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-error" style="padding: 18px 24px; border-radius: 16px; margin-top: 24px; display:flex; align-items:center; gap:14px;">
                    <i class="bi bi-x-circle-fill" style="font-size: 24px;"></i>
                    <div>
                        <strong>Makanan Tidak Tersedia untuk Diambil</strong>
                        <p style="margin:2px 0 0; font-size:13.5px;">
                            <?php if ($food["status"] !== "active" || (int)$food["available_quantity"] <= 0): ?>
                                Stok makanan ini sudah habis atau telah ditutup.
                            <?php elseif ($currentTime < $pickupStartTime): ?>
                                Waktu pickup belum dimulai (mulai pukul <?= date("H:i", $pickupStartTime); ?> WIB).
                            <?php else: ?>
                                Batas waktu pickup telah berakhir.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Informasi Restoran Card Lengkap -->
            <div class="detail-resto-card">
                <img src="<?= e($logoImg); ?>" alt="Logo <?= e($food["restaurant_name"]); ?>">
                <div class="detail-resto-info">
                    <h3><?= e($food["restaurant_name"]); ?></h3>
                    <p style="margin-bottom: 6px;"><i class="bi bi-geo-alt-fill" style="color:var(--wine-700);"></i> <?= e($food["restaurant_address"]); ?></p>
                    <?php if (!empty($food["restaurant_phone"])): ?>
                        <p><i class="bi bi-telephone-fill" style="color:var(--wine-700);"></i> <?= e($food["restaurant_phone"]); ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <?= starsHtml($food["avg_rating"] ?? 0, (int) ($food["rating_count"] ?? 0)); ?>
                </div>
            </div>
        </div>
    </article>
</main>

<footer class="footer">
    <div class="container footer-bottom">
        &copy; <?= date("Y"); ?> SANTAP+ — Platform Penyelamatan Makanan Multi Device.
    </div>
</footer>

<script src="../assets/js/app.js"></script>
</body>
</html>

<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$userId = $_SESSION["user"]["id"];
$userName = $_SESSION["user"]["name"];

$message = "";
$messageType = "";

// ==========================================
// PROSES AKSI (BATAL RESERVASI / RATING)
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $reservationId = (int) ($_POST["reservation_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($action === "cancel_reservation" && $reservationId > 0) {

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT
                    reservations.*,
                    foods.name AS food_name,
                    foods.pickup_start,
                    foods.pickup_end
                 FROM reservations
                 INNER JOIN foods
                    ON reservations.food_id = foods.id
                 WHERE reservations.id = ?
                 AND reservations.user_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$reservationId, $userId]);
            $reservation = $stmt->fetch();

            if (!$reservation) {
                throw new Exception("Reservasi tidak ditemukan.");
            }

            if ($reservation["status"] !== "reserved") {
                throw new Exception("Reservasi ini sudah tidak dapat dibatalkan.");
            }

            if (strtotime($reservation["pickup_end"]) <= time()) {
                $stmt = $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE id = ?");
                $stmt->execute([$reservationId]);
                throw new Exception("Waktu pickup sudah berakhir. Reservasi menjadi kedaluwarsa.");
            }

            $stmt = $pdo->prepare("UPDATE foods SET available_quantity = available_quantity + ? WHERE id = ?");
            $stmt->execute([$reservation["quantity"], $reservation["food_id"]]);

            $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$reservationId]);

            $stmt = $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $userId,
                "reservation_cancelled",
                "Reservasi Dibatalkan",
                "Reservasi makanan " . $reservation["food_name"] . " berhasil dibatalkan dan stok telah dikembalikan.",
                "reservations.php"
            ]);

            $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)");
            $stmt->execute([
                $userId,
                "cancel_reservation",
                "Membatalkan reservasi #" . $reservationId . " untuk makanan " . $reservation["food_name"]
            ]);

            $pdo->commit();
            $message = "Reservasi berhasil dibatalkan. Stok makanan telah dikembalikan.";
            $messageType = "success";

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $messageType = "error";
        }
    } elseif ($action === "submit_rating" && $reservationId > 0) {
        $rating = (int) ($_POST["rating"] ?? 0);
        $comment = trim($_POST["comment"] ?? "");

        if ($rating < 1 || $rating > 5) {
            $message = "Silakan pilih rating bintang 1 hingga 5.";
            $messageType = "error";
        } else {
            try {
                $stmt = $pdo->prepare("
                    SELECT r.id, r.status, f.restaurant_id, f.name AS food_name, res.name AS restaurant_name
                    FROM reservations r
                    INNER JOIN foods f ON r.food_id = f.id
                    INNER JOIN restaurants res ON f.restaurant_id = res.id
                    WHERE r.id = ? AND r.user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$reservationId, $userId]);
                $resData = $stmt->fetch();

                if (!$resData) {
                    throw new Exception("Reservasi tidak ditemukan.");
                }

                if ($resData["status"] !== "picked_up") {
                    throw new Exception("Rating hanya dapat diberikan setelah pesanan berhasil diambil.");
                }

                $stmt = $pdo->prepare("
                    INSERT INTO ratings (user_id, restaurant_id, reservation_id, rating, comment)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)
                ");
                $stmt->execute([
                    $userId,
                    $resData["restaurant_id"],
                    $reservationId,
                    $rating,
                    $comment !== "" ? $comment : null
                ]);

                $message = "Terima kasih! Rating bintang {$rating} untuk {$resData['restaurant_name']} berhasil disimpan.";
                $messageType = "success";
            } catch (Exception $e) {
                $message = $e->getMessage();
                $messageType = "error";
            }
        }
    }
}

// ==========================================
// AMBIL DATA RESERVASI
// ==========================================

try {
    $stmt = $pdo->prepare(
        "SELECT
            reservations.*,
            foods.name AS food_name,
            foods.image AS food_image,
            foods.pickup_start,
            foods.pickup_end,
            restaurants.id AS restaurant_id,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            restaurants.image AS restaurant_image,
            restaurants.logo AS restaurant_logo,
            categories.name AS category_name,
            ratings.rating AS user_rating,
            ratings.comment AS user_comment
         FROM reservations
         INNER JOIN foods
            ON reservations.food_id = foods.id
         INNER JOIN restaurants
            ON foods.restaurant_id = restaurants.id
         LEFT JOIN categories
            ON foods.category_id = categories.id
         LEFT JOIN ratings
            ON ratings.reservation_id = reservations.id
         WHERE reservations.user_id = ?
         ORDER BY reservations.reserved_at DESC"
    );

    $stmt->execute([$userId]);
    $reservations = $stmt->fetchAll();

} catch (PDOException $e) {
    die("Terjadi kesalahan database: " . $e->getMessage());
}

function statusLabel($status)
{
    return match ($status) {
        "reserved" => "Menunggu Pickup",
        "picked_up" => "Sudah Selesai",
        "cancelled" => "Dibatalkan",
        "expired" => "Kedaluwarsa",
        default => ucfirst($status)
    };
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservasi Saya | SANTAP+</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .res-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 28px;
        }
        .res-card {
            background: #fff;
            border-radius: var(--r-md);
            border: 1px solid var(--line);
            box-shadow: var(--sh-sm);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: transform 0.25s, box-shadow 0.25s;
        }
        .res-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--sh-md);
        }
        .res-header {
            position: relative;
            aspect-ratio: 16 / 10;
            overflow: hidden;
            background: #140209;
        }
        .res-status-badge {
            position: absolute;
            top: 14px;
            left: 14px;
            padding: 6px 14px;
            border-radius: 999px;
            font: 800 11.5px/1 var(--font);
            letter-spacing: .06em;
            text-transform: uppercase;
            box-shadow: 0 4px 14px rgba(0,0,0,0.3);
            backdrop-filter: blur(8px);
            z-index: 4;
        }
        .res-status-reserved {
            background: var(--warn);
            color: #fff;
        }
        .res-status-picked_up {
            background: var(--ok);
            color: #fff;
        }
        .res-status-cancelled {
            background: #6e4d58;
            color: #fff;
        }
        .res-status-expired {
            background: var(--danger);
            color: #fff;
        }
        .res-body {
            padding: 22px 24px 26px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .res-title {
            font-size: 20px;
            color: var(--wine-950);
            margin: 0 0 6px;
        }
        .res-resto {
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--wine-800);
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 12px;
        }
        .res-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            padding: 14px 0;
            border-block: 1px dashed var(--line);
            margin-bottom: 18px;
        }
        .res-details small {
            display: block;
            font-size: 11px;
            color: var(--faint);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            margin-bottom: 4px;
        }
        .res-details strong {
            font-size: 15px;
            color: var(--wine-950);
        }
        .res-qr-section {
            background: var(--wine-50);
            border: 1.5px solid var(--wine-200);
            border-radius: 18px;
            padding: 18px;
            text-align: center;
            margin-top: auto;
        }
        .res-qr-code {
            font: 800 22px var(--font-display);
            color: var(--wine-900);
            letter-spacing: 0.05em;
            margin-bottom: 12px;
            background: #fff;
            padding: 6px 14px;
            border-radius: 8px;
            display: inline-block;
            border: 1px dashed var(--wine-600);
        }
        .res-qr-img {
            background: #fff;
            padding: 10px;
            border-radius: 14px;
            display: inline-block;
            box-shadow: 0 4px 14px rgba(66, 11, 27, 0.06);
            margin-bottom: 8px;
        }
        .res-qr-img img {
            display: block;
            border-radius: 6px;
        }
        .cancel-btn {
            background: #fff;
            border: 1.5px solid var(--danger-line);
            color: var(--danger);
            padding: 10px 18px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 13.5px;
            cursor: pointer;
            width: 100%;
            margin-top: 14px;
            transition: all 0.2s;
        }
        .cancel-btn:hover {
            background: var(--danger);
            color: #fff;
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
            <a href="reservations.php" class="filter-chip active"><i class="bi bi-ticket-perforated"></i> Reservasi Saya</a>
            <a href="notifications.php"><i class="bi bi-bell"></i> Notifikasi</a>
            <a href="../index.php#makanan"><i class="bi bi-search"></i> Jelajah Makanan</a>
            <a href="../auth/logout.php" class="nav-login"><i class="bi bi-box-arrow-right"></i> Logout</a>
        </nav>
    </div>
</header>

<main class="container" style="padding-top: 36px; padding-bottom: 80px;">

    <div class="section-heading">
        <span class="eyebrow"><i class="bi bi-qr-code-scan"></i> TIKET PICKUP &amp; RATING</span>
        <h2>Reservasi Makanan Saya</h2>
        <p>Tunjukkan kode pickup untuk mengambil makanan surplus. Berikan rating bintang 1 hingga 5 setelah makanan berhasil diselamatkan!</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageType === 'success' ? 'badge-ok' : 'badge-danger' ?>" style="padding: 14px 18px; border-radius: 14px; margin-bottom: 24px; display:flex; gap:10px; align-items:center;">
            <i class="bi bi-info-circle-fill"></i>
            <?= e($message); ?>
        </div>
    <?php endif; ?>

    <?php if (count($reservations) > 0): ?>
        <div class="res-grid">
            <?php foreach ($reservations as $reservation): ?>
                <?php
                    $resImg = getFoodImage($reservation["category_name"] ?? '', $reservation["food_name"] ?? '', $reservation["food_image"] ?? null);
                    $building = getRestaurantBuilding($reservation["restaurant_image"] ?? null);
                    $logo = getRestaurantLogo($reservation["restaurant_logo"] ?? null, $reservation["restaurant_name"] ?? "Resto");
                ?>
                <article class="res-card">
                    <!-- Blend Gradasi Bangunan + Makanan Genered + Logo Restoran -->
                    <div class="res-header food-blend">
                        <img class="blend-building" src="<?= e($building); ?>" alt="Bangunan <?= e($reservation["restaurant_name"]); ?>" loading="lazy">
                        <img class="blend-food" src="<?= e($resImg); ?>" alt="<?= e($reservation["food_name"]); ?>" loading="lazy">
                        <img class="blend-logo" src="<?= e($logo); ?>" alt="Logo restoran">
                        <span class="res-status-badge res-status-<?= e($reservation["status"]); ?>">
                            <?= statusLabel($reservation["status"]); ?>
                        </span>
                    </div>

                    <div class="res-body">
                        <h3 class="res-title"><?= e($reservation["food_name"]); ?></h3>
                        <div class="res-resto">
                            <i class="bi bi-shop"></i> <?= e($reservation["restaurant_name"]); ?>
                        </div>
                        <p style="font-size: 13.5px; color: var(--muted); margin-bottom: 12px;">
                            <i class="bi bi-geo-alt"></i> <?= e($reservation["restaurant_address"]); ?>
                        </p>

                        <div class="res-details">
                            <div>
                                <small>Jumlah</small>
                                <strong><?= e($reservation["quantity"]); ?> Porsi</strong>
                            </div>
                            <div>
                                <small>Total Biaya</small>
                                <strong>
                                    <?= (float)$reservation["total_price"] <= 0 ? 'GRATIS' : 'Rp ' . number_format($reservation["total_price"], 0, ',', '.'); ?>
                                </strong>
                            </div>
                            <div style="grid-column: 1 / -1;">
                                <small>Batas Waktu Pickup</small>
                                <strong style="color: var(--wine-700);">
                                    <i class="bi bi-clock-history"></i> <?= date("d M Y, H:i", strtotime($reservation["pickup_end"])); ?> WIB
                                </strong>
                            </div>
                        </div>

                        <?php if ($reservation["status"] === "reserved"): ?>
                            <div class="res-qr-section">
                                <small style="display:block; font-size:11px; text-transform:uppercase; letter-spacing:0.08em; color:var(--muted); margin-bottom:4px;">KODE VERIFIKASI PICKUP</small>
                                <div class="res-qr-code"><?= e($reservation["pickup_code"]); ?></div>

                                <div class="res-qr-img">
                                    <img
                                        src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=<?= urlencode($reservation["pickup_code"]); ?>"
                                        alt="QR Pickup"
                                        width="160"
                                        height="160"
                                    >
                                </div>
                                <p style="font-size: 12px; color: var(--muted); margin: 0;">Scan QR ini di kasir saat mengambil makanan</p>

                                <form method="POST" onsubmit="return confirm('Yakin ingin membatalkan reservasi ini? Stok makanan akan dikembalikan.');">
                                    <?= csrfField(); ?>
                                    <input type="hidden" name="action" value="cancel_reservation">
                                    <input type="hidden" name="reservation_id" value="<?= e($reservation["id"]); ?>">
                                    <button type="submit" class="cancel-btn">
                                        <i class="bi bi-x-circle"></i> Batalkan Reservasi
                                    </button>
                                </form>
                            </div>
                        <?php elseif ($reservation["status"] === "picked_up"): ?>
                            <!-- FORM ATAU TAMPILAN RATING BINTANG 1 - 5 -->
                            <?php if (!empty($reservation["user_rating"])): ?>
                                <div class="rating-pill-rated">
                                    <i class="bi bi-check2-circle" style="color:var(--ok); font-size:16px;"></i>
                                    <span>Sudah Dinilai:</span>
                                    <span style="color:#f59e0b;">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <i class="bi bi-star<?= $s <= $reservation["user_rating"] ? '-fill' : '' ?>"></i>
                                        <?php endfor; ?>
                                    </span>
                                    <span>(<?= e($reservation["user_rating"]); ?>/5)</span>
                                </div>
                                <?php if (!empty($reservation["user_comment"])): ?>
                                    <p style="font-size: 13px; color: var(--muted); margin: 8px 0 0; font-style: italic;">
                                        "<?= e($reservation["user_comment"]); ?>"
                                    </p>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="rating-form-card">
                                    <h4><i class="bi bi-star-half" style="color:#f59e0b;"></i> Beri Rating Makanan</h4>
                                    <p>Bagikan pengalaman Anda mengambil makanan di restoran ini.</p>
                                    <form method="POST">
                                        <?= csrfField(); ?>
                                        <input type="hidden" name="action" value="submit_rating">
                                        <input type="hidden" name="reservation_id" value="<?= e($reservation["id"]); ?>">

                                        <div class="interactive-stars">
                                            <?php for ($r = 5; $r >= 1; $r--): ?>
                                                <input type="radio" id="star_<?= e($reservation["id"]) ?>_<?= $r ?>" name="rating" value="<?= $r ?>" required>
                                                <label for="star_<?= e($reservation["id"]) ?>_<?= $r ?>" title="<?= $r ?> Bintang">
                                                    <i class="bi bi-star-fill"></i>
                                                </label>
                                            <?php endfor; ?>
                                        </div>

                                        <textarea name="comment" placeholder="Tulis ulasan singkat (opsional)..."></textarea>

                                        <button type="submit" class="btn btn-primary" style="width:100%; padding:10px 16px; font-size:13.5px;">
                                            <i class="bi bi-send-fill"></i> Kirim Rating Bintang
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-food">
            <div class="empty-icon"><i class="bi bi-ticket-detailed"></i></div>
            <h3>Belum Ada Riwayat Reservasi</h3>
            <p>Anda belum pernah melakukan pemesanan atau reservasi makanan surplus.</p>
            <a href="dashboard.php" class="btn btn-primary" style="margin-top: 16px;">
                <i class="bi bi-search"></i> Cari Makanan Sekarang
            </a>
        </div>
    <?php endif; ?>

</main>

<footer class="footer">
    <div class="container footer-bottom">
        &copy; <?= date("Y"); ?> SANTAP+ — Platform Food Rescue Berkelanjutan.
    </div>
</footer>

<script src="../assets/js/app.js"></script>
</body>
</html>

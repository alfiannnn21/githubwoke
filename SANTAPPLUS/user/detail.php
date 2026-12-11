```php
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

            /*
             * Lock data makanan sementara
             * agar stok aman ketika ada
             * beberapa user melakukan reservasi.
             */

            $stmt = $pdo->prepare("
                SELECT
                    foods.*,
                    restaurants.name AS restaurant_name,
                    restaurants.address AS restaurant_address,
                    restaurants.phone AS restaurant_phone,
                    restaurants.status AS restaurant_status,
                    categories.name AS category_name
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

                throw new Exception(
                    "Makanan tidak ditemukan."
                );
            }


            /*
             * Cek restoran
             */

            if ($food["restaurant_status"] !== "approved") {

                throw new Exception(
                    "Restoran belum disetujui."
                );
            }


            /*
             * Cek status makanan
             */

            if ($food["status"] !== "active") {

                throw new Exception(
                    "Makanan sudah tidak tersedia."
                );
            }


            /*
             * Cek waktu pickup
             */

            $now = time();

            $pickupStart = strtotime(
                $food["pickup_start"]
            );

            $pickupEnd = strtotime(
                $food["pickup_end"]
            );


            if ($now < $pickupStart) {

                throw new Exception(
                    "Waktu pickup belum dimulai."
                );
            }


            if ($now > $pickupEnd) {

                throw new Exception(
                    "Waktu pickup sudah berakhir."
                );
            }


            /*
             * Cek stok
             */

            if (
                $quantity >
                (int) $food["available_quantity"]
            ) {

                throw new Exception(
                    "Jumlah melebihi stok yang tersedia."
                );
            }


            /*
             * Hitung harga
             */

            if ($food["method"] === "free") {

                $totalPrice = 0;

            } else {

                $totalPrice =
                    $quantity *
                    (float) $food["rescue_price"];
            }


            /*
             * Generate pickup code
             */

            $pickupCode =
                "SNT-" .
                strtoupper(
                    bin2hex(
                        random_bytes(4)
                    )
                );


            /*
             * Kurangi stok
             */

            $newStock =
                (int) $food["available_quantity"]
                - $quantity;


            $newStatus =
                $newStock <= 0
                ? "sold_out"
                : "active";


            $updateFood = $pdo->prepare("
                UPDATE foods

                SET
                    available_quantity = ?,
                    status = ?

                WHERE id = ?
            ");


            $updateFood->execute([
                $newStock,
                $newStatus,
                $foodId
            ]);


            /*
             * Simpan reservasi
             */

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


            $reservationId =
                $pdo->lastInsertId();


            /*
             * Buat notifikasi
             */

            $notification = $pdo->prepare("
                INSERT INTO notifications
                (
                    user_id,
                    type,
                    title,
                    message,
                    link
                )

                VALUES
                (?, 'reservation', ?, ?, ?)
            ");


            $notification->execute([
                $user["id"],
                "Reservasi berhasil",
                "Reservasi makanan berhasil dibuat. Kode pickup kamu: " .
                $pickupCode,
                "detail.php?id=" . $foodId
            ]);


            /*
             * Activity log
             */

            $log = $pdo->prepare("
                INSERT INTO activity_logs
                (
                    user_id,
                    action,
                    description
                )

                VALUES
                (?, 'reservation_created', ?)
            ");


            $log->execute([
                $user["id"],
                "Membuat reservasi makanan ID " .
                $foodId .
                " sebanyak " .
                $quantity .
                " porsi."
            ]);


            /*
             * Commit transaksi
             */

            $pdo->commit();


            $reservationSuccess = [
                "id" => $reservationId,
                "code" => $pickupCode,
                "quantity" => $quantity,
                "total" => $totalPrice
            ];


            /*
             * Refresh data makanan
             * setelah reservasi berhasil.
             */

            $stmt = $pdo->prepare("
                SELECT
                    foods.*,
                    restaurants.name AS restaurant_name,
                    restaurants.address AS restaurant_address,
                    restaurants.phone AS restaurant_phone,
                    restaurants.status AS restaurant_status,
                    categories.name AS category_name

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


/*
|--------------------------------------------------------------------------
| AMBIL DATA MAKANAN
|--------------------------------------------------------------------------
*/

if (!isset($food)) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                foods.*,
                restaurants.name AS restaurant_name,
                restaurants.address AS restaurant_address,
                restaurants.phone AS restaurant_phone,
                restaurants.status AS restaurant_status,
                categories.name AS category_name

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


/*
|--------------------------------------------------------------------------
| CEK APAKAH MASIH BISA DIAMBIL
|--------------------------------------------------------------------------
*/

$canReserve = true;

if (
    $food["status"] !== "active" ||
    (int) $food["available_quantity"] <= 0
) {

    $canReserve = false;
}


/*
 * Makanan hanya bisa diambil
 * jika waktu pickup sudah dimulai
 * dan belum berakhir.
 */

$currentTime = time();

$pickupStartTime = strtotime(
    $food["pickup_start"]
);

$pickupEndTime = strtotime(
    $food["pickup_end"]
);


if (
    $currentTime < $pickupStartTime ||
    $currentTime > $pickupEndTime
) {

    $canReserve = false;
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= e($food["name"]); ?> | SANTAP+
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f5f7f3;
            color: #222;
        }

        .navbar {
            background: #173f35;
            color: white;

            padding: 18px 6%;

            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 24px;
            font-weight: bold;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
        }

        .container {
            width: 90%;
            max-width: 1000px;
            margin: 40px auto;
        }

        .back {
            display: inline-block;
            margin-bottom: 20px;
            color: #173f35;
            text-decoration: none;
            font-weight: bold;
        }

        .card {
            background: white;
            border-radius: 20px;
            overflow: hidden;

            box-shadow:
                0 10px 30px
                rgba(0,0,0,.07);
        }

        .food-image {
            height: 300px;
            background: #dfe8dc;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 80px;
        }

        .content {
            padding: 30px;
        }

        .category {
            color: #68756d;
            font-size: 14px;
            margin-bottom: 8px;
        }

        h1 {
            margin: 0 0 10px;
            color: #173f35;
        }

        .restaurant {
            font-size: 17px;
            font-weight: bold;
            margin-bottom: 20px;
        }

        .description {
            color: #666;
            line-height: 1.6;
        }

        .info {
            display: grid;
            grid-template-columns:
                repeat(2, 1fr);

            gap: 15px;
            margin: 25px 0;
        }

        .info-box {
            background: #f5f7f3;
            padding: 18px;
            border-radius: 12px;
        }

        .info-box span {
            display: block;
            color: #777;
            font-size: 13px;
            margin-bottom: 6px;
        }

        .info-box strong {
            color: #173f35;
        }

        .price {
            font-size: 25px;
            font-weight: bold;
            color: #173f35;
            margin: 20px 0;
        }

        .reservation-box {
            background: #f5f7f3;
            padding: 22px;
            border-radius: 15px;
            margin-top: 25px;
        }

        .reservation-box h2 {
            margin-top: 0;
            color: #173f35;
        }

        .quantity {
            width: 100%;
            max-width: 150px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 16px;
            margin: 8px 0 15px;
        }

        .button {
            display: inline-block;
            padding: 14px 22px;

            background: #173f35;
            color: white;

            border: none;
            border-radius: 10px;

            font-weight: bold;
            cursor: pointer;
            font-size: 15px;
        }

        .button:hover {
            opacity: .9;
        }

        .message {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .error {
            background: #ffe4e4;
            color: #a00000;
        }

        .success {
            background: #e5f6dc;
            color: #245c1c;
        }

        .pickup-code {
            font-size: 30px;
            font-weight: bold;
            letter-spacing: 4px;
            color: #173f35;
            margin: 15px 0;
        }

        .restaurant-box {
            border-top: 1px solid #eee;
            padding-top: 25px;
            margin-top: 25px;
        }

        .restaurant-box h2 {
            color: #173f35;
        }

        @media (max-width: 700px) {

            .info {
                grid-template-columns: 1fr;
            }

            .food-image {
                height: 220px;
            }

            .content {
                padding: 22px;
            }

        }

    </style>

</head>

<body>

<nav class="navbar">

    <div class="logo">
        SANTAP+
    </div>

    <div>

        <a href="dashboard.php">
            Dashboard
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>

    </div>

</nav>


<main class="container">

    <a
        href="dashboard.php"
        class="back"
    >
        ← Kembali ke Dashboard
    </a>


    <div class="card">

        <div class="food-image">
            🍱
        </div>


        <div class="content">


            <?php if ($message): ?>

                <div class="message error">

                    <?= e($message); ?>

                </div>

            <?php endif; ?>


            <?php if ($reservationSuccess): ?>

                <div class="message success">

                    <strong>
                        Reservasi berhasil dibuat! 🎉
                    </strong>

                    <p>
                        Simpan kode pickup berikut dan
                        tunjukkan saat mengambil makanan.
                    </p>

                    <div class="pickup-code">

                        <?= e(
                            $reservationSuccess["code"]
                        ); ?>

                    </div>

                    <p>
                        Jumlah:
                        <?= e(
                            $reservationSuccess["quantity"]
                        ); ?>
                        porsi
                    </p>

                    <p>
                        Total:
                        Rp
                        <?= number_format(
                            $reservationSuccess["total"],
                            0,
                            ",",
                            "."
                        ); ?>
                    </p>

                </div>

            <?php endif; ?>


            <div class="category">

                <?= e(
                    $food["category_name"]
                    ?? "Lainnya"
                ); ?>

            </div>


            <h1>

                <?= e(
                    $food["name"]
                ); ?>

            </h1>


            <div class="restaurant">

                <?= e(
                    $food["restaurant_name"]
                ); ?>

            </div>


            <p class="description">

                <?= nl2br(
                    e(
                        $food["description"]
                        ?? "Tidak ada deskripsi."
                    )
                ); ?>

            </p>


            <div class="info">


                <div class="info-box">

                    <span>
                        Stok tersedia
                    </span>

                    <strong>

                        <?= e(
                            $food["available_quantity"]
                        ); ?>

                        porsi

                    </strong>

                </div>


                <div class="info-box">

                    <span>
                        Metode
                    </span>

                    <strong>

                        <?php if (
                            $food["method"] === "free"
                        ): ?>

                            GRATIS

                        <?php else: ?>

                            BERBAYAR

                        <?php endif; ?>

                    </strong>

                </div>


                <div class="info-box">

                    <span>
                        Mulai pickup
                    </span>

                    <strong>

                        <?= date(
                            "d M Y H:i",
                            strtotime(
                                $food["pickup_start"]
                            )
                        ); ?>

                    </strong>

                </div>


                <div class="info-box">

                    <span>
                        Batas pickup
                    </span>

                    <strong>

                        <?= date(
                            "d M Y H:i",
                            strtotime(
                                $food["pickup_end"]
                            )
                        ); ?>

                    </strong>

                </div>


            </div>


            <div class="price">

                <?php if (
                    $food["method"] === "free"
                ): ?>

                    GRATIS

                <?php else: ?>

                    Rp
                    <?= number_format(
                        $food["rescue_price"],
                        0,
                        ",",
                        "."
                    ); ?>

                    / porsi

                <?php endif; ?>

            </div>


            <?php if ($canReserve): ?>

                <div class="reservation-box">

                    <h2>
                        Ambil Makanan
                    </h2>

                    <p>
                        Pilih jumlah makanan yang ingin
                        kamu ambil.
                    </p>


                    <form method="POST">

                        <?= csrfField(); ?>


                        <label for="quantity">

                            Jumlah porsi

                        </label>


                        <br>


                        <input
                            type="number"
                            id="quantity"
                            name="quantity"
                            class="quantity"
                            min="1"
                            max="<?= e(
                                $food["available_quantity"]
                            ); ?>"
                            value="1"
                            required
                        >


                        <br>


                        <button
                            type="submit"
                            class="button"
                        >
                            Ambil Makanan
                        </button>

                    </form>

                </div>

            <?php else: ?>

                <div class="message error">

                    <?php if (
                        $food["status"] !== "active"
                    ): ?>

                        Makanan ini sudah tidak tersedia.

                    <?php elseif (
                        (int) $food["available_quantity"] <= 0
                    ): ?>

                        Stok makanan sudah habis.

                    <?php elseif (
                        $currentTime < $pickupStartTime
                    ): ?>

                        Waktu pickup belum dimulai.

                    <?php elseif (
                        $currentTime > $pickupEndTime
                    ): ?>

                        Waktu pickup sudah berakhir.

                    <?php else: ?>

                        Makanan ini belum dapat diambil.

                    <?php endif; ?>

                </div>

            <?php endif; ?>


            <div class="restaurant-box">

                <h2>
                    Informasi Restoran
                </h2>


                <p>

                    <strong>

                        <?= e(
                            $food["restaurant_name"]
                        ); ?>

                    </strong>

                </p>


                <p>

                    <?= e(
                        $food["restaurant_address"]
                    ); ?>

                </p>


                <?php if (
                    !empty(
                        $food["restaurant_phone"]
                    )
                ): ?>

                    <p>

                        <?= e(
                            $food["restaurant_phone"]
                        ); ?>

                    </p>

                <?php endif; ?>


            </div>

        </div>

    </div>

</main>

</body>

</html>
```

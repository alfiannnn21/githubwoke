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
// PROSES PEMBATALAN RESERVASI
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $reservationId = (int) ($_POST["reservation_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if (
        $action === "cancel_reservation" &&
        $reservationId > 0
    ) {

        try {

            $pdo->beginTransaction();


            // Kunci data reservasi agar tidak diproses bersamaan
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

            $stmt->execute([
                $reservationId,
                $userId
            ]);

            $reservation = $stmt->fetch();


            if (!$reservation) {

                throw new Exception(
                    "Reservasi tidak ditemukan."
                );

            }


            // Hanya reservasi aktif yang boleh dibatalkan
            if ($reservation["status"] !== "reserved") {

                throw new Exception(
                    "Reservasi ini sudah tidak dapat dibatalkan."
                );

            }


            // Jika batas pickup sudah lewat
            if (
                strtotime($reservation["pickup_end"])
                <= time()
            ) {

                // Ubah menjadi expired
                $stmt = $pdo->prepare(
                    "UPDATE reservations
                     SET status = 'expired'
                     WHERE id = ?"
                );

                $stmt->execute([
                    $reservationId
                ]);


                throw new Exception(
                    "Waktu pickup sudah berakhir. Reservasi menjadi kedaluwarsa."
                );

            }


            // Kembalikan stok makanan
            $stmt = $pdo->prepare(
                "UPDATE foods
                 SET available_quantity =
                     available_quantity + ?
                 WHERE id = ?"
            );

            $stmt->execute([
                $reservation["quantity"],
                $reservation["food_id"]
            ]);


            // Ubah status reservasi
            $stmt = $pdo->prepare(
                "UPDATE reservations
                 SET status = 'cancelled'
                 WHERE id = ?"
            );

            $stmt->execute([
                $reservationId
            ]);


            // Notifikasi
            $stmt = $pdo->prepare(
                "INSERT INTO notifications
                (
                    user_id,
                    type,
                    title,
                    message,
                    link
                )
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $userId,
                "reservation_cancelled",
                "Reservasi Dibatalkan",
                "Reservasi makanan " .
                $reservation["food_name"] .
                " berhasil dibatalkan dan stok telah dikembalikan.",
                "reservations.php"
            ]);


            // Activity log
            $stmt = $pdo->prepare(
                "INSERT INTO activity_logs
                (
                    user_id,
                    action,
                    description
                )
                VALUES (?, ?, ?)"
            );

            $stmt->execute([
                $userId,
                "cancel_reservation",
                "Membatalkan reservasi #" .
                $reservationId .
                " untuk makanan " .
                $reservation["food_name"]
            ]);


            $pdo->commit();


            $message =
                "Reservasi berhasil dibatalkan. Stok makanan telah dikembalikan.";

            $messageType = "success";


        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $e->getMessage();
            $messageType = "error";

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message =
                "Terjadi kesalahan database.";

            $messageType = "error";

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
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address
         FROM reservations
         INNER JOIN foods
            ON reservations.food_id = foods.id
         INNER JOIN restaurants
            ON foods.restaurant_id = restaurants.id
         WHERE reservations.user_id = ?
         ORDER BY reservations.reserved_at DESC"
    );

    $stmt->execute([$userId]);

    $reservations = $stmt->fetchAll();

} catch (PDOException $e) {

    die("Terjadi kesalahan database.");

}


// ==========================================
// LABEL STATUS
// ==========================================

function statusLabel($status)
{
    return match ($status) {

        "reserved" => "Menunggu Pickup",

        "picked_up" => "Sudah Diambil",

        "cancelled" => "Dibatalkan",

        "expired" => "Kedaluwarsa",

        default => $status

    };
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
        Reservasi Saya | SANTAP+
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


        /* NAVBAR */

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


        /* CONTAINER */

        .container {
            width: 90%;

            max-width: 1100px;

            margin: 40px auto;
        }


        /* HEADER */

        .header {
            margin-bottom: 30px;
        }


        .header h1 {
            color: #173f35;

            margin-bottom: 8px;
        }


        .header p {
            color: #666;
        }


        /* MESSAGE */

        .message {
            padding: 15px 18px;

            border-radius: 12px;

            margin-bottom: 25px;

            font-weight: bold;
        }


        .message.success {
            background: #e6f5e8;

            color: #236b31;
        }


        .message.error {
            background: #fdeaea;

            color: #a12c2c;
        }


        /* LIST */

        .reservation-list {
            display: grid;

            gap: 20px;
        }


        /* CARD */

        .reservation-card {
            background: white;

            border-radius: 18px;

            padding: 24px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.06);
        }


        .reservation-top {
            display: flex;

            justify-content: space-between;

            gap: 20px;

            margin-bottom: 20px;
        }


        .reservation-top h2 {
            margin: 0 0 7px;

            color: #173f35;
        }


        .restaurant {
            color: #777;

            font-size: 14px;
        }


        /* STATUS */

        .status {
            height: fit-content;

            padding: 7px 12px;

            border-radius: 20px;

            background: #fff3cd;

            color: #856404;

            font-size: 13px;

            white-space: nowrap;
        }


        .status.picked_up {
            background: #e6f5e8;

            color: #236b31;
        }


        .status.cancelled,
        .status.expired {
            background: #fdeaea;

            color: #a12c2c;
        }


        /* DETAILS */

        .details {
            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 15px;

            margin-bottom: 20px;
        }


        .detail-box {
            background: #f7f8f5;

            padding: 15px;

            border-radius: 12px;
        }


        .detail-box small {
            display: block;

            color: #777;

            margin-bottom: 5px;
        }


        .detail-box strong {
            color: #173f35;
        }


        /* ADDRESS */

        .address {
            color: #555;

            line-height: 1.6;

            margin-bottom: 15px;
        }


        /* PICKUP */

        .pickup-code {
            background: #173f35;

            color: white;

            padding: 22px;

            border-radius: 14px;

            text-align: center;

            margin-top: 10px;
        }


        .pickup-code small {
            display: block;

            opacity: .8;

            margin-bottom: 7px;
        }


        .pickup-code strong {
            display: block;

            font-size: 24px;

            letter-spacing: 3px;
        }


        .qr-box {
            margin-top: 18px;
        }


        .qr-box img {
            background: white;

            padding: 10px;

            border-radius: 10px;

            width: 180px;

            height: 180px;
        }


        .qr-note {
            margin: 12px 0 0;

            font-size: 13px;

            opacity: .85;
        }


        /* ACTION */

        .reservation-actions {
            margin-top: 18px;

            padding-top: 18px;

            border-top: 1px solid #eee;
        }


        .cancel-form {
            margin: 0;
        }


        .cancel-button {
            border: none;

            padding: 11px 16px;

            background: #b93636;

            color: white;

            border-radius: 9px;

            font-weight: bold;

            cursor: pointer;

            font-size: 14px;
        }


        .cancel-button:hover {
            background: #992c2c;
        }


        .cancel-note {
            margin: 8px 0 0;

            font-size: 12px;

            color: #888;
        }


        /* EMPTY */

        .empty {
            background: white;

            padding: 50px 20px;

            border-radius: 18px;

            text-align: center;

            color: #777;
        }


        .empty h3 {
            color: #173f35;
        }


        /* BUTTON */

        .button {
            display: inline-block;

            margin-top: 10px;

            padding: 11px 16px;

            background: #173f35;

            color: white;

            text-decoration: none;

            border-radius: 9px;

            font-weight: bold;
        }


        /* MOBILE */

        @media (max-width: 650px) {

            .navbar {
                flex-direction: column;

                gap: 12px;
            }


            .navbar a {
                margin-left: 10px;

                margin-right: 10px;
            }


            .reservation-top {
                flex-direction: column;
            }


            .details {
                grid-template-columns: 1fr;
            }


            .pickup-code strong {
                font-size: 20px;

                letter-spacing: 2px;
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


    <section class="header">

        <h1>
            Reservasi Saya
        </h1>


        <p>
            Halo, <?= e($userName); ?>.
            Berikut daftar makanan yang pernah
            kamu reservasi.
        </p>

    </section>



    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div
            class="message
            <?= e($messageType); ?>"
        >

            <?= e($message); ?>

        </div>

    <?php endif; ?>



    <?php if (count($reservations) > 0): ?>


        <div class="reservation-list">


            <?php foreach ($reservations as $reservation): ?>


                <article class="reservation-card">


                    <!-- JUDUL -->

                    <div class="reservation-top">


                        <div>

                            <h2>
                                <?= e(
                                    $reservation["food_name"]
                                ); ?>
                            </h2>


                            <div class="restaurant">

                                <?= e(
                                    $reservation["restaurant_name"]
                                ); ?>

                            </div>

                        </div>



                        <span
                            class="status
                            <?= e(
                                $reservation["status"]
                            ); ?>"
                        >

                            <?= e(
                                statusLabel(
                                    $reservation["status"]
                                )
                            ); ?>

                        </span>


                    </div>



                    <!-- DETAIL -->

                    <div class="details">


                        <div class="detail-box">

                            <small>
                                Jumlah
                            </small>


                            <strong>

                                <?= e(
                                    $reservation["quantity"]
                                ); ?>

                                porsi

                            </strong>

                        </div>



                        <div class="detail-box">

                            <small>
                                Total
                            </small>


                            <strong>

                                <?php if (
                                    $reservation["total_price"] == 0
                                ): ?>

                                    GRATIS

                                <?php else: ?>

                                    Rp
                                    <?= number_format(
                                        $reservation["total_price"],
                                        0,
                                        ",",
                                        "."
                                    ); ?>

                                <?php endif; ?>

                            </strong>

                        </div>



                        <div class="detail-box">

                            <small>
                                Mulai Pickup
                            </small>


                            <strong>

                                <?= date(
                                    "d M Y, H:i",
                                    strtotime(
                                        $reservation["pickup_start"]
                                    )
                                ); ?>

                            </strong>

                        </div>



                        <div class="detail-box">

                            <small>
                                Batas Pickup
                            </small>


                            <strong>

                                <?= date(
                                    "d M Y, H:i",
                                    strtotime(
                                        $reservation["pickup_end"]
                                    )
                                ); ?>

                            </strong>

                        </div>


                    </div>



                    <!-- ALAMAT -->

                    <div class="address">

                        📍

                        <?= e(
                            $reservation["restaurant_address"]
                        ); ?>

                    </div>



                    <!-- QR PICKUP -->

                    <?php if (
                        $reservation["status"] === "reserved"
                    ): ?>


                        <div class="pickup-code">


                            <small>
                                KODE PICKUP
                            </small>


                            <strong>

                                <?= e(
                                    $reservation["pickup_code"]
                                ); ?>

                            </strong>



                            <div class="qr-box">


                                <img
                                    src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=<?= urlencode(
                                        $reservation["pickup_code"]
                                    ); ?>"
                                    alt="QR Pickup"
                                    width="180"
                                    height="180"
                                >


                            </div>



                            <p class="qr-note">

                                Tunjukkan QR ini saat
                                mengambil makanan di restoran.

                            </p>


                        </div>



                        <!-- BATALKAN -->

                        <div class="reservation-actions">

                            <form
                                method="POST"
                                class="cancel-form"
                                onsubmit="return confirm(
                                    'Yakin ingin membatalkan reservasi ini? Stok makanan akan dikembalikan.'
                                );"
                            >

                                <?= csrfField(); ?>


                                <input
                                    type="hidden"
                                    name="action"
                                    value="cancel_reservation"
                                >


                                <input
                                    type="hidden"
                                    name="reservation_id"
                                    value="<?= e(
                                        $reservation["id"]
                                    ); ?>"
                                >


                                <button
                                    type="submit"
                                    class="cancel-button"
                                >

                                    Batalkan Reservasi

                                </button>


                            </form>


                            <p class="cancel-note">

                                Pembatalan hanya dapat dilakukan
                                selama reservasi masih aktif.

                            </p>

                        </div>


                    <?php endif; ?>


                </article>


            <?php endforeach; ?>


        </div>


    <?php else: ?>


        <div class="empty">


            <h3>
                Belum ada reservasi
            </h3>


            <p>
                Yuk cari makanan surplus
                yang tersedia.
            </p>


            <a
                href="dashboard.php"
                class="button"
            >
                Cari Makanan
            </a>


        </div>


    <?php endif; ?>


</main>


</body>

</html>
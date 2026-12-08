<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];
$userName = $_SESSION["user"]["name"];

$message = "";
$messageType = "";

$reservation = null;


/* =========================
   FUNGSI STATUS
========================= */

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


try {

    /* =========================
       DATA RESTORAN
    ========================= */

    $stmt = $pdo->prepare(
        "SELECT *
         FROM restaurants
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->execute([$userId]);

    $restaurant = $stmt->fetch();


    if (!$restaurant) {

        die("Data restoran tidak ditemukan.");

    }


    $restaurantId = $restaurant["id"];


    /* =========================
       PROSES VERIFIKASI
    ========================= */

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        verifyCsrf();


        $pickupCode = trim(
            $_POST["pickup_code"] ?? ""
        );


        if ($pickupCode === "") {

            $message =
                "Masukkan kode pickup terlebih dahulu.";

            $messageType = "error";

        } else {


            /* =========================
               CARI RESERVASI
            ========================= */

            $stmt = $pdo->prepare(
                "SELECT
                    reservations.*,
                    foods.name AS food_name,
                    foods.restaurant_id,
                    foods.pickup_start,
                    foods.pickup_end,
                    users.name AS customer_name
                 FROM reservations
                 INNER JOIN foods
                    ON reservations.food_id = foods.id
                 INNER JOIN users
                    ON reservations.user_id = users.id
                 WHERE reservations.pickup_code = ?
                 AND foods.restaurant_id = ?
                 LIMIT 1"
            );


            $stmt->execute([
                $pickupCode,
                $restaurantId
            ]);


            $reservation = $stmt->fetch();


            /* =========================
               KODE TIDAK DITEMUKAN
            ========================= */

            if (!$reservation) {

                $message =
                    "Kode pickup tidak ditemukan atau bukan milik restoran ini.";

                $messageType = "error";


            /* =========================
               CEK STATUS
            ========================= */

            } elseif (
                $reservation["status"] !== "reserved"
            ) {


                if (
                    $reservation["status"] === "picked_up"
                ) {

                    $message =
                        "Pickup ini sudah pernah digunakan.";

                } elseif (
                    $reservation["status"] === "cancelled"
                ) {

                    $message =
                        "Reservasi ini sudah dibatalkan.";

                } elseif (
                    $reservation["status"] === "expired"
                ) {

                    $message =
                        "Reservasi ini sudah kedaluwarsa.";

                } else {

                    $message =
                        "Reservasi tidak dapat diverifikasi.";

                }


                $messageType = "error";


            /* =========================
               RESERVASI MASIH VALID
            ========================= */

            } else {


                $pickupStart = strtotime(
                    $reservation["pickup_start"]
                );


                $pickupEnd = strtotime(
                    $reservation["pickup_end"]
                );


                /* =========================
                   BELUM MASUK WAKTU PICKUP
                ========================= */

                if (time() < $pickupStart) {

                    $message =
                        "Waktu pickup belum dimulai.";

                    $messageType = "error";


                /* =========================
                   PICKUP SUDAH BERAKHIR
                ========================= */

                } elseif (time() > $pickupEnd) {


                    $stmt = $pdo->prepare(
                        "UPDATE reservations
                         SET status = 'expired'
                         WHERE id = ?
                         AND status = 'reserved'"
                    );


                    $stmt->execute([
                        $reservation["id"]
                    ]);


                    $message =
                        "Waktu pickup reservasi ini sudah berakhir.";

                    $messageType = "error";


                    $reservation["status"] = "expired";


                /* =========================
                   VERIFIKASI BERHASIL
                ========================= */

                } else {


                    /*
                     * Tandai reservasi sebagai
                     * sudah diambil.
                     */

                    $stmt = $pdo->prepare(
                        "UPDATE reservations
                         SET status = 'picked_up',
                             picked_up_at = NOW()
                         WHERE id = ?
                         AND status = 'reserved'"
                    );


                    $stmt->execute([
                        $reservation["id"]
                    ]);


                    /* =========================
                       NOTIFIKASI USER
                    ========================= */

                    $stmt = $pdo->prepare(
                        "INSERT INTO notifications
                        (
                            user_id,
                            type,
                            title,
                            message,
                            link
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?,
                            ?,
                            ?
                        )"
                    );


                    $stmt->execute([

                        $reservation["user_id"],

                        "pickup",

                        "Pickup berhasil",

                        "Pesanan " .
                        $reservation["food_name"] .
                        " sudah berhasil diambil.",

                        "user/reservations.php"

                    ]);


                    /* =========================
                       ACTIVITY LOG
                    ========================= */

                    $stmt = $pdo->prepare(
                        "INSERT INTO activity_logs
                        (
                            user_id,
                            action,
                            description
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?
                        )"
                    );


                    $stmt->execute([

                        $reservation["user_id"],

                        "pickup_verified",

                        "Pickup " .
                        $reservation["pickup_code"] .
                        " berhasil diverifikasi oleh restoran."

                    ]);


                    /* =========================
                       HASIL BERHASIL
                    ========================= */

                    $message =
                        "Pickup berhasil diverifikasi! Pesanan sudah ditandai sebagai sudah diambil.";

                    $messageType = "success";


                    $reservation["status"] =
                        "picked_up";

                }

            }

        }

    }


} catch (PDOException $e) {

    die(
        "Terjadi kesalahan database: " .
        $e->getMessage()
    );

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
        Verifikasi Pickup | SANTAP+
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


        /* =========================
           NAVBAR
        ========================= */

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


        /* =========================
           CONTAINER
        ========================= */

        .container {
            width: 90%;

            max-width: 700px;

            margin: 50px auto;
        }


        /* =========================
           HEADER
        ========================= */

        .header {
            text-align: center;

            margin-bottom: 30px;
        }


        .header h1 {
            color: #173f35;

            margin-bottom: 10px;
        }


        .header p {
            color: #666;

            line-height: 1.6;
        }


        /* =========================
           CARD
        ========================= */

        .card {
            background: white;

            padding: 30px;

            border-radius: 20px;

            box-shadow:
                0 8px 30px
                rgba(0,0,0,.07);
        }


        /* =========================
           FORM
        ========================= */

        label {
            display: block;

            margin-bottom: 8px;

            font-weight: bold;

            color: #173f35;
        }


        input {
            width: 100%;

            padding: 15px;

            border: 1px solid #ddd;

            border-radius: 10px;

            font-size: 16px;

            outline: none;

            text-transform: uppercase;
        }


        input:focus {
            border-color: #173f35;
        }


        .button {
            width: 100%;

            margin-top: 15px;

            padding: 14px;

            border: none;

            border-radius: 10px;

            background: #173f35;

            color: white;

            font-size: 16px;

            font-weight: bold;

            cursor: pointer;
        }


        .button:hover {
            opacity: .9;
        }


        /* =========================
           MESSAGE
        ========================= */

        .message {
            padding: 15px;

            border-radius: 10px;

            margin-bottom: 20px;

            line-height: 1.5;
        }


        .message.success {
            background: #e6f5e8;

            color: #236b31;
        }


        .message.error {
            background: #fdeaea;

            color: #a12c2c;
        }


        /* =========================
           RESULT
        ========================= */

        .result {
            margin-top: 25px;

            padding: 20px;

            background: #f7f8f5;

            border-radius: 15px;
        }


        .result h2 {
            margin-top: 0;

            color: #173f35;
        }


        .result-row {
            display: flex;

            justify-content: space-between;

            gap: 20px;

            padding: 12px 0;

            border-bottom: 1px solid #e5e5e5;
        }


        .result-row:last-child {
            border-bottom: none;
        }


        .result-row span:first-child {
            color: #777;
        }


        .result-row strong {
            text-align: right;

            color: #173f35;
        }


        .success-icon {
            text-align: center;

            font-size: 48px;

            margin-bottom: 10px;
        }


        /* =========================
           BACK
        ========================= */

        .back {
            display: inline-block;

            margin-top: 20px;

            color: #173f35;

            font-weight: bold;

            text-decoration: none;
        }


        /* =========================
           MOBILE
        ========================= */

        @media (max-width: 600px) {

            .navbar {
                flex-direction: column;

                gap: 12px;
            }


            .navbar a {
                margin: 0 8px;
            }


            .card {
                padding: 20px;
            }


            .result-row {
                flex-direction: column;

                gap: 5px;
            }


            .result-row strong {
                text-align: left;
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
            Verifikasi Pickup
        </h1>


        <p>
            Masukkan kode pickup pelanggan
            untuk memverifikasi pengambilan makanan.
        </p>


    </section>



    <div class="card">


        <!-- PESAN -->

        <?php if ($message !== ""): ?>


            <div
                class="message
                <?= e($messageType); ?>"
            >

                <?= e($message); ?>

            </div>


        <?php endif; ?>



        <!-- FORM -->

        <form
            method="POST"
            action=""
        >


            <?= csrfField(); ?>


            <label for="pickup_code">

                Kode Pickup

            </label>


            <input
                type="text"
                id="pickup_code"
                name="pickup_code"
                placeholder="Contoh: SNT-ABC12345"
                autocomplete="off"
                required
            >


            <button
                type="submit"
                class="button"
            >

                Verifikasi Pickup

            </button>


        </form>



        <!-- HASIL -->

        <?php if ($reservation): ?>


            <div class="result">


                <?php if (
                    $reservation["status"] === "picked_up"
                ): ?>


                    <div class="success-icon">
                        ✅
                    </div>


                <?php endif; ?>


                <h2>
                    Detail Reservasi
                </h2>



                <div class="result-row">

                    <span>
                        Pelanggan
                    </span>


                    <strong>
                        <?= e(
                            $reservation["customer_name"]
                        ); ?>
                    </strong>

                </div>



                <div class="result-row">

                    <span>
                        Makanan
                    </span>


                    <strong>
                        <?= e(
                            $reservation["food_name"]
                        ); ?>
                    </strong>

                </div>



                <div class="result-row">

                    <span>
                        Jumlah
                    </span>


                    <strong>

                        <?= e(
                            $reservation["quantity"]
                        ); ?>

                        porsi

                    </strong>

                </div>



                <div class="result-row">

                    <span>
                        Kode Pickup
                    </span>


                    <strong>

                        <?= e(
                            $reservation["pickup_code"]
                        ); ?>

                    </strong>

                </div>



                <div class="result-row">

                    <span>
                        Status
                    </span>


                    <strong>

                        <?= e(
                            statusLabel(
                                $reservation["status"]
                            )
                        ); ?>

                    </strong>

                </div>


            </div>


        <?php endif; ?>



        <a
            href="dashboard.php"
            class="back"
        >

            ← Kembali ke Dashboard

        </a>


    </div>


</main>


</body>

</html>
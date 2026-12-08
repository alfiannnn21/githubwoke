<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

$restaurant = requireApprovedRestaurant($pdo);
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


    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }


        body {
            margin: 0;

            font-family: "DM Sans", system-ui, -apple-system, sans-serif;

            background: #faf4f6;

            color: #2a0813;
        }


        /* =========================
           NAVBAR
        ========================= */

        .navbar {
            background: linear-gradient(135deg, #26040d 0%, #420b1b 70%, #540e23 100%);

            color: white;

            padding: 18px 6%;

            display: flex;

            justify-content: space-between;

            align-items: center;

            box-shadow: 0 4px 20px rgba(38, 4, 13, 0.35);
        }


        .logo {
            font-size: 24px;

            font-weight: 800;
            font-family: "Plus Jakarta Sans", sans-serif;
            letter-spacing: -.02em;
        }


        .navbar a {
            color: rgba(255, 255, 255, 0.85);

            text-decoration: none;

            margin-left: 20px;
            font-weight: 600;
            transition: color .18s;
        }

        .navbar a:hover {
            color: #fff;
            text-decoration: underline;
        }


        /* =========================
           CONTAINER
        ========================= */

        .container {
            width: 90%;

            max-width: 720px;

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
            color: #420b1b;
            font-family: "Plus Jakarta Sans", sans-serif;
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -.02em;

            margin-bottom: 10px;
        }


        .header p {
            color: #6e4d58;

            line-height: 1.6;
            font-size: 15px;
        }


        /* =========================
           CARD
        ========================= */

        .card {
            background: white;

            padding: 38px;

            border-radius: 22px;
            border: 1.5px solid #ecdce2;

            box-shadow:
                0 10px 32px rgba(66, 11, 27, .08);
        }


        /* =========================
           FORM
        ========================= */

        label {
            display: block;

            margin-bottom: 8px;

            font-weight: 700;
            font-size: 14px;

            color: #420b1b;
        }


        input {
            width: 100%;

            padding: 15px 18px;

            border: 1.5px solid #ecdce2;

            border-radius: 12px;

            font-size: 16px;
            font-family: inherit;
            color: #2a0813;
            background: #fff;

            outline: none;

            text-transform: uppercase;
            transition: border-color .18s, box-shadow .18s;
        }


        input:focus {
            border-color: #84183a;
            box-shadow: 0 0 0 4px rgba(132, 24, 58, .15);
        }


        .button {
            width: 100%;

            margin-top: 18px;

            padding: 14px;

            border: none;

            border-radius: 999px;

            background: linear-gradient(135deg, #420b1b 0%, #63122c 100%);

            color: white;

            font-size: 16px;

            font-weight: 700;
            font-family: inherit;

            cursor: pointer;
            box-shadow: 0 6px 18px rgba(66, 11, 27, .25);
            transition: transform .18s ease, box-shadow .18s ease;
        }


        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 24px rgba(66, 11, 27, .35);
            background: linear-gradient(135deg, #540e23 0%, #751534 100%);
        }


        /* =========================
           MESSAGE
        ========================= */

        .message {
            padding: 15px 18px;

            border-radius: 12px;

            margin-bottom: 20px;

            line-height: 1.5;
            font-size: 14.5px;
        }


        .message.success {
            background: #eaf7ee;

            color: #196b34;
            border: 1px solid rgba(25, 107, 52, .2);
        }


        .message.error {
            background: #fdebee;

            color: #b21e35;
            border: 1px solid rgba(178, 30, 53, .2);
        }


        /* =========================
           RESULT
        ========================= */

        .result {
            margin-top: 25px;

            padding: 24px;

            background: #fbf0f3;
            border: 1px solid #ecdce2;

            border-radius: 18px;
        }


        .result h2 {
            margin-top: 0;

            color: #420b1b;
            font-family: "Plus Jakarta Sans", sans-serif;
            font-size: 20px;
            font-weight: 800;
        }


        .result-row {
            display: flex;

            justify-content: space-between;

            gap: 20px;

            padding: 14px 0;

            border-bottom: 1px solid #ecdce2;
        }


        .result-row:last-child {
            border-bottom: none;
        }


        .result-row span:first-child {
            color: #6e4d58;
            font-size: 14px;
        }


        .result-row strong {
            text-align: right;

            color: #2a0813;
            font-size: 15px;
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
            display: inline-flex;
            align-items: center;
            gap: 6px;

            margin-top: 20px;

            color: #84183a;

            font-weight: 700;

            text-decoration: none;
            transition: color .18s;
        }

        .back:hover {
            color: #420b1b;
            text-decoration: underline;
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

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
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
                        âœ…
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

            â† Kembali ke Dashboard

        </a>


    </div>


</main>


</body>

</html>

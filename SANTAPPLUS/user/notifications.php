<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$user = currentUser();

$message = "";
$error = "";


/* =========================
   TANDAI SEMUA DIBACA
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $action = $_POST["action"] ?? "";

    if ($action === "mark_all_read") {

        try {

            $stmt = $pdo->prepare(
                "UPDATE notifications
                 SET is_read = 1
                 WHERE user_id = ?
                 AND is_read = 0"
            );

            $stmt->execute([
                $user["id"]
            ]);

            $message = "Semua notifikasi telah ditandai sudah dibaca.";

        } catch (PDOException $e) {

            $error = "Gagal memperbarui notifikasi.";

        }
    }
}


/* =========================
   AMBIL NOTIFIKASI
========================= */

$notifications = [];

try {

    $stmt = $pdo->prepare(
        "SELECT *
         FROM notifications
         WHERE user_id = ?
         ORDER BY created_at DESC"
    );

    $stmt->execute([
        $user["id"]
    ]);

    $notifications = $stmt->fetchAll();

} catch (PDOException $e) {

    $notifications = [];

    $error = "Gagal mengambil notifikasi.";

}


/* =========================
   OTOMATIS TANDAI DIBACA
========================= */
/*
   Hanya dijalankan ketika halaman
   dibuka secara GET.

   Jadi kalau user menekan tombol
   "Tandai semua dibaca", pesan sukses
   tidak tertimpa.
*/

if ($_SERVER["REQUEST_METHOD"] === "GET") {

    try {

        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE user_id = ?
             AND is_read = 0"
        );

        $stmt->execute([
            $user["id"]
        ]);

    } catch (PDOException $e) {

        $error = "Gagal memperbarui status notifikasi.";

    }
}


/* =========================
   ICON NOTIFIKASI
========================= */

function notificationIcon($type)
{
    switch ($type) {

        case "reservation_success":
            return "bi-check-circle-fill";

        case "reservation_cancelled":
            return "bi-x-circle-fill";

        case "reservation_expired":
            return "bi-clock-history";

        case "pickup_success":
            return "bi-bag-check-fill";

        default:
            return "bi-bell-fill";
    }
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
        Notifikasi | SANTAP+
    </title>


    <!-- FONT -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap"
        rel="stylesheet"
    >


    <!-- ICON -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >


    <style>

        * {
            box-sizing: border-box;
        }


        body {
            margin: 0;

            background: #f7f8f5;

            color: #173f35;

            font-family: "DM Sans", sans-serif;
        }


        .container {
            width: min(1100px, 92%);

            margin: auto;
        }


        /* =========================
           HEADER
        ========================= */

        .header {
            background: white;

            border-bottom:
                1px solid #e8ebe5;
        }


        .header-inner {
            min-height: 72px;

            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 20px;
        }


        .brand {
            display: flex;

            align-items: center;

            gap: 10px;

            text-decoration: none;

            color: #173f35;

            font-family:
                "Plus Jakarta Sans",
                sans-serif;

            font-weight: 800;

            font-size: 20px;
        }


        .brand-mark {
            width: 38px;
            height: 38px;

            border-radius: 12px;

            background: #173f35;

            color: #c8e86b;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 15px;
        }


        .brand-plus {
            color: #8daf32;
        }


        .back-link {
            color: #173f35;

            text-decoration: none;

            font-weight: 600;

            display: flex;

            align-items: center;

            gap: 7px;
        }


        .back-link:hover {
            opacity: .75;
        }


        /* =========================
           MAIN
        ========================= */

        .main {
            padding: 45px 0 70px;
        }


        .top-section {
            display: flex;

            align-items: flex-end;

            justify-content: space-between;

            gap: 20px;

            margin-bottom: 25px;
        }


        .eyebrow {
            font-size: 12px;

            font-weight: 800;

            letter-spacing: .12em;

            color: #79913d;

            margin-bottom: 8px;
        }


        h1 {
            margin: 0;

            font-family:
                "Plus Jakarta Sans",
                sans-serif;

            font-size: 34px;
        }


        .description {
            margin: 8px 0 0;

            color: #718079;
        }


        /* =========================
           BUTTON
        ========================= */

        .read-button {
            border: none;

            background: #173f35;

            color: white;

            padding: 12px 18px;

            border-radius: 12px;

            font-family: inherit;

            font-weight: 700;

            cursor: pointer;

            transition: .2s ease;
        }


        .read-button:hover {
            background: #245548;

            transform: translateY(-1px);
        }


        /* =========================
           ALERT
        ========================= */

        .alert {
            padding: 13px 16px;

            border-radius: 12px;

            margin-bottom: 18px;

            font-weight: 600;
        }


        .alert-success {
            background: #eaf5d0;

            color: #46631b;
        }


        .alert-error {
            background: #fde9e7;

            color: #a23a30;
        }


        /* =========================
           NOTIFICATION LIST
        ========================= */

        .notification-list {
            display: flex;

            flex-direction: column;

            gap: 12px;
        }


        .notification-card {
            background: white;

            border:
                1px solid #e7ebe4;

            border-radius: 18px;

            padding: 18px;

            display: flex;

            align-items: flex-start;

            gap: 16px;

            transition: .2s ease;
        }


        .notification-card:hover {
            transform: translateY(-2px);

            box-shadow:
                0 8px 25px
                rgba(23, 63, 53, .06);
        }


        .notification-icon {
            width: 46px;
            height: 46px;

            flex: 0 0 46px;

            border-radius: 14px;

            background: #edf5d8;

            color: #527027;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 20px;
        }


        .notification-content {
            flex: 1;
        }


        .notification-title {
            margin: 0 0 5px;

            font-family:
                "Plus Jakarta Sans",
                sans-serif;

            font-size: 15px;
        }


        .notification-message {
            margin: 0;

            color: #66746e;

            line-height: 1.6;

            font-size: 14px;
        }


        .notification-date {
            margin-top: 8px;

            color: #9aa39f;

            font-size: 12px;
        }


        /* =========================
           EMPTY
        ========================= */

        .empty {
            background: white;

            border:
                1px solid #e7ebe4;

            border-radius: 20px;

            padding: 60px 25px;

            text-align: center;
        }


        .empty-icon {
            width: 70px;
            height: 70px;

            margin:
                auto auto 18px;

            border-radius: 20px;

            background: #edf5d8;

            color: #66822f;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 30px;
        }


        .empty h3 {
            margin: 0 0 8px;

            font-family:
                "Plus Jakarta Sans",
                sans-serif;
        }


        .empty p {
            margin: 0;

            color: #7b8782;
        }


        /* =========================
           RESPONSIVE
        ========================= */

        @media (max-width: 650px) {

            .top-section {

                align-items: flex-start;

                flex-direction: column;
            }


            h1 {
                font-size: 28px;
            }


            .read-button {
                width: 100%;
            }


            .notification-card {
                padding: 15px;
            }

        }

    </style>

</head>


<body>


<!-- =========================
     HEADER
========================= -->

<header class="header">

    <div class="container header-inner">


        <a
            href="../index.php"
            class="brand"
        >

            <span class="brand-mark">
                S+
            </span>


            <span>
                SANTAP<span class="brand-plus">+</span>
            </span>

        </a>


        <a
            href="dashboard.php"
            class="back-link"
        >

            <i class="bi bi-arrow-left"></i>

            Dashboard

        </a>


    </div>

</header>



<!-- =========================
     MAIN
========================= -->

<main class="main">

    <div class="container">


        <!-- HEADER -->

        <div class="top-section">


            <div>

                <div class="eyebrow">
                    PUSAT INFORMASI
                </div>


                <h1>
                    Notifikasi
                </h1>


                <p class="description">

                    Semua informasi tentang reservasi
                    dan aktivitas SANTAP+ kamu.

                </p>

            </div>



            <?php if (count($notifications) > 0): ?>


                <form method="POST">

                    <?= csrfField(); ?>


                    <input
                        type="hidden"
                        name="action"
                        value="mark_all_read"
                    >


                    <button
                        type="submit"
                        class="read-button"
                    >

                        <i class="bi bi-check2-all"></i>

                        Tandai semua dibaca

                    </button>

                </form>


            <?php endif; ?>


        </div>



        <!-- SUCCESS -->

        <?php if ($message): ?>

            <div class="alert alert-success">

                <?= e($message); ?>

            </div>

        <?php endif; ?>



        <!-- ERROR -->

        <?php if ($error): ?>

            <div class="alert alert-error">

                <?= e($error); ?>

            </div>

        <?php endif; ?>



        <!-- NOTIFICATIONS -->

        <?php if (count($notifications) > 0): ?>


            <div class="notification-list">


                <?php foreach ($notifications as $notification): ?>


                    <div class="notification-card">


                        <div class="notification-icon">

                            <i
                                class="bi <?= e(
                                    notificationIcon(
                                        $notification["type"]
                                    )
                                ); ?>"
                            ></i>

                        </div>



                        <div class="notification-content">


                            <h3 class="notification-title">

                                <?= e(
                                    $notification["title"]
                                ); ?>

                            </h3>


                            <p class="notification-message">

                                <?= e(
                                    $notification["message"]
                                ); ?>

                            </p>


                            <div class="notification-date">

                                <i class="bi bi-clock"></i>

                                <?= date(
                                    "d M Y • H:i",
                                    strtotime(
                                        $notification["created_at"]
                                    )
                                ); ?>

                            </div>


                        </div>


                    </div>


                <?php endforeach; ?>


            </div>


        <?php else: ?>


            <div class="empty">


                <div class="empty-icon">

                    <i class="bi bi-bell-slash"></i>

                </div>


                <h3>
                    Belum ada notifikasi
                </h3>


                <p>

                    Notifikasi aktivitas SANTAP+
                    kamu akan muncul di sini.

                </p>


            </div>


        <?php endif; ?>


    </div>

</main>


</body>

</html>
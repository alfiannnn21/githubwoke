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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Admin Dashboard | SANTAP+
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

            gap: 20px;
        }


        .logo {
            font-size: 24px;

            font-weight: bold;
        }


        .navbar-links {
            display: flex;

            flex-wrap: wrap;

            gap: 18px;

            align-items: center;
        }


        .navbar a {
            color: white;

            text-decoration: none;

            font-size: 14px;
        }


        .navbar a:hover {
            text-decoration: underline;
        }


        /* =========================
           CONTAINER
        ========================= */

        .container {
            width: 90%;

            max-width: 1250px;

            margin: 40px auto;
        }


        h1 {
            color: #173f35;

            margin-bottom: 8px;
        }


        .intro {
            color: #666;

            margin-bottom: 30px;
        }


        /* =========================
           MENU ADMIN
        ========================= */

        .menu-title {
            color: #173f35;

            margin-bottom: 15px;
        }


        .admin-menu {
            display: grid;

            grid-template-columns:
                repeat(6, 1fr);

            gap: 12px;

            margin-bottom: 35px;
        }


        .menu-item {
            background: #173f35;

            color: white;

            padding: 15px 10px;

            border-radius: 12px;

            text-align: center;

            text-decoration: none;

            font-weight: bold;

            font-size: 14px;
        }


        .menu-item:hover {
            opacity: .9;
        }


        /* =========================
           STATISTIK
        ========================= */

        .stats {
            display: grid;

            grid-template-columns:
                repeat(4, 1fr);

            gap: 18px;

            margin: 20px 0 40px;
        }


        .stat {
            background: white;

            padding: 22px;

            border-radius: 16px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.06);
        }


        .stat span {
            color: #777;

            font-size: 14px;
        }


        .stat h2 {
            margin: 8px 0 0;

            color: #173f35;
        }


        /* =========================
           SECTION
        ========================= */

        .section {
            margin-bottom: 40px;
        }


        .section h2 {
            color: #173f35;

            margin-bottom: 15px;
        }


        /* =========================
           TABLE
        ========================= */

        .table-box {
            background: white;

            padding: 20px;

            border-radius: 16px;

            overflow-x: auto;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.06);
        }


        table {
            width: 100%;

            border-collapse: collapse;
        }


        th,
        td {
            padding: 13px;

            border-bottom:
                1px solid #eee;

            text-align: left;

            vertical-align: top;
        }


        th {
            color: #173f35;
        }


        .button {
            display: inline-block;

            padding: 8px 12px;

            background: #173f35;

            color: white;

            text-decoration: none;

            border-radius: 8px;

            font-size: 13px;
        }


        .button:hover {
            opacity: .9;
        }


        .empty {
            text-align: center;

            padding: 30px;

            color: #777;
        }


        /* =========================
           REVENUE
        ========================= */

        .revenue {
            color: #173f35;

            font-weight: bold;
        }


        /* =========================
           MOBILE
        ========================= */

        @media (max-width: 1000px) {

            .admin-menu {
                grid-template-columns:
                    repeat(3, 1fr);
            }


            .stats {
                grid-template-columns:
                    repeat(2, 1fr);
            }

        }


        @media (max-width: 650px) {

            .navbar {
                flex-direction: column;

                align-items: flex-start;
            }


            .navbar-links {
                gap: 12px;
            }


            .admin-menu {
                grid-template-columns: 1fr 1fr;
            }


            .stats {
                grid-template-columns: 1fr;
            }


            .container {
                width: 94%;

                margin-top: 25px;
            }

        }

    </style>

</head>


<body>


<nav class="navbar">

    <div class="logo">
        SANTAP+ ADMIN
    </div>


    <div class="navbar-links">

        <a href="../index.php">
            Beranda
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>

    </div>

</nav>



<main class="container">


    <h1>
        Dashboard Admin
    </h1>


    <p class="intro">
        Pantau aktivitas dan kelola seluruh sistem SANTAP+.
    </p>



    <!-- MENU ADMIN -->

    <div class="section">

        <h2 class="menu-title">
            Menu Administrasi
        </h2>


        <div class="admin-menu">

            <a
                class="menu-item"
                href="users.php"
            >
                Users
            </a>


            <a
                class="menu-item"
                href="restaurants.php"
            >
                Restaurants
            </a>


            <a
                class="menu-item"
                href="foods.php"
            >
                Foods
            </a>


            <a
                class="menu-item"
                href="reservations.php"
            >
                Reservations
            </a>


            <a
                class="menu-item"
                href="statistics.php"
            >
                Statistics
            </a>


            <a
                class="menu-item"
                href="activity_logs.php"
            >
                Activity Logs
            </a>

        </div>

    </div>



    <!-- STATISTIK -->

    <section class="stats">


        <div class="stat">

            <span>
                Total User
            </span>

            <h2>
                <?= e($totalUsers); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Total Restoran
            </span>

            <h2>
                <?= e($totalRestaurants); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Restoran Pending
            </span>

            <h2>
                <?= e($pendingRestaurants); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Restoran Approved
            </span>

            <h2>
                <?= e($approvedRestaurants); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Total Makanan
            </span>

            <h2>
                <?= e($totalFoods); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Makanan Aktif
            </span>

            <h2>
                <?= e($activeFoods); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Total Reservasi
            </span>

            <h2>
                <?= e($totalReservations); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Pickup Berhasil
            </span>

            <h2>
                <?= e($pickedUpReservations); ?>
            </h2>

        </div>


        <div class="stat">

            <span>
                Makanan Terselamatkan
            </span>

            <h2>
                <?= e($rescuedPortions); ?>
                porsi
            </h2>

        </div>


        <div class="stat">

            <span>
                Total Pendapatan
            </span>

            <h2 class="revenue">
                Rp <?= number_format(
                    $totalRevenue,
                    0,
                    ",",
                    "."
                ); ?>
            </h2>

        </div>


    </section>



    <!-- PENDING RESTAURANT -->

    <section class="section">

        <h2>
            Restoran Menunggu Approval
        </h2>


        <div class="table-box">

            <?php if (count($pendingList) > 0): ?>

                <table>

                    <thead>

                        <tr>

                            <th>
                                Restoran
                            </th>

                            <th>
                                Email
                            </th>

                            <th>
                                Alamat
                            </th>

                            <th>
                                Tanggal Daftar
                            </th>

                            <th>
                                Aksi
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $pendingList
                            as $restaurant
                        ): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $restaurant["name"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["email"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["address"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["created_at"]
                                    ); ?>
                                </td>


                                <td>

                                    <a
                                        class="button"
                                        href="restaurant_approval.php?id=<?= e(
                                            $restaurant["id"]
                                        ); ?>"
                                    >
                                        Kelola
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    Tidak ada restoran
                    yang menunggu approval.

                </div>

            <?php endif; ?>

        </div>

    </section>



    <!-- AKTIVITAS TERBARU -->

    <section class="section">

        <h2>
            Aktivitas Terbaru
        </h2>


        <div class="table-box">

            <?php if (
                count($latestActivities) > 0
            ): ?>

                <table>

                    <thead>

                        <tr>

                            <th>
                                Waktu
                            </th>

                            <th>
                                User
                            </th>

                            <th>
                                Action
                            </th>

                            <th>
                                Deskripsi
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $latestActivities
                            as $activity
                        ): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $activity["created_at"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["user_name"]
                                        ?? "System"
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["action"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["description"]
                                    ); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    Belum ada aktivitas.

                </div>

            <?php endif; ?>

        </div>

    </section>


</main>


</body>

</html>
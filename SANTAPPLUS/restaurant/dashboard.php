<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];

$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";


// =========================
// DATA RESTORAN
// =========================

try {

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

} catch (PDOException $e) {

    die("Terjadi kesalahan database.");

}


// =========================
// STATISTIK
// =========================

try {

    // Total makanan
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM foods
         WHERE restaurant_id = ?"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalFoods = (int) $stmt->fetchColumn();


    // Makanan aktif
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM foods
         WHERE restaurant_id = ?
         AND status = 'active'
         AND available_quantity > 0
         AND pickup_end > NOW()"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $activeFoods = (int) $stmt->fetchColumn();


    // Total reservasi
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalReservations =
        (int) $stmt->fetchColumn();


    // Total porsi terselamatkan
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.quantity), 0)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'picked_up'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $rescuedPortions =
        (int) $stmt->fetchColumn();


    // Total pendapatan
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.total_price), 0)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'picked_up'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $revenue =
        (float) $stmt->fetchColumn();


    // Total stok aktif
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(available_quantity), 0)
         FROM foods
         WHERE restaurant_id = ?
         AND status = 'active'
         AND pickup_end > NOW()"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $activeStock =
        (int) $stmt->fetchColumn();


} catch (PDOException $e) {

    $totalFoods = 0;
    $activeFoods = 0;
    $totalReservations = 0;
    $rescuedPortions = 0;
    $revenue = 0;
    $activeStock = 0;

}


// =========================
// MAKANAN TERBARU
// =========================

try {

    $stmt = $pdo->prepare(
        "SELECT
            foods.*,
            categories.name AS category_name
         FROM foods
         LEFT JOIN categories
            ON foods.category_id = categories.id
         WHERE foods.restaurant_id = ?
         ORDER BY foods.created_at DESC
         LIMIT 20"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $foods = $stmt->fetchAll();

} catch (PDOException $e) {

    $foods = [];

}


// =========================
// HELPER STATUS
// =========================

function foodStatusLabel($status)
{
    switch ($status) {

        case "active":
            return "Aktif";

        case "sold_out":
            return "Habis";

        case "expired":
            return "Kedaluwarsa";

        case "closed":
            return "Ditutup";

        default:
            return ucfirst($status);
    }
}


function foodStatusClass($status)
{
    switch ($status) {

        case "active":
            return "status-active";

        case "sold_out":
            return "status-soldout";

        case "expired":
            return "status-expired";

        case "closed":
            return "status-closed";

        default:
            return "";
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
        Dashboard Restoran | SANTAP+
    </title>


    <style>

        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            font-family:
                Arial,
                sans-serif;

            background: #f5f7f3;

            color: #222;

        }


        .navbar {

            background: #173f35;

            color: white;

            padding:
                18px 6%;

            display: flex;

            justify-content:
                space-between;

            align-items: center;

        }


        .logo {

            font-size: 24px;

            font-weight: bold;

        }


        .navbar-links {

            display: flex;

            align-items: center;

            gap: 20px;

        }


        .navbar a {

            color: white;

            text-decoration: none;

        }


        .container {

            width: 90%;

            max-width: 1200px;

            margin: 35px auto;

        }


        .welcome {

            margin-bottom: 25px;

        }


        .welcome h1 {

            margin: 0 0 8px;

            color: #173f35;

        }


        .welcome p {

            margin: 0;

            color: #666;

        }


        .restaurant-status {

            display: inline-block;

            margin-top: 12px;

            padding:
                7px 12px;

            border-radius: 999px;

            background: #e7f5e9;

            color: #26733a;

            font-size: 13px;

            font-weight: bold;

        }


        .alert {

            padding:
                14px 18px;

            border-radius: 12px;

            margin-bottom: 20px;

            font-size: 14px;

            font-weight: 600;

        }


        .alert.success {

            background: #e7f5e9;

            color: #26733a;

        }


        .alert.error {

            background: #fdeaea;

            color: #a12c2c;

        }


        .stats {

            display: grid;

            grid-template-columns:
                repeat(4, 1fr);

            gap: 18px;

            margin-bottom: 25px;

        }


        .stat-card {

            background: white;

            padding: 22px;

            border-radius: 18px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.05);

        }


        .stat-label {

            color: #777;

            font-size: 14px;

            margin-bottom: 10px;

        }


        .stat-value {

            color: #173f35;

            font-size: 28px;

            font-weight: bold;

        }


        .stock-strip {

            background: #173f35;

            color: white;

            padding: 20px 24px;

            border-radius: 18px;

            margin-bottom: 25px;

            display: flex;

            justify-content:
                space-between;

            align-items: center;

            gap: 20px;

        }


        .stock-strip strong {

            font-size: 20px;

        }


        .stock-strip span {

            color: #dcebd8;

            font-size: 14px;

        }


        .section {

            background: white;

            border-radius: 18px;

            padding: 25px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.05);

            margin-bottom: 25px;

        }


        .section-header {

            display: flex;

            justify-content:
                space-between;

            align-items: center;

            margin-bottom: 20px;

        }


        .section-header h2 {

            margin: 0;

            color: #173f35;

        }


        .btn-add {

            background: #173f35;

            color: white;

            text-decoration: none;

            padding:
                11px 16px;

            border-radius: 10px;

            font-weight: bold;

        }


        .table-wrapper {

            overflow-x: auto;

        }


        table {

            width: 100%;

            border-collapse:
                collapse;

            min-width: 850px;

        }


        th {

            text-align: left;

            padding: 14px 10px;

            border-bottom:
                2px solid #eee;

            color: #666;

            font-size: 13px;

        }


        td {

            padding: 16px 10px;

            border-bottom:
                1px solid #eee;

            vertical-align: middle;

        }


        .food-name {

            font-weight: bold;

            color: #173f35;

        }


        .food-category {

            font-size: 12px;

            color: #888;

            margin-top: 4px;

        }


        .price {

            font-weight: bold;

        }


        .stock-number {

            font-weight: bold;

        }


        .status {

            display: inline-block;

            padding:
                6px 10px;

            border-radius: 999px;

            font-size: 12px;

            font-weight: bold;

        }


        .status-active {

            background: #e7f5e9;

            color: #26733a;

        }


        .status-soldout {

            background: #fff3dc;

            color: #946200;

        }


        .status-expired {

            background: #f1f1f1;

            color: #777;

        }


        .status-closed {

            background: #fdeaea;

            color: #a12c2c;

        }


        .food-actions {

            display: flex;

            gap: 8px;

            align-items: center;

            flex-wrap: wrap;

        }


        .food-actions form {

            margin: 0;

        }


        .food-actions a,
        .food-actions button {

            font-family: inherit;

            font-size: 13px;

            padding:
                8px 11px;

            border-radius: 8px;

            border: 1px solid #ddd;

            background: white;

            color: #173f35;

            text-decoration: none;

            cursor: pointer;

        }


        .food-actions button {

            background: #173f35;

            color: white;

            border-color:
                #173f35;

        }


        .food-actions button:hover,
        .food-actions a:hover {

            opacity: .8;

        }


        .empty {

            text-align: center;

            padding: 40px 20px;

            color: #777;

        }


        .revenue-card {

            background: white;

            border-radius: 18px;

            padding: 25px;

            box-shadow:
                0 8px 25px
                rgba(0,0,0,.05);

        }


        .revenue-label {

            color: #777;

            font-size: 14px;

            margin-bottom: 8px;

        }


        .revenue-value {

            font-size: 30px;

            font-weight: bold;

            color: #173f35;

        }


        @media (max-width: 900px) {

            .stats {

                grid-template-columns:
                    repeat(2, 1fr);

            }

        }


        @media (max-width: 600px) {

            .navbar {

                padding:
                    16px 5%;

            }

            .navbar-links {

                gap: 10px;

                font-size: 14px;

            }

            .container {

                width: 92%;

            }

            .stats {

                grid-template-columns:
                    1fr;

            }

            .stock-strip {

                flex-direction:
                    column;

                align-items:
                    flex-start;

            }

            .section {

                padding: 18px;

            }

        }

    </style>

</head>


<body>


<nav class="navbar">

    <div class="logo">
        SANTAP+
    </div>


    <div class="navbar-links">

        <a href="dashboard.php">
            Beranda
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>

    </div>

</nav>


<main class="container">


    <!-- =========================
         PESAN
    ========================== -->

    <?php if ($success === "food_closed"): ?>

        <div class="alert success">

            Makanan berhasil ditutup.

        </div>

    <?php elseif ($success === "food_reopened"): ?>

        <div class="alert success">

            Makanan berhasil dibuka kembali.

        </div>

    <?php elseif ($error !== ""): ?>

        <div class="alert error">

            <?= e($error); ?>

        </div>

    <?php endif; ?>


    <!-- =========================
         WELCOME
    ========================== -->

    <div class="welcome">

        <h1>

            Halo,
            <?= e($restaurant["name"]); ?> 👋

        </h1>


        <p>

            Kelola makanan surplus
            dan pantau aktivitas restoran kamu.

        </p>


        <span class="restaurant-status">

            ● Restoran Disetujui

        </span>

    </div>


    <!-- =========================
         STATISTIK
    ========================== -->

    <section class="stats">


        <div class="stat-card">

            <div class="stat-label">
                Total makanan
            </div>

            <div class="stat-value">
                <?= $totalFoods; ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-label">
                Makanan aktif
            </div>

            <div class="stat-value">
                <?= $activeFoods; ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-label">
                Total reservasi
            </div>

            <div class="stat-value">
                <?= $totalReservations; ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-label">
                Porsi terselamatkan
            </div>

            <div class="stat-value">
                <?= $rescuedPortions; ?>
            </div>

        </div>


    </section>


    <!-- =========================
         STOCK
    ========================== -->

    <div class="stock-strip">

        <div>

            <strong>
                <?= $activeStock; ?>
                porsi tersedia
            </strong>

            <br>

            <span>
                Total stok makanan aktif
                yang masih dapat diselamatkan.
            </span>

        </div>


        <div>

            <span>
                Total pendapatan pickup:
            </span>

            <br>

            <strong>
                Rp <?= number_format(
                    $revenue,
                    0,
                    ",",
                    "."
                ); ?>
            </strong>

        </div>

    </div>


    <!-- =========================
         MAKANAN
    ========================== -->

    <section class="section">


        <div class="section-header">

            <h2>
                Makanan Saya
            </h2>


            <a
                href="food_create.php"
                class="btn-add"
            >
                + Tambah Makanan
            </a>

        </div>


        <?php if (empty($foods)): ?>

            <div class="empty">

                Belum ada makanan yang
                ditambahkan.

                <br><br>

                <a href="food_create.php">
                    Tambahkan makanan pertama
                </a>

            </div>

        <?php else: ?>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>
                                Makanan
                            </th>

                            <th>
                                Harga
                            </th>

                            <th>
                                Stok
                            </th>

                            <th>
                                Pickup
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Aksi
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                        <?php foreach (
                            $foods
                            as $food
                        ): ?>


                            <?php

                            $quantity =
                                (int) $food["quantity"];

                            $available =
                                (int) $food["available_quantity"];

                            $used =
                                $quantity - $available;

                            ?>


                            <tr>


                                <!-- MAKANAN -->

                                <td>

                                    <div class="food-name">

                                        <?= e(
                                            $food["name"]
                                        ); ?>

                                    </div>


                                    <div class="food-category">

                                        <?= e(
                                            $food["category_name"]
                                            ?: "Tanpa kategori"
                                        ); ?>

                                    </div>

                                </td>


                                <!-- HARGA -->

                                <td>

                                    <?php if (
                                        $food["method"]
                                        === "free"
                                    ): ?>

                                        <span class="price">
                                            Gratis
                                        </span>

                                    <?php else: ?>

                                        <span class="price">

                                            Rp
                                            <?= number_format(
                                                $food["rescue_price"],
                                                0,
                                                ",",
                                                "."
                                            ); ?>

                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- STOK -->

                                <td>

                                    <span class="stock-number">

                                        <?= $available; ?>

                                        /

                                        <?= $quantity; ?>

                                    </span>

                                    <div class="food-category">

                                        <?= $used; ?>
                                        dipesan

                                    </div>

                                </td>


                                <!-- PICKUP -->

                                <td>

                                    <?= date(
                                        "d M Y",
                                        strtotime(
                                            $food["pickup_end"]
                                        )
                                    ); ?>

                                    <br>

                                    <span class="food-category">

                                        sampai

                                        <?= date(
                                            "H:i",
                                            strtotime(
                                                $food["pickup_end"]
                                            )
                                        ); ?>

                                    </span>

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <span
                                        class="status
                                        <?= e(
                                            foodStatusClass(
                                                $food["status"]
                                            )
                                        ); ?>"
                                    >

                                        <?= e(
                                            foodStatusLabel(
                                                $food["status"]
                                            )
                                        ); ?>

                                    </span>

                                </td>


                                <!-- AKSI -->

                                <td>

                                    <div class="food-actions">


                                        <a
                                            href="food_create.php?edit=<?= $food["id"]; ?>"
                                        >
                                            Edit
                                        </a>


                                        <?php if (
                                            $food["status"]
                                            === "active"
                                        ): ?>


                                            <form
                                                method="POST"
                                                action="food_action.php"
                                                onsubmit="return confirm('Tutup makanan ini?');"
                                            >

                                                <?= csrfField(); ?>


                                                <input
                                                    type="hidden"
                                                    name="food_id"
                                                    value="<?= $food["id"]; ?>"
                                                >


                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="close"
                                                >


                                                <button
                                                    type="submit"
                                                >
                                                    Tutup
                                                </button>

                                            </form>


                                        <?php elseif (
                                            $food["status"]
                                            === "closed"
                                        ): ?>


                                            <form
                                                method="POST"
                                                action="food_action.php"
                                                onsubmit="return confirm('Buka kembali makanan ini?');"
                                            >

                                                <?= csrfField(); ?>


                                                <input
                                                    type="hidden"
                                                    name="food_id"
                                                    value="<?= $food["id"]; ?>"
                                                >


                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="reopen"
                                                >


                                                <button
                                                    type="submit"
                                                >
                                                    Buka Kembali
                                                </button>

                                            </form>


                                        <?php endif; ?>


                                    </div>

                                </td>


                            </tr>


                        <?php endforeach; ?>


                    </tbody>

                </table>

            </div>


        <?php endif; ?>


    </section>


    <!-- =========================
         REVENUE
    ========================== -->

    <section class="revenue-card">

        <div class="revenue-label">

            Pendapatan dari makanan
            yang sudah di-pickup

        </div>


        <div class="revenue-value">

            Rp <?= number_format(
                $revenue,
                0,
                ",",
                "."
            ); ?>

        </div>

    </section>


</main>


</body>

</html>
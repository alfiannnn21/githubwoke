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

    // Makanan terbaru
    $stmt = $pdo->query(
        "SELECT
            foods.*,
            restaurants.name AS restaurant_name
         FROM foods
         INNER JOIN restaurants
            ON foods.restaurant_id = restaurants.id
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Dashboard | SANTAP+</title>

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
            max-width: 1200px;
            margin: 40px auto;
        }

        .welcome {
            margin-bottom: 30px;
        }

        .welcome h1 {
            margin-bottom: 8px;
            color: #173f35;
        }

        .stats {
            display: grid;
            grid-template-columns:
                repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow:
                0 8px 25px rgba(0,0,0,.06);
        }

        .stat-card span {
            color: #777;
            font-size: 14px;
        }

        .stat-card h2 {
            margin: 8px 0 0;
            color: #173f35;
        }

        .section-title {
            margin-bottom: 20px;
            color: #173f35;
        }

        .food-grid {
            display: grid;
            grid-template-columns:
                repeat(3, 1fr);
            gap: 20px;
        }

        .food-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow:
                0 8px 25px rgba(0,0,0,.06);
        }

        .food-image {
            height: 160px;
            background: #dfe8dc;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #58705f;
        }

        .food-content {
            padding: 20px;
        }

        .food-content h3 {
            margin-top: 0;
        }

        .restaurant {
            color: #777;
            font-size: 14px;
        }

        .price {
            margin-top: 12px;
            font-size: 18px;
            font-weight: bold;
            color: #173f35;
        }

        .button {
            display: inline-block;
            margin-top: 15px;
            padding: 11px 16px;
            background: #173f35;
            color: white;
            text-decoration: none;
            border-radius: 9px;
        }

        .empty {
            background: white;
            padding: 30px;
            border-radius: 15px;
            text-align: center;
            color: #777;
        }

        @media (max-width: 800px) {

            .stats {
                grid-template-columns: 1fr;
            }

            .food-grid {
                grid-template-columns: 1fr;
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

        <a href="../index.php">
            Beranda
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>

    </div>

</nav>

<main class="container">

    <section class="welcome">

        <h1>
            Halo, <?= e($userName); ?> 👋
        </h1>

        <p>
            Temukan makanan surplus dan bantu
            mengurangi makanan yang terbuang.
        </p>

    </section>


    <section class="stats">

        <div class="stat-card">

            <span>
                Makanan tersedia
            </span>

            <h2>
                <?= e($activeFoods); ?>
            </h2>

        </div>


        <div class="stat-card">

            <span>
                Reservasi saya
            </span>

            <h2>
                <?= e($totalReservations); ?>
            </h2>

        </div>


        <div class="stat-card">

            <span>
                Porsi terselamatkan
            </span>

            <h2>
                <?= e($rescuedFood); ?>
            </h2>

        </div>

    </section>


    <section>

        <h2 class="section-title">
            Makanan surplus terbaru
        </h2>


        <?php if (count($foods) > 0): ?>

            <div class="food-grid">

                <?php foreach ($foods as $food): ?>

                    <div class="food-card">

                        <div class="food-image">

                            🍱

                        </div>

                        <div class="food-content">

                            <h3>
                                <?= e($food["name"]); ?>
                            </h3>

                            <div class="restaurant">

                                <?= e(
                                    $food["restaurant_name"]
                                ); ?>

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

                                <?php endif; ?>

                            </div>

                            <p>
                                Tersedia:
                                <?= e(
                                    $food[
                                        "available_quantity"
                                    ]
                                ); ?>
                                porsi
                            </p>

                            <a
                                class="button"
                                href="detail.php?id=<?= $food["id"]; ?>"
                            >
                                Lihat makanan
                            </a>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty">

                Belum ada makanan surplus
                yang tersedia saat ini.

            </div>

        <?php endif; ?>

    </section>

</main>

</body>

</html>
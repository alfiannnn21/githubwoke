<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");


/* =========================
   STATISTIK USER
========================= */

$stmt = $pdo->query("
    SELECT

        COUNT(*) AS total_users,

        SUM(role = 'user') AS total_customers,

        SUM(role = 'restaurant') AS total_restaurants_account,

        SUM(role = 'admin') AS total_admins,

        SUM(status = 'active') AS active_accounts,

        SUM(status = 'inactive') AS inactive_accounts

    FROM users
");

$userStats = $stmt->fetch();


/* =========================
   STATISTIK RESTORAN
========================= */

$stmt = $pdo->query("
    SELECT

        COUNT(*) AS total_restaurants,

        SUM(status = 'approved') AS approved_restaurants,

        SUM(status = 'pending') AS pending_restaurants,

        SUM(status = 'rejected') AS rejected_restaurants

    FROM restaurants
");

$restaurantStats = $stmt->fetch();


/* =========================
   STATISTIK MAKANAN
========================= */

$stmt = $pdo->query("
    SELECT

        COUNT(*) AS total_foods,

        SUM(status = 'active') AS active_foods,

        SUM(status = 'sold_out') AS sold_out_foods,

        SUM(status = 'expired') AS expired_foods,

        SUM(status = 'closed') AS closed_foods,

        COALESCE(SUM(quantity), 0) AS total_food_quantity,

        COALESCE(SUM(available_quantity), 0)
        AS available_food_quantity

    FROM foods
");

$foodStats = $stmt->fetch();


/* =========================
   STATISTIK RESERVASI
========================= */

$stmt = $pdo->query("
    SELECT

        COUNT(*) AS total_reservations,

        SUM(status = 'reserved') AS reserved,

        SUM(status = 'picked_up') AS picked_up,

        SUM(status = 'cancelled') AS cancelled,

        SUM(status = 'expired') AS expired,

        COALESCE(SUM(quantity), 0) AS reserved_quantity,

        COALESCE(
            SUM(
                CASE
                    WHEN status = 'picked_up'
                    THEN quantity
                    ELSE 0
                END
            ),
            0
        ) AS rescued_quantity,

        COALESCE(
            SUM(
                CASE
                    WHEN status = 'picked_up'
                    THEN total_price
                    ELSE 0
                END
            ),
            0
        ) AS successful_revenue

    FROM reservations
");

$reservationStats = $stmt->fetch();


/* =========================
   TOTAL TRANSAKSI
========================= */

$stmt = $pdo->query("
    SELECT

        COALESCE(SUM(total_price), 0)
        AS total_transaction_value

    FROM reservations

    WHERE status != 'cancelled'
");

$transactionStats = $stmt->fetch();


/* =========================
   PICKUP SUCCESS RATE
========================= */

$totalCompleted =
    (int) ($reservationStats['picked_up'] ?? 0);

$totalFinished =
    $totalCompleted +
    (int) ($reservationStats['cancelled'] ?? 0) +
    (int) ($reservationStats['expired'] ?? 0);

if ($totalFinished > 0) {

    $pickupSuccessRate =
        ($totalCompleted / $totalFinished) * 100;

} else {

    $pickupSuccessRate = 0;
}


/* =========================
   MAKANAN PALING BANYAK
   DIPESAN
========================= */

$stmt = $pdo->query("
    SELECT

        f.name AS food_name,

        r.name AS restaurant_name,

        SUM(rs.quantity) AS total_ordered

    FROM reservations rs

    JOIN foods f
        ON f.id = rs.food_id

    JOIN restaurants r
        ON r.id = f.restaurant_id

    WHERE rs.status != 'cancelled'

    GROUP BY
        f.id,
        f.name,
        r.id,
        r.name

    ORDER BY total_ordered DESC

    LIMIT 10
");

$topFoods = $stmt->fetchAll();


/* =========================
   RESTORAN PALING AKTIF
========================= */

$stmt = $pdo->query("
    SELECT

        r.name AS restaurant_name,

        COUNT(rs.id) AS total_reservations,

        COALESCE(
            SUM(
                CASE
                    WHEN rs.status = 'picked_up'
                    THEN rs.quantity
                    ELSE 0
                END
            ),
            0
        ) AS rescued_quantity

    FROM restaurants r

    LEFT JOIN foods f
        ON f.restaurant_id = r.id

    LEFT JOIN reservations rs
        ON rs.food_id = f.id

    GROUP BY
        r.id,
        r.name

    ORDER BY total_reservations DESC

    LIMIT 10
");

$topRestaurants = $stmt->fetchAll();


/* =========================
   AKTIVITAS TERBARU
========================= */

$stmt = $pdo->query("
    SELECT

        al.action,

        al.description,

        al.created_at,

        u.name AS user_name

    FROM activity_logs al

    LEFT JOIN users u
        ON u.id = al.user_id

    ORDER BY al.created_at DESC

    LIMIT 10
");

$recentActivities = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <title>
        System Statistics - SANTAP+
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="app-page">

<nav>

    <strong>SANTAP+ Admin</strong>

    <a href="dashboard.php">Dashboard</a>

    <a href="restaurant_approval.php">Persetujuan Restoran</a>

    <a href="restaurants.php">Restoran</a>

    <a href="foods.php">Makanan</a>

    <a href="reservations.php">Reservasi</a>

    <a href="users.php">Users</a>

    <a href="statistics.php" class="active">Statistik</a>

    <a href="activity_logs.php">Log Aktivitas</a>

    <a href="../auth/logout.php">Logout</a>

</nav>

<main>




<h1>
    System Statistics
</h1>


<p>

    <a href="dashboard.php">
        ← Kembali ke Dashboard Admin
    </a>

</p>


<hr>


<h2>
    Statistik Sistem
</h2>


<ul>

    <li>
        Total akun:
        <?= (int) ($userStats['total_users'] ?? 0) ?>
    </li>

    <li>
        Customer:
        <?= (int) ($userStats['total_customers'] ?? 0) ?>
    </li>

    <li>
        Akun restoran:
        <?= (int) ($userStats['total_restaurants_account'] ?? 0) ?>
    </li>

    <li>
        Admin:
        <?= (int) ($userStats['total_admins'] ?? 0) ?>
    </li>

    <li>
        Akun aktif:
        <?= (int) ($userStats['active_accounts'] ?? 0) ?>
    </li>

    <li>
        Akun nonaktif:
        <?= (int) ($userStats['inactive_accounts'] ?? 0) ?>
    </li>

</ul>


<hr>


<h2>
    Statistik Restoran
</h2>


<ul>

    <li>
        Total restoran:
        <?= (int) ($restaurantStats['total_restaurants'] ?? 0) ?>
    </li>

    <li>
        Approved:
        <?= (int) ($restaurantStats['approved_restaurants'] ?? 0) ?>
    </li>

    <li>
        Pending:
        <?= (int) ($restaurantStats['pending_restaurants'] ?? 0) ?>
    </li>

    <li>
        Rejected:
        <?= (int) ($restaurantStats['rejected_restaurants'] ?? 0) ?>
    </li>

</ul>


<hr>


<h2>
    Statistik Makanan
</h2>


<ul>

    <li>
        Total makanan:
        <?= (int) ($foodStats['total_foods'] ?? 0) ?>
    </li>

    <li>
        Makanan aktif:
        <?= (int) ($foodStats['active_foods'] ?? 0) ?>
    </li>

    <li>
        Sold out:
        <?= (int) ($foodStats['sold_out_foods'] ?? 0) ?>
    </li>

    <li>
        Expired:
        <?= (int) ($foodStats['expired_foods'] ?? 0) ?>
    </li>

    <li>
        Closed:
        <?= (int) ($foodStats['closed_foods'] ?? 0) ?>
    </li>

    <li>
        Total porsi terdaftar:
        <?= (int) ($foodStats['total_food_quantity'] ?? 0) ?>
    </li>

    <li>
        Stok tersedia:
        <?= (int) ($foodStats['available_food_quantity'] ?? 0) ?>
    </li>

</ul>


<hr>


<h2>
    Statistik Reservasi
</h2>


<ul>

    <li>
        Total reservasi:
        <?= (int) ($reservationStats['total_reservations'] ?? 0) ?>
    </li>

    <li>
        Sedang reserved:
        <?= (int) ($reservationStats['reserved'] ?? 0) ?>
    </li>

    <li>
        Berhasil pickup:
        <?= (int) ($reservationStats['picked_up'] ?? 0) ?>
    </li>

    <li>
        Cancelled:
        <?= (int) ($reservationStats['cancelled'] ?? 0) ?>
    </li>

    <li>
        Expired:
        <?= (int) ($reservationStats['expired'] ?? 0) ?>
    </li>

    <li>
        Porsi berhasil diselamatkan:
        <?= (int) ($reservationStats['rescued_quantity'] ?? 0) ?>
    </li>

    <li>
        Pendapatan pickup berhasil:

        Rp
        <?= number_format(
            (float) (
                $reservationStats['successful_revenue']
                ?? 0
            ),
            0,
            ',',
            '.'
        ) ?>

    </li>

    <li>
        Nilai transaksi:

        Rp
        <?= number_format(
            (float) (
                $transactionStats['total_transaction_value']
                ?? 0
            ),
            0,
            ',',
            '.'
        ) ?>

    </li>

    <li>
        Pickup success rate:

        <?= number_format(
            $pickupSuccessRate,
            2,
            ',',
            '.'
        ) ?>%

    </li>

</ul>


<hr>


<h2>
    10 Makanan Paling Banyak Dipesan
</h2>


<?php if (!$topFoods): ?>

    <p>
        Belum ada data.
    </p>

<?php else: ?>

<table
    border="1"
    cellpadding="8"
    cellspacing="0"
>

    <thead>

        <tr>

            <th>
                Makanan
            </th>

            <th>
                Restoran
            </th>

            <th>
                Jumlah Dipesan
            </th>

        </tr>

    </thead>

    <tbody>

    <?php foreach ($topFoods as $food): ?>

        <tr>

            <td>
                <?= e($food['food_name']) ?>
            </td>

            <td>
                <?= e($food['restaurant_name']) ?>
            </td>

            <td>
                <?= (int) $food['total_ordered'] ?>
                porsi
            </td>

        </tr>

    <?php endforeach; ?>

    </tbody>

</table>

<?php endif; ?>


<hr>


<h2>
    10 Restoran Paling Aktif
</h2>


<?php if (!$topRestaurants): ?>

    <p>
        Belum ada data.
    </p>

<?php else: ?>

<table
    border="1"
    cellpadding="8"
    cellspacing="0"
>

    <thead>

        <tr>

            <th>
                Restoran
            </th>

            <th>
                Total Reservasi
            </th>

            <th>
                Porsi Diselamatkan
            </th>

        </tr>

    </thead>

    <tbody>

    <?php foreach (
        $topRestaurants as $restaurant
    ): ?>

        <tr>

            <td>
                <?= e(
                    $restaurant['restaurant_name']
                ) ?>
            </td>

            <td>
                <?= (int) (
                    $restaurant['total_reservations']
                ) ?>
            </td>

            <td>
                <?= (int) (
                    $restaurant['rescued_quantity']
                ) ?>
            </td>

        </tr>

    <?php endforeach; ?>

    </tbody>

</table>

<?php endif; ?>


<hr>


<h2>
    Aktivitas Sistem Terbaru
</h2>


<?php if (!$recentActivities): ?>

    <p>
        Belum ada aktivitas.
    </p>

<?php else: ?>

<table
    border="1"
    cellpadding="8"
    cellspacing="0"
>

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
        $recentActivities as $activity
    ): ?>

        <tr>

            <td>
                <?= e(
                    $activity['created_at']
                ) ?>
            </td>

            <td>
                <?= e(
                    $activity['user_name']
                    ?? 'System'
                ) ?>
            </td>

            <td>
                <?= e(
                    $activity['action']
                ) ?>
            </td>

            <td>
                <?= e(
                    $activity['description']
                ) ?>
            </td>

        </tr>

    <?php endforeach; ?>

    </tbody>

</table>

<?php endif; ?>


</main>

</body>

</html>
<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

/* =========================
   STATISTIK RESERVASI
========================= */

$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'reserved') AS reserved,
        SUM(status = 'picked_up') AS picked_up,
        SUM(status = 'cancelled') AS cancelled,
        SUM(status = 'expired') AS expired,
        COALESCE(SUM(total_price), 0) AS revenue
    FROM reservations
");

$stats = $stmt->fetch();


/* =========================
   QUERY RESERVASI
========================= */

$sql = "
    SELECT
        rs.id,
        rs.quantity,
        rs.total_price,
        rs.pickup_code,
        rs.status,
        rs.reserved_at,
        rs.expires_at,
        rs.picked_up_at,

        u.name AS user_name,
        u.email AS user_email,

        f.name AS food_name,

        r.name AS restaurant_name

    FROM reservations rs

    JOIN users u
        ON u.id = rs.user_id

    JOIN foods f
        ON f.id = rs.food_id

    JOIN restaurants r
        ON r.id = f.restaurant_id

    WHERE 1=1
";

$params = [];


/* =========================
   SEARCH
========================= */

if ($search !== '') {

    $sql .= "
        AND (
            u.name LIKE ?
            OR u.email LIKE ?
            OR f.name LIKE ?
            OR r.name LIKE ?
            OR rs.pickup_code LIKE ?
        )
    ";

    $keyword = "%$search%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}


/* =========================
   FILTER STATUS
========================= */

if (
    in_array(
        $status,
        [
            'reserved',
            'picked_up',
            'cancelled',
            'expired'
        ]
    )
) {

    $sql .= " AND rs.status = ?";

    $params[] = $status;
}


$sql .= "
    ORDER BY rs.reserved_at DESC
";


$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$reservations = $stmt->fetchAll();


/* =========================
   HELPER STATUS
========================= */

function reservationStatus($status)
{
    switch ($status) {

        case 'reserved':
            return 'RESERVED';

        case 'picked_up':
            return 'PICKED UP';

        case 'cancelled':
            return 'CANCELLED';

        case 'expired':
            return 'EXPIRED';

        default:
            return strtoupper($status);
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <title>Reservation Management - SANTAP+</title>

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

    <a href="reservations.php" class="active">Reservasi</a>

    <a href="users.php">Users</a>

    <a href="statistics.php">Statistik</a>

    <a href="activity_logs.php">Log Aktivitas</a>

    <a href="../auth/logout.php">Logout</a>

</nav>

<main>




<h1>Reservation Management</h1>


<p>

    <a href="dashboard.php">
        ← Kembali ke Dashboard Admin
    </a>

</p>


<hr>


<h2>Statistik Reservasi</h2>


<ul>

    <li>
        Total Reservasi:
        <?= (int) ($stats['total'] ?? 0) ?>
    </li>

    <li>
        Reserved:
        <?= (int) ($stats['reserved'] ?? 0) ?>
    </li>

    <li>
        Picked Up:
        <?= (int) ($stats['picked_up'] ?? 0) ?>
    </li>

    <li>
        Cancelled:
        <?= (int) ($stats['cancelled'] ?? 0) ?>
    </li>

    <li>
        Expired:
        <?= (int) ($stats['expired'] ?? 0) ?>
    </li>

    <li>
        Total Nilai Transaksi:

        Rp
        <?= number_format(
            (float) ($stats['revenue'] ?? 0),
            0,
            ',',
            '.'
        ) ?>

    </li>

</ul>


<hr>


<h2>Filter Reservasi</h2>


<form method="GET">


    <label>

        Cari:

        <input
            type="text"
            name="search"
            value="<?= e($search) ?>"
            placeholder="User / email / makanan / restoran / pickup code"
        >

    </label>


    <br><br>


    <label>

        Status:

        <select name="status">

            <option value="">
                Semua
            </option>

            <option
                value="reserved"
                <?= $status === 'reserved' ? 'selected' : '' ?>
            >
                Reserved
            </option>

            <option
                value="picked_up"
                <?= $status === 'picked_up' ? 'selected' : '' ?>
            >
                Picked Up
            </option>

            <option
                value="cancelled"
                <?= $status === 'cancelled' ? 'selected' : '' ?>
            >
                Cancelled
            </option>

            <option
                value="expired"
                <?= $status === 'expired' ? 'selected' : '' ?>
            >
                Expired
            </option>

        </select>

    </label>


    <br><br>


    <button type="submit">
        Terapkan
    </button>


    <a href="reservations.php">
        Reset
    </a>


</form>


<hr>


<h2>Daftar Reservasi</h2>


<?php if (!$reservations): ?>

    <p>
        Tidak ada reservasi yang ditemukan.
    </p>

<?php else: ?>


<table
    border="1"
    cellpadding="8"
    cellspacing="0"
>


    <thead>

        <tr>

            <th>ID</th>

            <th>User</th>

            <th>Makanan</th>

            <th>Restoran</th>

            <th>Jumlah</th>

            <th>Total</th>

            <th>Pickup Code</th>

            <th>Status</th>

            <th>Reservasi</th>

            <th>Pickup</th>

        </tr>

    </thead>


    <tbody>


    <?php foreach ($reservations as $reservation): ?>


        <tr>


            <td>
                <?= (int) $reservation['id'] ?>
            </td>


            <td>

                <strong>
                    <?= e($reservation['user_name']) ?>
                </strong>

                <br>

                <?= e($reservation['user_email']) ?>

            </td>


            <td>
                <?= e($reservation['food_name']) ?>
            </td>


            <td>
                <?= e($reservation['restaurant_name']) ?>
            </td>


            <td>
                <?= (int) $reservation['quantity'] ?>
            </td>


            <td>

                Rp
                <?= number_format(
                    (float) $reservation['total_price'],
                    0,
                    ',',
                    '.'
                ) ?>

            </td>


            <td>
                <?= e($reservation['pickup_code']) ?>
            </td>


            <td>

                <?= e(
                    reservationStatus(
                        $reservation['status']
                    )
                ) ?>

            </td>


            <td>

                <?= e(
                    $reservation['reserved_at']
                ) ?>

            </td>


            <td>

                <?php if (
                    $reservation['picked_up_at']
                ): ?>

                    <?= e(
                        $reservation['picked_up_at']
                    ) ?>

                <?php else: ?>

                    -

                <?php endif; ?>

            </td>


        </tr>


    <?php endforeach; ?>


    </tbody>


</table>


<?php endif; ?>


</main>

</body>

</html>
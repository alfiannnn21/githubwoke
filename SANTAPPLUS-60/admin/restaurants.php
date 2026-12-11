<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$success = $_GET['success'] ?? '';
$error   = $_GET['error'] ?? '';

/* =========================
   PROSES AKSI
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($restaurantId <= 0) {
        header("Location: restaurants.php?error=ID restoran tidak valid");
        exit;
    }

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT r.*, u.name AS owner_name, u.email AS owner_email
            FROM restaurants r
            JOIN users u ON u.id = r.user_id
            WHERE r.id = ?
            FOR UPDATE
        ");

        $stmt->execute([$restaurantId]);
        $restaurant = $stmt->fetch();

        if (!$restaurant) {
            throw new Exception("Restoran tidak ditemukan.");
        }

        if ($action === 'approve') {

            if ($restaurant['status'] === 'approved') {
                throw new Exception("Restoran sudah disetujui.");
            }

            $stmt = $pdo->prepare("
                UPDATE restaurants
                SET status = 'approved'
                WHERE id = ?
            ");

            $stmt->execute([$restaurantId]);

            $stmt = $pdo->prepare("
                INSERT INTO notifications
                (user_id, type, title, message, link)
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $restaurant['user_id'],
                'restaurant_approved',
                'Restoran Disetujui',
                'Restoran Anda telah disetujui oleh admin dan sekarang dapat digunakan.',
                '../restaurant/dashboard.php'
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'approve_restaurant',
                'Menyetujui restoran: ' . $restaurant['name']
            ]);

            $pdo->commit();

            header("Location: restaurants.php?success=Restoran berhasil disetujui");
            exit;
        }

        if ($action === 'reject') {

            if ($restaurant['status'] === 'rejected') {
                throw new Exception("Restoran sudah ditolak.");
            }

            $stmt = $pdo->prepare("
                UPDATE restaurants
                SET status = 'rejected'
                WHERE id = ?
            ");

            $stmt->execute([$restaurantId]);

            $stmt = $pdo->prepare("
                INSERT INTO notifications
                (user_id, type, title, message, link)
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $restaurant['user_id'],
                'restaurant_rejected',
                'Restoran Ditolak',
                'Pengajuan restoran Anda ditolak oleh admin.',
                '../restaurant/profile.php'
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'reject_restaurant',
                'Menolak restoran: ' . $restaurant['name']
            ]);

            $pdo->commit();

            header("Location: restaurants.php?success=Restoran berhasil ditolak");
            exit;
        }

        if ($action === 'deactivate') {

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'inactive'
                WHERE id = ?
            ");

            $stmt->execute([
                $restaurant['user_id']
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'deactivate_restaurant',
                'Menonaktifkan akun restoran: ' . $restaurant['name']
            ]);

            $pdo->commit();

            header("Location: restaurants.php?success=Akun restoran berhasil dinonaktifkan");
            exit;
        }

        if ($action === 'activate') {

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'active'
                WHERE id = ?
            ");

            $stmt->execute([
                $restaurant['user_id']
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'activate_restaurant',
                'Mengaktifkan akun restoran: ' . $restaurant['name']
            ]);

            $pdo->commit();

            header("Location: restaurants.php?success=Akun restoran berhasil diaktifkan");
            exit;
        }

        throw new Exception("Aksi tidak dikenali.");

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        header("Location: restaurants.php?error=" . urlencode($e->getMessage()));
        exit;
    }
}


/* =========================
   FILTER
========================= */

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';


/* =========================
   STATISTIK
========================= */

$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'approved') AS approved,
        SUM(status = 'rejected') AS rejected
    FROM restaurants
");

$stats = $stmt->fetch();


/* =========================
   QUERY RESTORAN
========================= */

$sql = "
    SELECT
        r.*,
        u.name AS owner_name,
        u.email AS owner_email,
        u.status AS account_status
    FROM restaurants r
    JOIN users u ON u.id = r.user_id
    WHERE 1=1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            r.name LIKE ?
            OR r.address LIKE ?
            OR u.name LIKE ?
            OR u.email LIKE ?
        )
    ";

    $keyword = "%$search%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

if (in_array($status, ['pending', 'approved', 'rejected'])) {

    $sql .= " AND r.status = ?";
    $params[] = $status;
}

$sql .= " ORDER BY r.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$restaurants = $stmt->fetchAll();


/* =========================
   HELPER STATUS
========================= */

function restaurantStatus($status)
{
    switch ($status) {

        case 'approved':
            return 'APPROVED';

        case 'rejected':
            return 'REJECTED';

        case 'pending':
            return 'PENDING';

        default:
            return strtoupper($status);
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <title>Restaurant Management - SANTAP+</title>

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

    <a href="restaurants.php" class="active">Restoran</a>

    <a href="foods.php">Makanan</a>

    <a href="reservations.php">Reservasi</a>

    <a href="users.php">Users</a>

    <a href="statistics.php">Statistik</a>

    <a href="activity_logs.php">Log Aktivitas</a>

    <a href="../auth/logout.php">Logout</a>

</nav>

<main>



<h1>Restaurant Management</h1>

<p>
    <a href="dashboard.php">← Kembali ke Dashboard Admin</a>
</p>


<?php if ($success): ?>

    <p>
        <?= e($success) ?>
    </p>

<?php endif; ?>


<?php if ($error): ?>

    <p>
        <?= e($error) ?>
    </p>

<?php endif; ?>


<hr>


<h2>Statistik Restoran</h2>

<ul>

    <li>
        Total:
        <?= (int) ($stats['total'] ?? 0) ?>
    </li>

    <li>
        Pending:
        <?= (int) ($stats['pending'] ?? 0) ?>
    </li>

    <li>
        Approved:
        <?= (int) ($stats['approved'] ?? 0) ?>
    </li>

    <li>
        Rejected:
        <?= (int) ($stats['rejected'] ?? 0) ?>
    </li>

</ul>


<hr>


<h2>Filter Restoran</h2>

<form method="GET">

    <label>
        Cari:
        <input
            type="text"
            name="search"
            value="<?= e($search) ?>"
            placeholder="Nama restoran, pemilik, email, alamat"
        >
    </label>

    <br><br>

    <label>
        Status:

        <select name="status">

            <option value="">Semua</option>

            <option
                value="pending"
                <?= $status === 'pending' ? 'selected' : '' ?>
            >
                Pending
            </option>

            <option
                value="approved"
                <?= $status === 'approved' ? 'selected' : '' ?>
            >
                Approved
            </option>

            <option
                value="rejected"
                <?= $status === 'rejected' ? 'selected' : '' ?>
            >
                Rejected
            </option>

        </select>

    </label>

    <button type="submit">
        Terapkan
    </button>

    <a href="restaurants.php">
        Reset
    </a>

</form>


<hr>


<h2>Daftar Restoran</h2>

<?php if (!$restaurants): ?>

    <p>
        Tidak ada restoran yang ditemukan.
    </p>

<?php else: ?>

<table border="1" cellpadding="8" cellspacing="0">

    <thead>

        <tr>

            <th>ID</th>
            <th>Restoran</th>
            <th>Pemilik</th>
            <th>Email</th>
            <th>Alamat</th>
            <th>Status Restoran</th>
            <th>Status Akun</th>
            <th>Dibuat</th>
            <th>Aksi</th>

        </tr>

    </thead>

    <tbody>

    <?php foreach ($restaurants as $restaurant): ?>

        <tr>

            <td>
                <?= (int) $restaurant['id'] ?>
            </td>

            <td>
                <?= e($restaurant['name']) ?>
            </td>

            <td>
                <?= e($restaurant['owner_name']) ?>
            </td>

            <td>
                <?= e($restaurant['owner_email']) ?>
            </td>

            <td>
                <?= e($restaurant['address']) ?>
            </td>

            <td>
                <?= e(restaurantStatus($restaurant['status'])) ?>
            </td>

            <td>
                <?= e(strtoupper($restaurant['account_status'])) ?>
            </td>

            <td>
                <?= e($restaurant['created_at']) ?>
            </td>

            <td>

                <?php if ($restaurant['status'] !== 'approved'): ?>

                    <form method="POST" style="display:inline;">

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="restaurant_id"
                            value="<?= (int) $restaurant['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="approve"
                        >

                        <button type="submit">
                            Approve
                        </button>

                    </form>

                <?php endif; ?>


                <?php if ($restaurant['status'] !== 'rejected'): ?>

                    <form method="POST" style="display:inline;">

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="restaurant_id"
                            value="<?= (int) $restaurant['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="reject"
                        >

                        <button type="submit">
                            Reject
                        </button>

                    </form>

                <?php endif; ?>


                <?php if ($restaurant['account_status'] === 'active'): ?>

                    <form method="POST" style="display:inline;">

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="restaurant_id"
                            value="<?= (int) $restaurant['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="deactivate"
                        >

                        <button type="submit">
                            Nonaktifkan
                        </button>

                    </form>

                <?php else: ?>

                    <form method="POST" style="display:inline;">

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="restaurant_id"
                            value="<?= (int) $restaurant['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="activate"
                        >

                        <button type="submit">
                            Aktifkan
                        </button>

                    </form>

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
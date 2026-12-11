<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

/* =========================
   PROSES AKSI
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();

    $foodId = (int) ($_POST['food_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($foodId <= 0) {
        header("Location: foods.php?error=ID makanan tidak valid");
        exit;
    }

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT
                f.*,
                r.name AS restaurant_name,
                r.status AS restaurant_status
            FROM foods f
            JOIN restaurants r ON r.id = f.restaurant_id
            WHERE f.id = ?
            FOR UPDATE
        ");

        $stmt->execute([$foodId]);

        $food = $stmt->fetch();

        if (!$food) {
            throw new Exception("Makanan tidak ditemukan.");
        }


        /* =========================
           TUTUP MAKANAN
        ========================= */

        if ($action === 'close') {

            if ($food['status'] === 'closed') {
                throw new Exception("Makanan sudah ditutup.");
            }

            if ($food['status'] === 'expired') {
                throw new Exception("Makanan sudah expired.");
            }

            $stmt = $pdo->prepare("
                UPDATE foods
                SET status = 'closed'
                WHERE id = ?
            ");

            $stmt->execute([$foodId]);


            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'admin_close_food',
                'Menutup makanan: ' . $food['name']
            ]);

            $pdo->commit();

            header(
                "Location: foods.php?success=" .
                urlencode("Makanan berhasil ditutup.")
            );

            exit;
        }


        /* =========================
           BUKA KEMBALI
        ========================= */

        if ($action === 'reopen') {

            if ($food['status'] === 'active') {
                throw new Exception("Makanan masih aktif.");
            }

            if ($food['status'] === 'expired') {
                throw new Exception("Makanan sudah expired dan tidak dapat dibuka kembali.");
            }

            if ((int) $food['available_quantity'] <= 0) {
                throw new Exception("Stok makanan sudah habis.");
            }

            if (strtotime($food['pickup_end']) <= time()) {
                throw new Exception("Waktu pickup sudah berakhir.");
            }

            $stmt = $pdo->prepare("
                UPDATE foods
                SET status = 'active'
                WHERE id = ?
            ");

            $stmt->execute([$foodId]);


            $stmt = $pdo->prepare("
                INSERT INTO activity_logs
                (user_id, action, description)
                VALUES (?, ?, ?)
            ");

            $stmt->execute([
                $_SESSION['user']['id'],
                'admin_reopen_food',
                'Membuka kembali makanan: ' . $food['name']
            ]);

            $pdo->commit();

            header(
                "Location: foods.php?success=" .
                urlencode("Makanan berhasil dibuka kembali.")
            );

            exit;
        }


        throw new Exception("Aksi tidak dikenali.");

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        header(
            "Location: foods.php?error=" .
            urlencode($e->getMessage())
        );

        exit;
    }
}


/* =========================
   FILTER
========================= */

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$method = $_GET['method'] ?? '';


/* =========================
   STATISTIK
========================= */

$stmt = $pdo->query("
    SELECT

        COUNT(*) AS total,

        SUM(status = 'active') AS active,

        SUM(status = 'sold_out') AS sold_out,

        SUM(status = 'expired') AS expired,

        SUM(status = 'closed') AS closed,

        COALESCE(SUM(available_quantity), 0)
        AS available_stock

    FROM foods
");

$stats = $stmt->fetch();


/* =========================
   QUERY MAKANAN
========================= */

$sql = "
    SELECT

        f.*,

        r.name AS restaurant_name,

        r.status AS restaurant_status,

        c.name AS category_name

    FROM foods f

    JOIN restaurants r
        ON r.id = f.restaurant_id

    LEFT JOIN categories c
        ON c.id = f.category_id

    WHERE 1=1
";

$params = [];


/* SEARCH */

if ($search !== '') {

    $sql .= "
        AND (
            f.name LIKE ?
            OR f.description LIKE ?
            OR r.name LIKE ?
            OR c.name LIKE ?
        )
    ";

    $keyword = "%$search%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}


/* STATUS */

if (
    in_array(
        $status,
        ['active', 'sold_out', 'expired', 'closed']
    )
) {

    $sql .= " AND f.status = ?";

    $params[] = $status;
}


/* METHOD */

if (
    in_array(
        $method,
        ['free', 'paid']
    )
) {

    $sql .= " AND f.method = ?";

    $params[] = $method;
}


$sql .= "
    ORDER BY f.created_at DESC
";


$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$foods = $stmt->fetchAll();


/* =========================
   HELPER
========================= */

function foodStatus($status)
{
    switch ($status) {

        case 'active':
            return 'ACTIVE';

        case 'sold_out':
            return 'SOLD OUT';

        case 'expired':
            return 'EXPIRED';

        case 'closed':
            return 'CLOSED';

        default:
            return strtoupper($status);
    }
}


function foodMethod($method)
{
    return $method === 'free'
        ? 'GRATIS'
        : 'BERBAYAR';
}

$base = "../";
$pageTitle = "Food Management";
include "../partials/header.php";
?>
<main class="container">


<h1>Food Management</h1>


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


<h2>Statistik Makanan</h2>


<ul>

    <li>
        Total makanan:
        <?= (int) ($stats['total'] ?? 0) ?>
    </li>

    <li>
        Aktif:
        <?= (int) ($stats['active'] ?? 0) ?>
    </li>

    <li>
        Sold Out:
        <?= (int) ($stats['sold_out'] ?? 0) ?>
    </li>

    <li>
        Expired:
        <?= (int) ($stats['expired'] ?? 0) ?>
    </li>

    <li>
        Closed:
        <?= (int) ($stats['closed'] ?? 0) ?>
    </li>

    <li>
        Stok tersedia:
        <?= (int) ($stats['available_stock'] ?? 0) ?>
    </li>

</ul>


<hr>


<h2>Filter Makanan</h2>


<form method="GET">


    <label>

        Cari:

        <input
            type="text"
            name="search"
            value="<?= e($search) ?>"
            placeholder="Nama makanan / restoran / kategori"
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
                value="active"
                <?= $status === 'active' ? 'selected' : '' ?>
            >
                Active
            </option>

            <option
                value="sold_out"
                <?= $status === 'sold_out' ? 'selected' : '' ?>
            >
                Sold Out
            </option>

            <option
                value="expired"
                <?= $status === 'expired' ? 'selected' : '' ?>
            >
                Expired
            </option>

            <option
                value="closed"
                <?= $status === 'closed' ? 'selected' : '' ?>
            >
                Closed
            </option>

        </select>

    </label>


    <br><br>


    <label>

        Metode:

        <select name="method">

            <option value="">
                Semua
            </option>

            <option
                value="free"
                <?= $method === 'free' ? 'selected' : '' ?>
            >
                Gratis
            </option>

            <option
                value="paid"
                <?= $method === 'paid' ? 'selected' : '' ?>
            >
                Berbayar
            </option>

        </select>

    </label>


    <br><br>


    <button type="submit">
        Terapkan
    </button>


    <a href="foods.php">
        Reset
    </a>


</form>


<hr>


<h2>Daftar Makanan</h2>


<?php if (!$foods): ?>

    <p>
        Tidak ada makanan yang ditemukan.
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

            <th>Makanan</th>

            <th>Restoran</th>

            <th>Kategori</th>

            <th>Harga Asli</th>

            <th>Harga Rescue</th>

            <th>Metode</th>

            <th>Stok</th>

            <th>Pickup</th>

            <th>Status</th>

            <th>Aksi</th>

        </tr>

    </thead>


    <tbody>


    <?php foreach ($foods as $food): ?>


        <tr>


            <td>
                <?= (int) $food['id'] ?>
            </td>


            <td>

                <strong>
                    <?= e($food['name']) ?>
                </strong>

                <br>

                <?= e($food['description']) ?>

            </td>


            <td>
                <?= e($food['restaurant_name']) ?>
            </td>


            <td>
                <?= e($food['category_name'] ?? '-') ?>
            </td>


            <td>

                Rp
                <?= number_format(
                    (float) $food['original_price'],
                    0,
                    ',',
                    '.'
                ) ?>

            </td>


            <td>

                Rp
                <?= number_format(
                    (float) $food['rescue_price'],
                    0,
                    ',',
                    '.'
                ) ?>

            </td>


            <td>
                <?= e(foodMethod($food['method'])) ?>
            </td>


            <td>

                <?= (int) $food['available_quantity'] ?>

                /
                <?= (int) $food['quantity'] ?>

            </td>


            <td>

                <?= e($food['pickup_start']) ?>

                <br>

                sampai

                <br>

                <?= e($food['pickup_end']) ?>

            </td>


            <td>

                <?= e(
                    foodStatus(
                        $food['status']
                    )
                ) ?>

            </td>


            <td>


                <?php if (
                    $food['status'] !== 'closed' &&
                    $food['status'] !== 'expired' &&
                    $food['status'] !== 'sold_out'
                ): ?>


                    <form
                        method="POST"
                        style="display:inline;"
                    >

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="food_id"
                            value="<?= (int) $food['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="close"
                        >

                        <button type="submit">
                            Tutup
                        </button>

                    </form>


                <?php elseif (
                    $food['status'] === 'closed'
                ): ?>


                    <form
                        method="POST"
                        style="display:inline;"
                    >

                        <?= csrfField() ?>

                        <input
                            type="hidden"
                            name="food_id"
                            value="<?= (int) $food['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="action"
                            value="reopen"
                        >

                        <button type="submit">
                            Buka Kembali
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

<?php include "../partials/footer.php"; ?>

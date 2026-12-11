<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");


/* =========================
   FILTER
========================= */

$search = trim($_GET['search'] ?? '');
$action = trim($_GET['action'] ?? '');


/* =========================
   QUERY LOG
========================= */

$sql = "
    SELECT

        al.id,

        al.user_id,

        al.action,

        al.description,

        al.created_at,

        u.name AS user_name,

        u.email AS user_email,

        u.role AS user_role

    FROM activity_logs al

    LEFT JOIN users u
        ON u.id = al.user_id

    WHERE 1=1
";

$params = [];


/* =========================
   SEARCH
========================= */

if ($search !== '') {

    $sql .= "
        AND (
            al.action LIKE ?
            OR al.description LIKE ?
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


/* =========================
   FILTER ACTION
========================= */

if ($action !== '') {

    $sql .= "
        AND al.action = ?
    ";

    $params[] = $action;
}


$sql .= "
    ORDER BY al.created_at DESC
";


$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$logs = $stmt->fetchAll();


/* =========================
   DAFTAR ACTION
========================= */

$stmt = $pdo->query("
    SELECT DISTINCT action

    FROM activity_logs

    WHERE action IS NOT NULL
    AND action != ''

    ORDER BY action ASC
");

$actions = $stmt->fetchAll();


/* =========================
   STATISTIK
========================= */

$stmt = $pdo->query("
    SELECT
        COUNT(*) AS total_logs
    FROM activity_logs
");

$logStats = $stmt->fetch();


$base = "../";
$pageTitle = "Activity Logs";
include "../partials/header.php";
?>
<main class="container">


<h1>
    Activity Logs
</h1>


<hr>


<h2>
    Statistik
</h2>


<p>

    Total aktivitas:

    <strong>
        <?= (int) (
            $logStats['total_logs'] ?? 0
        ) ?>
    </strong>

</p>


<hr>


<h2>
    Filter Aktivitas
</h2>


<form method="GET">


    <label>

        Cari:

        <input
            type="text"
            name="search"
            value="<?= e($search) ?>"
            placeholder="Nama / email / action / deskripsi"
        >

    </label>


    <br><br>


    <label>

        Action:

        <select name="action">

            <option value="">
                Semua aktivitas
            </option>


            <?php foreach ($actions as $item): ?>

                <option
                    value="<?= e($item['action']) ?>"
                    <?= $action === $item['action']
                        ? 'selected'
                        : '' ?>
                >

                    <?= e($item['action']) ?>

                </option>

            <?php endforeach; ?>


        </select>

    </label>


    <br><br>


    <button type="submit">
        Terapkan
    </button>


    <a href="activity_logs.php">
        Reset
    </a>


</form>


<hr>


<h2>
    Riwayat Aktivitas
</h2>


<?php if (!$logs): ?>

    <p>
        Belum ada aktivitas yang ditemukan.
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
                ID
            </th>

            <th>
                Waktu
            </th>

            <th>
                User
            </th>

            <th>
                Role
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


    <?php foreach ($logs as $log): ?>


        <tr>


            <td>
                <?= (int) $log['id'] ?>
            </td>


            <td>
                <?= e(
                    $log['created_at']
                ) ?>
            </td>


            <td>

                <?php if ($log['user_name']): ?>

                    <strong>
                        <?= e(
                            $log['user_name']
                        ) ?>
                    </strong>

                    <br>

                    <?= e(
                        $log['user_email']
                    ) ?>

                <?php else: ?>

                    System

                <?php endif; ?>

            </td>


            <td>

                <?= e(
                    strtoupper(
                        $log['user_role']
                        ?? 'SYSTEM'
                    )
                ) ?>

            </td>


            <td>

                <strong>
                    <?= e(
                        $log['action']
                    ) ?>
                </strong>

            </td>


            <td>

                <?= e(
                    $log['description']
                ) ?>

            </td>


        </tr>


    <?php endforeach; ?>


    </tbody>


</table>


<?php endif; ?>
</main>

<?php include "../partials/footer.php"; ?>

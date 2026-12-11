<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");


// =========================
// FILTER
// =========================

$search = trim($_GET["search"] ?? "");
$roleFilter = $_GET["role"] ?? "";
$statusFilter = $_GET["status"] ?? "";

$allowedRoles = [
    "user",
    "restaurant",
    "admin"
];

$allowedStatuses = [
    "active",
    "inactive"
];

if (
    $roleFilter !== "" &&
    !in_array($roleFilter, $allowedRoles, true)
) {
    $roleFilter = "";
}

if (
    $statusFilter !== "" &&
    !in_array($statusFilter, $allowedStatuses, true)
) {
    $statusFilter = "";
}


// =========================
// AKSI AKTIF / NONAKTIF
// =========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $userId = (int) ($_POST["user_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if (
        $userId <= 0 ||
        !in_array(
            $action,
            ["activate", "deactivate"],
            true
        )
    ) {
        header(
            "Location: users.php?error=" .
            urlencode("Aksi tidak valid.")
        );
        exit;
    }


    // Admin tidak boleh menonaktifkan
    // dirinya sendiri
    if (
        $userId ===
        (int) $_SESSION["user"]["id"]
    ) {
        header(
            "Location: users.php?error=" .
            urlencode(
                "Akun admin yang sedang digunakan tidak dapat diubah."
            )
        );
        exit;
    }


    try {

        $pdo->beginTransaction();


        // Lock user
        $stmt = $pdo->prepare(
            "SELECT *
             FROM users
             WHERE id = ?
             FOR UPDATE"
        );

        $stmt->execute([
            $userId
        ]);

        $targetUser = $stmt->fetch();


        if (!$targetUser) {

            throw new Exception(
                "User tidak ditemukan."
            );
        }


        $newStatus =
            $action === "activate"
                ? "active"
                : "inactive";


        // Kalau statusnya sudah sama
        if (
            $targetUser["status"] ===
            $newStatus
        ) {

            throw new Exception(
                "Status user sudah " .
                $newStatus .
                "."
            );
        }


        // Update status
        $stmt = $pdo->prepare(
            "UPDATE users
             SET status = ?
             WHERE id = ?"
        );

        $stmt->execute([
            $newStatus,
            $userId
        ]);


        // Activity log
        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
            (
                user_id,
                action,
                description
            )
            VALUES (?, ?, ?)"
        );

        $actionName =
            $action === "activate"
                ? "user_activated"
                : "user_deactivated";

        $description =
            "Admin mengubah status user " .
            $targetUser["name"] .
            " menjadi " .
            $newStatus .
            ".";


        $stmt->execute([
            $_SESSION["user"]["id"],
            $actionName,
            $description
        ]);


        $pdo->commit();


        header(
            "Location: users.php?success=" .
            urlencode(
                "Status user berhasil diperbarui."
            )
        );

        exit;


    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }


        header(
            "Location: users.php?error=" .
            urlencode(
                $e->getMessage()
            )
        );

        exit;
    }
}


// =========================
// PESAN
// =========================

$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";


// =========================
// STATISTIK USER
// =========================

$stmt = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(role = 'user') AS total_users,
        SUM(role = 'restaurant') AS total_restaurants,
        SUM(role = 'admin') AS total_admins,
        SUM(status = 'active') AS total_active,
        SUM(status = 'inactive') AS total_inactive
     FROM users"
);

$userStats = $stmt->fetch();


// =========================
// PAGINATION
// =========================

$perPage = 10;

$page = max(
    1,
    (int) ($_GET["page"] ?? 1)
);


// =========================
// WHERE
// =========================

$where = [];
$params = [];


if ($search !== "") {

    $where[] = "
        (
            name LIKE ?
            OR email LIKE ?
        )
    ";

    $searchValue =
        "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
}


if ($roleFilter !== "") {

    $where[] = "
        role = ?
    ";

    $params[] =
        $roleFilter;
}


if ($statusFilter !== "") {

    $where[] = "
        status = ?
    ";

    $params[] =
        $statusFilter;
}


$whereSql = "";

if (!empty($where)) {

    $whereSql =
        "WHERE " .
        implode(
            " AND ",
            $where
        );
}


// =========================
// TOTAL DATA
// =========================

$stmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM users
     $whereSql"
);

$stmt->execute(
    $params
);

$totalRows =
    (int) $stmt->fetchColumn();


$totalPages =
    max(
        1,
        (int) ceil(
            $totalRows /
            $perPage
        )
    );


if ($page > $totalPages) {
    $page = $totalPages;
}


$offset =
    ($page - 1) *
    $perPage;


// =========================
// DATA USER
// =========================

$sql = "
    SELECT
        id,
        name,
        email,
        role,
        status,
        created_at
    FROM users

    $whereSql

    ORDER BY id DESC

    LIMIT $perPage
    OFFSET $offset
";


$stmt = $pdo->prepare(
    $sql
);

$stmt->execute(
    $params
);

$users =
    $stmt->fetchAll();


// =========================
// HELPER ROLE
// =========================

function roleLabel($role)
{
    switch ($role) {

        case "user":
            return "User";

        case "restaurant":
            return "Restoran";

        case "admin":
            return "Admin";

        default:
            return ucfirst($role);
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
        User Management | SANTAP+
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

    <a href="users.php" class="active">Users</a>

    <a href="statistics.php">Statistik</a>

    <a href="activity_logs.php">Log Aktivitas</a>

    <a href="../auth/logout.php">Logout</a>

</nav>


<main>

    <h1>
        User Management
    </h1>


    <p>
        Kelola seluruh akun yang terdaftar
        di SANTAP+.
    </p>


    <?php if ($success !== ""): ?>

        <p>

            <strong>
                <?= e($success); ?>
            </strong>

        </p>

    <?php endif; ?>


    <?php if ($error !== ""): ?>

        <p>

            <strong>
                <?= e($error); ?>
            </strong>

        </p>

    <?php endif; ?>


    <hr>


    <!-- =========================
         STATISTIK
    ========================== -->

    <section>

        <div>

            <strong>
                Total
            </strong>

            <br>

            <?= (int)
                $userStats["total"]; ?>

        </div>


        <div>

            <strong>
                User
            </strong>

            <br>

            <?= (int)
                $userStats["total_users"]; ?>

        </div>


        <div>

            <strong>
                Restoran
            </strong>

            <br>

            <?= (int)
                $userStats["total_restaurants"]; ?>

        </div>


        <div>

            <strong>
                Admin
            </strong>

            <br>

            <?= (int)
                $userStats["total_admins"]; ?>

        </div>


        <div>

            <strong>
                Aktif
            </strong>

            <br>

            <?= (int)
                $userStats["total_active"]; ?>

        </div>


        <div>

            <strong>
                Nonaktif
            </strong>

            <br>

            <?= (int)
                $userStats["total_inactive"]; ?>

        </div>

    </section>


    <hr>


    <!-- =========================
         FILTER
    ========================== -->

    <form
        method="GET"
        action="users.php"
    >

        <input
            type="text"
            name="search"
            placeholder="Cari nama atau email..."
            value="<?= e($search); ?>"
        >


        <select name="role">

            <option value="">
                Semua Role
            </option>

            <option
                value="user"
                <?= $roleFilter === "user"
                    ? "selected"
                    : ""; ?>
            >
                User
            </option>

            <option
                value="restaurant"
                <?= $roleFilter === "restaurant"
                    ? "selected"
                    : ""; ?>
            >
                Restoran
            </option>

            <option
                value="admin"
                <?= $roleFilter === "admin"
                    ? "selected"
                    : ""; ?>
            >
                Admin
            </option>

        </select>


        <select name="status">

            <option value="">
                Semua Status
            </option>

            <option
                value="active"
                <?= $statusFilter === "active"
                    ? "selected"
                    : ""; ?>
            >
                Aktif
            </option>

            <option
                value="inactive"
                <?= $statusFilter === "inactive"
                    ? "selected"
                    : ""; ?>
            >
                Nonaktif
            </option>

        </select>


        <button
            type="submit"
        >
            Cari
        </button>


        <a href="users.php">
            Reset
        </a>

    </form>


    <hr>


    <!-- =========================
         TABLE
    ========================== -->

    <?php if (empty($users)): ?>

        <p>
            Tidak ada user yang ditemukan.
        </p>

    <?php else: ?>

        <div
            style="overflow-x:auto;"
        >

            <table
                border="1"
                cellpadding="10"
                cellspacing="0"
                width="100%"
            >

                <thead>

                    <tr>

                        <th>
                            ID
                        </th>

                        <th>
                            Nama
                        </th>

                        <th>
                            Email
                        </th>

                        <th>
                            Role
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Terdaftar
                        </th>

                        <th>
                            Aksi
                        </th>

                    </tr>

                </thead>


                <tbody>

                    <?php foreach (
                        $users
                        as $user
                    ): ?>

                        <tr>

                            <td>
                                <?= (int)
                                    $user["id"]; ?>
                            </td>


                            <td>
                                <?= e(
                                    $user["name"]
                                ); ?>
                            </td>


                            <td>
                                <?= e(
                                    $user["email"]
                                ); ?>
                            </td>


                            <td>
                                <?= e(
                                    roleLabel(
                                        $user["role"]
                                    )
                                ); ?>
                            </td>


                            <td>
                                <?= e(
                                    ucfirst(
                                        $user["status"]
                                    )
                                ); ?>
                            </td>


                            <td>

                                <?= date(
                                    "d M Y H:i",
                                    strtotime(
                                        $user[
                                            "created_at"
                                        ]
                                    )
                                ); ?>

                            </td>


                            <td>

                                <?php if (
                                    $user["id"] ===
                                    (int) $_SESSION[
                                        "user"
                                    ]["id"]
                                ): ?>

                                    <strong>
                                        Akun Saya
                                    </strong>

                                <?php elseif (
                                    $user["status"] ===
                                    "active"
                                ): ?>


                                    <form
                                        method="POST"
                                        action="users.php"
                                        style="display:inline;"
                                    >

                                        <?= csrfField(); ?>


                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)
                                                $user["id"]; ?>"
                                        >


                                        <input
                                            type="hidden"
                                            name="action"
                                            value="deactivate"
                                        >


                                        <button
                                            type="submit"
                                        >
                                            Nonaktifkan
                                        </button>

                                    </form>


                                <?php else: ?>


                                    <form
                                        method="POST"
                                        action="users.php"
                                        style="display:inline;"
                                    >

                                        <?= csrfField(); ?>


                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int)
                                                $user["id"]; ?>"
                                        >


                                        <input
                                            type="hidden"
                                            name="action"
                                            value="activate"
                                        >


                                        <button
                                            type="submit"
                                        >
                                            Aktifkan
                                        </button>

                                    </form>


                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <!-- =========================
             PAGINATION
        ========================== -->

        <br>


        <div>

            <?php if ($page > 1): ?>

                <a
                    href="?<?= http_build_query([
                        "search" => $search,
                        "role" => $roleFilter,
                        "status" => $statusFilter,
                        "page" => $page - 1
                    ]); ?>"
                >
                    ← Sebelumnya
                </a>

            <?php endif; ?>


            &nbsp;


            <strong>

                Halaman
                <?= $page; ?>
                dari
                <?= $totalPages; ?>

            </strong>


            &nbsp;


            <?php if (
                $page < $totalPages
            ): ?>

                <a
                    href="?<?= http_build_query([
                        "search" => $search,
                        "role" => $roleFilter,
                        "status" => $statusFilter,
                        "page" => $page + 1
                    ]); ?>"
                >
                    Berikutnya →
                </a>

            <?php endif; ?>

        </div>


    <?php endif; ?>


</main>


</body>

</html>
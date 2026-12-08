<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");

$restaurantId = $_GET["id"] ?? 0;

if (!is_numeric($restaurantId) || $restaurantId <= 0) {
    die("Restoran tidak ditemukan.");
}

$message = "";
$messageType = "";

try {

    // Ambil data restoran
    $stmt = $pdo->prepare(
        "SELECT
            restaurants.*,
            users.email
         FROM restaurants
         INNER JOIN users
            ON restaurants.user_id = users.id
         WHERE restaurants.id = ?
         LIMIT 1"
    );

    $stmt->execute([$restaurantId]);

    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Restoran tidak ditemukan.");
    }


    // Proses perubahan status
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $action = $_POST["action"] ?? "";

        if ($action === "approve") {

            $stmt = $pdo->prepare(
                "UPDATE restaurants
                 SET status = 'approved'
                 WHERE id = ?"
            );

            $stmt->execute([$restaurantId]);

            $message =
                "Restoran berhasil disetujui.";

            $messageType = "success";


            // Update data agar tampilan ikut berubah
            $restaurant["status"] = "approved";

        } elseif ($action === "reject") {

            $stmt = $pdo->prepare(
                "UPDATE restaurants
                 SET status = 'rejected'
                 WHERE id = ?"
            );

            $stmt->execute([$restaurantId]);

            $message =
                "Restoran berhasil ditolak.";

            $messageType = "success";


            $restaurant["status"] = "rejected";

        } else {

            $message =
                "Aksi tidak valid.";

            $messageType = "error";
        }
    }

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
        Approval Restoran | SANTAP+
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

            max-width: 700px;

            margin: 40px auto;
        }

        .back {
            display: inline-block;

            margin-bottom: 20px;

            color: #173f35;

            text-decoration: none;

            font-weight: bold;
        }

        .card {
            background: white;

            padding: 30px;

            border-radius: 18px;

            box-shadow:
                0 10px 30px
                rgba(0,0,0,.06);
        }

        h1 {
            margin-top: 0;

            color: #173f35;
        }

        .info {
            margin-top: 25px;
        }

        .info-row {
            padding: 15px 0;

            border-bottom: 1px solid #eee;
        }

        .info-row span {
            display: block;

            color: #777;

            font-size: 13px;

            margin-bottom: 5px;
        }

        .info-row strong {
            color: #173f35;
        }

        .status {
            display: inline-block;

            padding: 7px 12px;

            border-radius: 20px;

            font-size: 13px;
        }

        .pending {
            background: #fff3cd;

            color: #856404;
        }

        .approved {
            background: #e6f5e8;

            color: #236b31;
        }

        .rejected {
            background: #fdeaea;

            color: #a12c2c;
        }

        .message {
            padding: 13px;

            border-radius: 10px;

            margin-bottom: 20px;
        }

        .success {
            background: #e6f5e8;

            color: #236b31;
        }

        .error {
            background: #fdeaea;

            color: #a12c2c;
        }

        .actions {
            display: flex;

            gap: 12px;

            margin-top: 30px;
        }

        .actions button {
            flex: 1;

            padding: 13px;

            border: none;

            border-radius: 10px;

            color: white;

            font-size: 15px;

            font-weight: bold;

            cursor: pointer;
        }

        .approve {
            background: #173f35;
        }

        .reject {
            background: #b33a3a;
        }

        .notice {
            margin-top: 25px;

            padding: 15px;

            background: #f5f7f3;

            border-radius: 10px;

            color: #666;
        }

        @media (max-width: 600px) {

            .actions {
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<nav class="navbar">

    <div class="logo">
        SANTAP+ ADMIN
    </div>

    <div>

        <a href="dashboard.php">
            Dashboard
        </a>

        <a href="../auth/logout.php">
            Logout
        </a>

    </div>

</nav>


<main class="container">

    <a
        href="dashboard.php"
        class="back"
    >
        ← Kembali ke Dashboard
    </a>


    <div class="card">

        <h1>
            Approval Restoran
        </h1>


        <?php if ($message !== ""): ?>

            <div
                class="message <?= $messageType ?>"
            >
                <?= e($message); ?>
            </div>

        <?php endif; ?>


        <div class="info">

            <div class="info-row">

                <span>
                    Nama Restoran
                </span>

                <strong>
                    <?= e(
                        $restaurant["name"]
                    ); ?>
                </strong>

            </div>


            <div class="info-row">

                <span>
                    Email
                </span>

                <strong>
                    <?= e(
                        $restaurant["email"]
                    ); ?>
                </strong>

            </div>


            <div class="info-row">

                <span>
                    Alamat
                </span>

                <strong>
                    <?= e(
                        $restaurant["address"]
                    ); ?>
                </strong>

            </div>


            <div class="info-row">

                <span>
                    Nomor Telepon
                </span>

                <strong>
                    <?= e(
                        $restaurant["phone"]
                        ?: "-"
                    ); ?>
                </strong>

            </div>


            <div class="info-row">

                <span>
                    Terdaftar
                </span>

                <strong>
                    <?= date(
                        "d M Y H:i",
                        strtotime(
                            $restaurant["created_at"]
                        )
                    ); ?>
                </strong>

            </div>


            <div class="info-row">

                <span>
                    Status
                </span>

                <strong>

                    <span
                        class="status
                        <?= e(
                            $restaurant["status"]
                        ); ?>"
                    >

                        <?= e(
                            $restaurant["status"]
                        ); ?>

                    </span>

                </strong>

            </div>

        </div>


        <?php if (
            $restaurant["status"] === "pending"
        ): ?>

            <div class="actions">

                <form
                    method="POST"
                    style="flex:1;"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="approve"
                    >

                    <button
                        type="submit"
                        class="approve"
                    >
                        ✓ Setujui Restoran
                    </button>

                </form>


                <form
                    method="POST"
                    style="flex:1;"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="reject"
                    >

                    <button
                        type="submit"
                        class="reject"
                    >
                        ✕ Tolak Restoran
                    </button>

                </form>

            </div>

        <?php else: ?>

            <div class="notice">

                Status restoran ini sudah:

                <strong>
                    <?= e(
                        $restaurant["status"]
                    ); ?>
                </strong>

            </div>

        <?php endif; ?>

    </div>

</main>

</body>

</html>
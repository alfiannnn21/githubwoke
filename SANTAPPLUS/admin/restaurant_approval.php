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

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;

            font-family: "DM Sans", system-ui, -apple-system, sans-serif;

            background: #faf4f6;

            color: #2a0813;
        }

        .navbar {
            background: linear-gradient(135deg, #26040d 0%, #420b1b 70%, #540e23 100%);

            color: white;

            padding: 18px 6%;

            display: flex;

            justify-content: space-between;

            align-items: center;

            box-shadow: 0 4px 20px rgba(38, 4, 13, 0.35);
        }

        .logo {
            font-size: 24px;

            font-weight: 800;
            font-family: "Plus Jakarta Sans", sans-serif;
            letter-spacing: -.02em;
        }

        .navbar a {
            color: rgba(255, 255, 255, 0.85);

            text-decoration: none;

            margin-left: 20px;
            font-weight: 600;
            transition: color .18s;
        }

        .navbar a:hover {
            color: #fff;
            text-decoration: underline;
        }

        .container {
            width: 90%;

            max-width: 720px;

            margin: 40px auto;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 6px;

            margin-bottom: 20px;

            color: #84183a;

            text-decoration: none;

            font-weight: 700;
            transition: color .18s;
        }

        .back:hover {
            color: #420b1b;
            text-decoration: underline;
        }

        .card {
            background: white;

            padding: 36px;

            border-radius: 22px;
            border: 1.5px solid #ecdce2;

            box-shadow:
                0 10px 32px rgba(66, 11, 27, .08);
        }

        h1 {
            margin-top: 0;

            color: #420b1b;
            font-family: "Plus Jakarta Sans", sans-serif;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -.02em;
        }

        .info {
            margin-top: 25px;
        }

        .info-row {
            padding: 16px 0;

            border-bottom: 1px solid #ecdce2;
        }

        .info-row span {
            display: block;

            color: #6e4d58;

            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: .05em;
            font-weight: 600;

            margin-bottom: 5px;
        }

        .info-row strong {
            color: #2a0813;
            font-size: 16px;
        }

        .status {
            display: inline-block;

            padding: 6px 14px;

            border-radius: 999px;

            font-size: 13px;
            font-weight: 700;
        }

        .pending {
            background: #fff5e5;

            color: #925702;
            border: 1px solid rgba(146, 87, 2, .2);
        }

        .approved {
            background: #eaf7ee;

            color: #196b34;
            border: 1px solid rgba(25, 107, 52, .2);
        }

        .rejected {
            background: #fdebee;

            color: #b21e35;
            border: 1px solid rgba(178, 30, 53, .2);
        }

        .message {
            padding: 14px 18px;

            border-radius: 12px;

            margin-bottom: 20px;
            font-size: 14.5px;
            line-height: 1.5;
        }

        .success {
            background: #eaf7ee;

            color: #196b34;
            border: 1px solid rgba(25, 107, 52, .2);
        }

        .error {
            background: #fdebee;

            color: #b21e35;
            border: 1px solid rgba(178, 30, 53, .2);
        }

        .actions {
            display: flex;

            gap: 14px;

            margin-top: 32px;
        }

        .actions button {
            flex: 1;

            padding: 14px;

            border: none;

            border-radius: 999px;

            color: white;

            font-size: 15px;

            font-weight: 700;
            font-family: inherit;

            cursor: pointer;
            transition: transform .18s ease, box-shadow .18s ease;
        }

        .approve {
            background: linear-gradient(135deg, #420b1b 0%, #63122c 100%);
            box-shadow: 0 4px 14px rgba(66, 11, 27, 0.25);
        }

        .approve:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(66, 11, 27, 0.35);
        }

        .reject {
            background: linear-gradient(135deg, #a11f32 0%, #c42940 100%);
            box-shadow: 0 4px 14px rgba(161, 31, 50, 0.25);
        }

        .reject:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(161, 31, 50, 0.35);
        }

        .notice {
            margin-top: 25px;

            padding: 16px 20px;

            background: #fbf0f3;

            border: 1px solid #ecdce2;

            border-radius: 14px;

            color: #6e4d58;
            font-size: 14.5px;
        }

        @media (max-width: 600px) {

            .actions {
                flex-direction: column;
            }

        }

    </style>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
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
        â† Kembali ke Dashboard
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
                        âœ“ Setujui Restoran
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
                        âœ• Tolak Restoran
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

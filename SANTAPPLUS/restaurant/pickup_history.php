<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];


// =========================
// FILTER
// =========================

$statusFilter = $_GET["status"] ?? "";

$allowedStatuses = [
    "reserved",
    "picked_up",
    "cancelled",
    "expired"
];


// Kalau filter tidak valid,
// tampilkan semua
if (
    $statusFilter !== "" &&
    !in_array(
        $statusFilter,
        $allowedStatuses,
        true
    )
) {
    $statusFilter = "";
}


// =========================
// AMBIL RESTORAN
// =========================

try {

    $stmt = $pdo->prepare(
        "SELECT *
         FROM restaurants
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->execute([
        $userId
    ]);

    $restaurant = $stmt->fetch();

    if (!$restaurant) {

        die(
            "Data restoran tidak ditemukan."
        );

    }

} catch (PDOException $e) {

    die(
        "Terjadi kesalahan database."
    );

}


// =========================
// STATISTIK RIWAYAT
// =========================

try {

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


    // Sudah pickup
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'picked_up'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalPickedUp =
        (int) $stmt->fetchColumn();


    // Masih reserved
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'reserved'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalReserved =
        (int) $stmt->fetchColumn();


    // Cancelled
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'cancelled'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalCancelled =
        (int) $stmt->fetchColumn();


    // Expired
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM reservations r
         INNER JOIN foods f
            ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         AND r.status = 'expired'"
    );

    $stmt->execute([
        $restaurant["id"]
    ]);

    $totalExpired =
        (int) $stmt->fetchColumn();


} catch (PDOException $e) {

    $totalReservations = 0;
    $totalPickedUp = 0;
    $totalReserved = 0;
    $totalCancelled = 0;
    $totalExpired = 0;

}


// =========================
// DATA RESERVASI
// =========================

$reservations = [];

try {

    $sql = "
        SELECT
            r.*,

            foods.name AS food_name,
            foods.method AS food_method,

            users.name AS user_name,
            users.email AS user_email

        FROM reservations r

        INNER JOIN foods
            ON r.food_id = foods.id

        INNER JOIN users
            ON r.user_id = users.id

        WHERE foods.restaurant_id = ?
    ";

    $params = [
        $restaurant["id"]
    ];


    // Filter status
    if ($statusFilter !== "") {

        $sql .= "
            AND r.status = ?
        ";

        $params[] =
            $statusFilter;
    }


    $sql .= "
        ORDER BY r.reserved_at DESC
    ";


    $stmt = $pdo->prepare(
        $sql
    );

    $stmt->execute(
        $params
    );

    $reservations =
        $stmt->fetchAll();


} catch (PDOException $e) {

    $reservations = [];

}


// =========================
// HELPER STATUS
// =========================

function reservationStatusLabel(
    $status
) {

    switch ($status) {

        case "reserved":
            return "Menunggu Pickup";

        case "picked_up":
            return "Sudah Diambil";

        case "cancelled":
            return "Dibatalkan";

        case "expired":
            return "Kedaluwarsa";

        default:
            return ucfirst(
                $status
            );
    }
}


function reservationStatusClass(
    $status
) {

    switch ($status) {

        case "reserved":
            return "status-reserved";

        case "picked_up":
            return "status-picked";

        case "cancelled":
            return "status-cancelled";

        case "expired":
            return "status-expired";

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
        Riwayat Pickup | SANTAP+
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">

</head>


<body class="app-page">


<nav>

    <strong>SANTAP+ Restoran</strong>

    <a href="dashboard.php">Dashboard</a>

    <a href="pickup_verify.php">Verifikasi Pickup</a>

    <a href="pickup_history.php" class="active">Riwayat Pickup</a>

    <a href="profile.php">Profil</a>

    <a href="../auth/logout.php">Logout</a>

</nav>


<main>

    <h1>
        Riwayat Pickup
    </h1>


    <p>

        Lihat seluruh aktivitas reservasi
        makanan dari restoran kamu.

    </p>


    <!-- =========================
         STATISTIK
    ========================== -->

    <section>

        <div>

            <strong>
                Total Reservasi
            </strong>

            <br>

            <?= $totalReservations; ?>

        </div>


        <div>

            <strong>
                Sudah Diambil
            </strong>

            <br>

            <?= $totalPickedUp; ?>

        </div>


        <div>

            <strong>
                Menunggu Pickup
            </strong>

            <br>

            <?= $totalReserved; ?>

        </div>


        <div>

            <strong>
                Dibatalkan
            </strong>

            <br>

            <?= $totalCancelled; ?>

        </div>


        <div>

            <strong>
                Kedaluwarsa
            </strong>

            <br>

            <?= $totalExpired; ?>

        </div>

    </section>


    <hr>


    <!-- =========================
         FILTER
    ========================== -->

    <section>

        <strong>
            Filter Status:
        </strong>


        <a href="pickup_history.php">
            Semua
        </a>


        |

        <a href="?status=reserved">
            Menunggu Pickup
        </a>


        |

        <a href="?status=picked_up">
            Sudah Diambil
        </a>


        |

        <a href="?status=cancelled">
            Dibatalkan
        </a>


        |

        <a href="?status=expired">
            Kedaluwarsa
        </a>

    </section>


    <hr>


    <!-- =========================
         DATA
    ========================== -->

    <?php if (
        empty($reservations)
    ): ?>

        <p>
            Belum ada data reservasi.
        </p>

    <?php else: ?>


        <div style="overflow-x:auto;">

            <table
                border="1"
                cellpadding="10"
                cellspacing="0"
                width="100%"
            >

                <thead>

                    <tr>

                        <th>
                            Makanan
                        </th>

                        <th>
                            Pengguna
                        </th>

                        <th>
                            Jumlah
                        </th>

                        <th>
                            Pickup Code
                        </th>

                        <th>
                            Total
                        </th>

                        <th>
                            Reservasi
                        </th>

                        <th>
                            Pickup
                        </th>

                        <th>
                            Status
                        </th>

                    </tr>

                </thead>


                <tbody>


                    <?php foreach (
                        $reservations
                        as $reservation
                    ): ?>


                        <tr>


                            <!-- MAKANAN -->

                            <td>

                                <strong>

                                    <?= e(
                                        $reservation[
                                            "food_name"
                                        ]
                                    ); ?>

                                </strong>

                                <br>

                                <small>

                                    <?= $reservation[
                                        "food_method"
                                    ] === "free"
                                        ? "Gratis"
                                        : "Berbayar"; ?>

                                </small>

                            </td>


                            <!-- USER -->

                            <td>

                                <?= e(
                                    $reservation[
                                        "user_name"
                                    ]
                                ); ?>

                                <br>

                                <small>

                                    <?= e(
                                        $reservation[
                                            "user_email"
                                        ]
                                    ); ?>

                                </small>

                            </td>


                            <!-- JUMLAH -->

                            <td>

                                <?= (int)
                                    $reservation[
                                        "quantity"
                                    ]; ?>

                                porsi

                            </td>


                            <!-- CODE -->

                            <td>

                                <strong>

                                    <?= e(
                                        $reservation[
                                            "pickup_code"
                                        ]
                                    ); ?>

                                </strong>

                            </td>


                            <!-- TOTAL -->

                            <td>

                                Rp

                                <?= number_format(
                                    $reservation[
                                        "total_price"
                                    ],
                                    0,
                                    ",",
                                    "."
                                ); ?>

                            </td>


                            <!-- RESERVASI -->

                            <td>

                                <?= date(
                                    "d M Y",
                                    strtotime(
                                        $reservation[
                                            "reserved_at"
                                        ]
                                    )
                                ); ?>

                                <br>

                                <small>

                                    <?= date(
                                        "H:i",
                                        strtotime(
                                            $reservation[
                                                "reserved_at"
                                            ]
                                        )
                                    ); ?>

                                </small>

                            </td>


                            <!-- PICKUP -->

                            <td>

                                <?php if (
                                    $reservation[
                                        "picked_up_at"
                                    ]
                                ): ?>

                                    <?= date(
                                        "d M Y",
                                        strtotime(
                                            $reservation[
                                                "picked_up_at"
                                            ]
                                        )
                                    ); ?>

                                    <br>

                                    <small>

                                        <?= date(
                                            "H:i",
                                            strtotime(
                                                $reservation[
                                                    "picked_up_at"
                                                ]
                                            )
                                        ); ?>

                                    </small>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <span
                                    class="<?= e(
                                        reservationStatusClass(
                                            $reservation[
                                                "status"
                                            ]
                                        )
                                    ); ?>"
                                >

                                    <?= e(
                                        reservationStatusLabel(
                                            $reservation[
                                                "status"
                                            ]
                                        )
                                    ); ?>

                                </span>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                </tbody>

            </table>

        </div>


    <?php endif; ?>


</main>


</body>

</html>
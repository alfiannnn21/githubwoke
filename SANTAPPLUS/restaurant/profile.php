<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];


// =========================
// AMBIL DATA RESTORAN
// =========================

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
    die("Data restoran tidak ditemukan.");
}

if ($restaurant["status"] !== "approved") {
    die("Restoran belum disetujui oleh admin.");
}


// =========================
// PESAN
// =========================

$success = $_GET["success"] ?? "";
$error = $_GET["error"] ?? "";


// =========================
// PROSES UPDATE
// =========================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $name = trim(
        $_POST["name"] ?? ""
    );

    $description = trim(
        $_POST["description"] ?? ""
    );

    $address = trim(
        $_POST["address"] ?? ""
    );

    $phone = trim(
        $_POST["phone"] ?? ""
    );

    $latitude = trim(
        $_POST["latitude"] ?? ""
    );

    $longitude = trim(
        $_POST["longitude"] ?? ""
    );


    // =========================
    // VALIDASI
    // =========================

    if ($name === "") {

        header(
            "Location: profile.php?error=" .
            urlencode(
                "Nama restoran wajib diisi."
            )
        );

        exit;
    }


    if ($address === "") {

        header(
            "Location: profile.php?error=" .
            urlencode(
                "Alamat restoran wajib diisi."
            )
        );

        exit;
    }


    if (strlen($name) > 150) {

        header(
            "Location: profile.php?error=" .
            urlencode(
                "Nama restoran terlalu panjang."
            )
        );

        exit;
    }


    if ($phone !== "" && strlen($phone) > 30) {

        header(
            "Location: profile.php?error=" .
            urlencode(
                "Nomor telepon terlalu panjang."
            )
        );

        exit;
    }


    // =========================
    // VALIDASI KOORDINAT
    // =========================

    $latitudeValue = null;
    $longitudeValue = null;


    if ($latitude !== "") {

        if (
            !is_numeric($latitude) ||
            $latitude < -90 ||
            $latitude > 90
        ) {

            header(
                "Location: profile.php?error=" .
                urlencode(
                    "Latitude tidak valid."
                )
            );

            exit;
        }

        $latitudeValue = $latitude;
    }


    if ($longitude !== "") {

        if (
            !is_numeric($longitude) ||
            $longitude < -180 ||
            $longitude > 180
        ) {

            header(
                "Location: profile.php?error=" .
                urlencode(
                    "Longitude tidak valid."
                )
            );

            exit;
        }

        $longitudeValue = $longitude;
    }


    // =========================
    // UPDATE
    // =========================

    try {

        $pdo->beginTransaction();


        $stmt = $pdo->prepare(
            "UPDATE restaurants

             SET
                name = ?,
                description = ?,
                address = ?,
                phone = ?,
                latitude = ?,
                longitude = ?

             WHERE id = ?
             AND user_id = ?"
        );


        $stmt->execute([
            $name,
            $description !== ""
                ? $description
                : null,

            $address,

            $phone !== ""
                ? $phone
                : null,

            $latitudeValue,
            $longitudeValue,

            $restaurant["id"],
            $userId
        ]);


        // =========================
        // ACTIVITY LOG
        // =========================

        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
            (
                user_id,
                action,
                description
            )
            VALUES (?, ?, ?)"
        );


        $stmt->execute([
            $userId,
            "restaurant_profile_updated",
            "Profil restoran " .
            $name .
            " diperbarui."
        ]);


        $pdo->commit();


        header(
            "Location: profile.php?success=updated"
        );

        exit;


    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }


        header(
            "Location: profile.php?error=" .
            urlencode(
                "Profil gagal diperbarui."
            )
        );

        exit;
    }
}


// =========================
// REFRESH DATA
// =========================

$stmt = $pdo->prepare(
    "SELECT *
     FROM restaurants
     WHERE id = ?
     AND user_id = ?
     LIMIT 1"
);

$stmt->execute([
    $restaurant["id"],
    $userId
]);

$restaurant = $stmt->fetch();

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
        Profil Restoran | SANTAP+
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

    <a href="pickup_history.php">Riwayat Pickup</a>

    <a href="profile.php" class="active">Profil</a>

    <a href="../auth/logout.php">Logout</a>

</nav>


<main>

    <h1>
        Profil Restoran
    </h1>


    <p>
        Kelola informasi restoran yang ditampilkan
        kepada pengguna SANTAP+.
    </p>


    <?php if ($success === "updated"): ?>

        <p>
            <strong>
                Profil restoran berhasil diperbarui.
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


    <form
        method="POST"
        action=""
    >

        <?= csrfField(); ?>


        <!-- NAMA -->

        <div>

            <label>
                Nama Restoran
            </label>

            <br>

            <input
                type="text"
                name="name"
                maxlength="150"
                required
                value="<?= e(
                    $restaurant["name"]
                ); ?>"
            >

        </div>


        <br>


        <!-- DESKRIPSI -->

        <div>

            <label>
                Deskripsi Restoran
            </label>

            <br>

            <textarea
                name="description"
                rows="5"
            ><?= e(
                $restaurant["description"]
            ); ?></textarea>

        </div>


        <br>


        <!-- ALAMAT -->

        <div>

            <label>
                Alamat
            </label>

            <br>

            <textarea
                name="address"
                rows="4"
                required
            ><?= e(
                $restaurant["address"]
            ); ?></textarea>

        </div>


        <br>


        <!-- TELEPON -->

        <div>

            <label>
                Nomor Telepon
            </label>

            <br>

            <input
                type="text"
                name="phone"
                maxlength="30"
                value="<?= e(
                    $restaurant["phone"]
                ); ?>"
            >

        </div>


        <br>


        <!-- LATITUDE -->

        <div>

            <label>
                Latitude
            </label>

            <br>

            <input
                type="text"
                name="latitude"
                value="<?= e(
                    $restaurant["latitude"]
                ); ?>"
                placeholder="-7.250445"
            >

        </div>


        <br>


        <!-- LONGITUDE -->

        <div>

            <label>
                Longitude
            </label>

            <br>

            <input
                type="text"
                name="longitude"
                value="<?= e(
                    $restaurant["longitude"]
                ); ?>"
                placeholder="112.768845"
            >

        </div>


        <br>


        <button
            type="submit"
        >
            Simpan Perubahan
        </button>


    </form>


    <hr>


    <h2>
        Informasi Akun
    </h2>


    <p>

        <strong>
            Status:
        </strong>

        <?= e(
            $restaurant["status"]
        ); ?>

    </p>


    <p>

        <strong>
            Terdaftar sejak:
        </strong>

        <?= date(
            "d M Y H:i",
            strtotime(
                $restaurant["created_at"]
            )
        ); ?>

    </p>


</main>


</body>

</html>
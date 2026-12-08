<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];

$message = "";
$messageType = "";

$editMode = false;
$food = null;
$editId = isset($_GET["edit"])
    ? (int) $_GET["edit"]
    : 0;


/* =========================
   AMBIL DATA RESTORAN
========================= */

try {

    $stmt = $pdo->prepare(
        "SELECT *
         FROM restaurants
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->execute([$userId]);

    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }

    if ($restaurant["status"] !== "approved") {
        die(
            "Restoran kamu belum disetujui oleh admin."
        );
    }

} catch (PDOException $e) {

    die("Terjadi kesalahan database.");

}


/* =========================
   MODE EDIT
========================= */

if ($editId > 0) {

    try {

        $stmt = $pdo->prepare(
            "SELECT *
             FROM foods
             WHERE id = ?
             AND restaurant_id = ?
             LIMIT 1"
        );

        $stmt->execute([
            $editId,
            $restaurant["id"]
        ]);

        $food = $stmt->fetch();

        if (!$food) {
            die(
                "Makanan tidak ditemukan atau bukan milik restoran kamu."
            );
        }

        $editMode = true;

    } catch (PDOException $e) {

        die("Gagal mengambil data makanan.");

    }

}


/* =========================
   AMBIL KATEGORI
========================= */

try {

    $stmt = $pdo->query(
        "SELECT *
         FROM categories
         ORDER BY name ASC"
    );

    $categories = $stmt->fetchAll();

} catch (PDOException $e) {

    die("Gagal mengambil kategori.");

}


/* =========================
   PROSES FORM
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $name = trim(
        $_POST["name"] ?? ""
    );

    $description = trim(
        $_POST["description"] ?? ""
    );

    $categoryId =
        $_POST["category_id"] ?? null;

    $originalPrice =
        (float) (
            $_POST["original_price"] ?? 0
        );

    $rescuePrice =
        (float) (
            $_POST["rescue_price"] ?? 0
        );

    $quantity =
        (int) (
            $_POST["quantity"] ?? 0
        );

    $method =
        $_POST["method"] ?? "free";

    $pickupStart =
        $_POST["pickup_start"] ?? "";

    $pickupEnd =
        $_POST["pickup_end"] ?? "";

    $suitable =
        isset($_POST["suitable"])
            ? 1
            : 0;


    /* =========================
       VALIDASI
    ========================= */

    if (
        $name === "" ||
        $quantity <= 0 ||
        $pickupStart === "" ||
        $pickupEnd === ""
    ) {

        $message =
            "Nama, jumlah, dan waktu pickup wajib diisi.";

        $messageType = "error";

    } elseif (
        !in_array(
            $method,
            ["free", "paid"],
            true
        )
    ) {

        $message =
            "Metode makanan tidak valid.";

        $messageType = "error";

    } elseif (
        $originalPrice < 0 ||
        $rescuePrice < 0
    ) {

        $message =
            "Harga tidak boleh bernilai negatif.";

        $messageType = "error";

    } elseif (
        $method === "paid" &&
        $rescuePrice <= 0
    ) {

        $message =
            "Harga rescue harus lebih dari 0.";

        $messageType = "error";

    } elseif (
        strtotime($pickupEnd)
        <= strtotime($pickupStart)
    ) {

        $message =
            "Waktu selesai pickup harus setelah waktu mulai.";

        $messageType = "error";

    } else {

        try {

            /* =========================
               MODE EDIT
            ========================= */

            if ($editMode) {

                /*
                 * Ambil data terbaru menggunakan lock.
                 * Ini mencegah stok berubah secara
                 * sembarangan ketika ada reservasi.
                 */

                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "SELECT *
                     FROM foods
                     WHERE id = ?
                     AND restaurant_id = ?
                     FOR UPDATE"
                );

                $stmt->execute([
                    $editId,
                    $restaurant["id"]
                ]);

                $currentFood = $stmt->fetch();

                if (!$currentFood) {

                    throw new Exception(
                        "Makanan tidak ditemukan."
                    );
                }


                /*
                 * Hitung berapa porsi yang sudah
                 * terpakai dari stok awal.
                 */

                $usedQuantity =
                    (int) $currentFood["quantity"]
                    -
                    (int) $currentFood["available_quantity"];


                /*
                 * Quantity baru tidak boleh lebih kecil
                 * dari jumlah yang sudah dipesan.
                 */

                if ($quantity < $usedQuantity) {

                    throw new Exception(
                        "Jumlah makanan tidak boleh lebih kecil dari " .
                        $usedQuantity .
                        " porsi yang sudah dipesan."
                    );
                }


                /*
                 * Stok tersedia dihitung ulang:
                 *
                 * quantity baru - jumlah yang sudah dipesan
                 */

                $newAvailableQuantity =
                    $quantity - $usedQuantity;


                /*
                 * Tentukan status makanan.
                 */

                if ($newAvailableQuantity <= 0) {

                    $newStatus = "sold_out";

                } elseif (
                    strtotime($pickupEnd)
                    <= time()
                ) {

                    $newStatus = "expired";

                } else {

                    $newStatus = "active";

                }


                $stmt = $pdo->prepare(
                    "UPDATE foods
                     SET
                        category_id = ?,
                        name = ?,
                        description = ?,
                        original_price = ?,
                        rescue_price = ?,
                        quantity = ?,
                        available_quantity = ?,
                        method = ?,
                        pickup_start = ?,
                        pickup_end = ?,
                        suitable = ?,
                        status = ?
                     WHERE id = ?
                     AND restaurant_id = ?"
                );

                $stmt->execute([

                    $categoryId !== ""
                        ? $categoryId
                        : null,

                    $name,

                    $description,

                    $originalPrice,

                    $method === "paid"
                        ? $rescuePrice
                        : 0,

                    $quantity,

                    $newAvailableQuantity,

                    $method,

                    $pickupStart,

                    $pickupEnd,

                    $suitable,

                    $newStatus,

                    $editId,

                    $restaurant["id"]

                ]);


                $pdo->commit();


                $message =
                    "Makanan berhasil diperbarui.";

                $messageType = "success";


                /*
                 * Refresh data setelah update
                 */

                $stmt = $pdo->prepare(
                    "SELECT *
                     FROM foods
                     WHERE id = ?
                     AND restaurant_id = ?
                     LIMIT 1"
                );

                $stmt->execute([
                    $editId,
                    $restaurant["id"]
                ]);

                $food = $stmt->fetch();

            }

            /* =========================
               MODE TAMBAH
            ========================= */

            else {

                $stmt = $pdo->prepare(
                    "INSERT INTO foods (
                        restaurant_id,
                        category_id,
                        name,
                        description,
                        original_price,
                        rescue_price,
                        quantity,
                        available_quantity,
                        method,
                        pickup_start,
                        pickup_end,
                        suitable,
                        status
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, 'active'
                    )"
                );

                $stmt->execute([

                    $restaurant["id"],

                    $categoryId !== ""
                        ? $categoryId
                        : null,

                    $name,

                    $description,

                    $originalPrice,

                    $method === "paid"
                        ? $rescuePrice
                        : 0,

                    $quantity,

                    $quantity,

                    $method,

                    $pickupStart,

                    $pickupEnd,

                    $suitable

                ]);


                $message =
                    "Makanan berhasil ditambahkan.";

                $messageType = "success";


                $_POST = [];

            }

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message =
                $e->getMessage();

            $messageType = "error";

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message =
                "Gagal menyimpan makanan.";

            $messageType = "error";
        }

    }

}


/* =========================
   NILAI FORM
========================= */

if ($editMode && $food) {

    $formName =
        $_POST["name"]
        ?? $food["name"];

    $formDescription =
        $_POST["description"]
        ?? $food["description"];

    $formCategory =
        $_POST["category_id"]
        ?? $food["category_id"];

    $formOriginalPrice =
        $_POST["original_price"]
        ?? $food["original_price"];

    $formRescuePrice =
        $_POST["rescue_price"]
        ?? $food["rescue_price"];

    $formQuantity =
        $_POST["quantity"]
        ?? $food["quantity"];

    $formMethod =
        $_POST["method"]
        ?? $food["method"];

    $formPickupStart =
        $_POST["pickup_start"]
        ?? date(
            "Y-m-d\TH:i",
            strtotime($food["pickup_start"])
        );

    $formPickupEnd =
        $_POST["pickup_end"]
        ?? date(
            "Y-m-d\TH:i",
            strtotime($food["pickup_end"])
        );

    $formSuitable =
        isset($_POST["suitable"])
            ? 1
            : (int) $food["suitable"];

} else {

    $formName =
        $_POST["name"] ?? "";

    $formDescription =
        $_POST["description"] ?? "";

    $formCategory =
        $_POST["category_id"] ?? "";

    $formOriginalPrice =
        $_POST["original_price"] ?? "0";

    $formRescuePrice =
        $_POST["rescue_price"] ?? "0";

    $formQuantity =
        $_POST["quantity"] ?? "";

    $formMethod =
        $_POST["method"] ?? "free";

    $formPickupStart =
        $_POST["pickup_start"] ?? "";

    $formPickupEnd =
        $_POST["pickup_end"] ?? "";

    $formSuitable =
        isset($_POST["suitable"])
            ? 1
            : 1;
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
        <?= $editMode
            ? "Edit Makanan"
            : "Tambah Makanan"; ?>
        | SANTAP+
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
            max-width: 850px;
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

        .description {
            color: #666;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .edit-info {
            background: #eef5e8;
            border-left: 4px solid #173f35;
            padding: 14px 16px;
            border-radius: 10px;
            margin-bottom: 22px;
            color: #31584d;
            line-height: 1.5;
        }

        label {
            display: block;
            margin-top: 18px;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 15px;
            font-family: inherit;
        }

        input:focus,
        textarea:focus,
        select:focus {
            outline: none;
            border-color: #173f35;
            box-shadow:
                0 0 0 3px
                rgba(23,63,53,.08);
        }

        textarea {
            min-height: 120px;
            resize: vertical;
        }

        .row {
            display: grid;
            grid-template-columns:
                repeat(2, 1fr);
            gap: 20px;
        }

        .method {
            display: flex;
            gap: 25px;
            margin-top: 10px;
        }

        .method label {
            margin: 0;
            font-weight: normal;
            display: flex;
            align-items: center;
            gap: 7px;
            cursor: pointer;
        }

        .method input {
            width: auto;
        }

        .checkbox {
            margin-top: 22px;
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }

        .checkbox input {
            width: auto;
            margin-top: 3px;
        }

        .checkbox label {
            margin: 0;
            font-weight: normal;
            line-height: 1.5;
        }

        .message {
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .success {
            background: #e6f5e8;
            color: #236b31;
        }

        .error {
            background: #fdeaea;
            color: #a12c2c;
        }

        .stock-info {
            margin-top: 10px;
            padding: 12px 14px;
            background: #f5f7f3;
            border-radius: 10px;
            color: #666;
            font-size: 14px;
        }

        button {
            width: 100%;
            margin-top: 25px;
            padding: 14px;
            border: none;
            border-radius: 10px;
            background: #173f35;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #102f28;
        }

        .cancel {
            display: block;
            text-align: center;
            margin-top: 14px;
            color: #666;
            text-decoration: none;
            font-size: 14px;
        }

        @media (max-width: 650px) {

            .row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .card {
                padding: 22px;
            }

            .navbar {
                padding: 16px 5%;
            }

            .navbar a {
                margin-left: 10px;
                font-size: 14px;
            }

            .method {
                flex-direction: column;
                gap: 12px;
            }

        }

    </style>

</head>

<body>


<nav class="navbar">

    <div class="logo">
        SANTAP+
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

            <?= $editMode
                ? "Edit Makanan"
                : "Tambah Makanan Surplus"; ?>

        </h1>


        <p class="description">

            <?= $editMode
                ? "Perbarui informasi makanan surplus yang sudah terdaftar."
                : "Bagikan makanan berlebih dari restoran kamu agar bisa diselamatkan."; ?>

        </p>


        <?php if ($editMode): ?>

            <div class="edit-info">

                <strong>
                    Mode Edit
                </strong>

                <br>

                Data makanan akan diperbarui tanpa menghilangkan
                reservasi yang sudah dibuat.

            </div>

        <?php endif; ?>


        <?php if ($message !== ""): ?>

            <div
                class="message <?= e($messageType); ?>"
            >
                <?= e($message); ?>
            </div>

        <?php endif; ?>


        <form method="POST">

            <?= csrfField(); ?>


            <label>
                Nama makanan
            </label>

            <input
                type="text"
                name="name"
                placeholder="Contoh: Nasi Ayam"
                value="<?= e($formName); ?>"
                required
            >


            <label>
                Deskripsi
            </label>

            <textarea
                name="description"
                placeholder="Jelaskan makanan secara singkat..."
            ><?= e($formDescription); ?></textarea>


            <label>
                Kategori
            </label>

            <select name="category_id">

                <option value="">
                    Pilih kategori
                </option>

                <?php foreach (
                    $categories
                    as $category
                ): ?>

                    <option
                        value="<?= e(
                            $category["id"]
                        ); ?>"
                        <?= (string) $formCategory
                            === (string) $category["id"]
                            ? "selected"
                            : ""; ?>
                    >

                        <?= e(
                            $category["name"]
                        ); ?>

                    </option>

                <?php endforeach; ?>

            </select>


            <div class="row">

                <div>

                    <label>
                        Harga normal
                    </label>

                    <input
                        type="number"
                        name="original_price"
                        min="0"
                        step="100"
                        value="<?= e(
                            $formOriginalPrice
                        ); ?>"
                    >

                </div>


                <div>

                    <label>
                        Harga rescue
                    </label>

                    <input
                        type="number"
                        name="rescue_price"
                        min="0"
                        step="100"
                        value="<?= e(
                            $formRescuePrice
                        ); ?>"
                    >

                </div>

            </div>


            <label>
                Metode makanan
            </label>


            <div class="method">

                <label>

                    <input
                        type="radio"
                        name="method"
                        value="free"
                        <?= $formMethod === "free"
                            ? "checked"
                            : ""; ?>
                    >

                    Gratis

                </label>


                <label>

                    <input
                        type="radio"
                        name="method"
                        value="paid"
                        <?= $formMethod === "paid"
                            ? "checked"
                            : ""; ?>
                    >

                    Berbayar

                </label>

            </div>


            <label>
                Jumlah makanan
            </label>

            <input
                type="number"
                name="quantity"
                min="1"
                placeholder="Contoh: 10"
                value="<?= e(
                    $formQuantity
                ); ?>"
                required
            >


            <?php if ($editMode && $food): ?>

                <?php

                $usedQuantity =
                    (int) $food["quantity"]
                    -
                    (int) $food["available_quantity"];

                ?>

                <div class="stock-info">

                    <strong>
                        Stok sudah dipesan:
                    </strong>

                    <?= $usedQuantity; ?> porsi

                    <?php if ($usedQuantity > 0): ?>

                        <br>

                        Jumlah makanan tidak dapat
                        diatur kurang dari
                        <?= $usedQuantity; ?> porsi.

                    <?php endif; ?>

                </div>

            <?php endif; ?>


            <div class="row">

                <div>

                    <label>
                        Mulai pickup
                    </label>

                    <input
                        type="datetime-local"
                        name="pickup_start"
                        value="<?= e(
                            $formPickupStart
                        ); ?>"
                        required
                    >

                </div>


                <div>

                    <label>
                        Batas pickup
                    </label>

                    <input
                        type="datetime-local"
                        name="pickup_end"
                        value="<?= e(
                            $formPickupEnd
                        ); ?>"
                        required
                    >

                </div>

            </div>


            <div class="checkbox">

                <input
                    type="checkbox"
                    name="suitable"
                    value="1"
                    <?= $formSuitable
                        ? "checked"
                        : ""; ?>
                >

                <label>

                    Saya menyatakan makanan ini
                    layak ditawarkan sesuai prosedur
                    keamanan makanan restoran saya.

                </label>

            </div>


            <button type="submit">

                <?= $editMode
                    ? "Simpan Perubahan"
                    : "Tambahkan Makanan"; ?>

            </button>


            <?php if ($editMode): ?>

                <a
                    href="dashboard.php"
                    class="cancel"
                >
                    Batal
                </a>

            <?php endif; ?>


        </form>


    </div>


</main>

</body>

</html>
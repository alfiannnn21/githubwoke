<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

$restaurant = requireApprovedRestaurant($pdo);
$userId = $_SESSION["user"]["id"];

$message = "";
$messageType = "";

$editMode = false;
$food = null;
$editId = isset($_GET["edit"])
    ? (int) $_GET["edit"]
    : 0;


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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editMode ? "Edit Makanan" : "Tambah Makanan" ?> | SANTAP+</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --wine-950: #140209; --wine-900: #420b1b; --wine-800: #63122c;
            --wine-700: #84183a; --wine-600: #a7234d; --wine-200: #f6dbe2;
            --wine-100: #fbf0f3; --wine-50: #fdf7f9;
            --rose: #e76f8a; --gold: #f2ba7c;
            --ok: #196b34; --ok-bg: #eaf7ee;
            --danger: #b21e35; --danger-bg: #fdebee;
            --text: #1a0309; --muted: #6e4d58; --faint: #b39aa6;
            --line: #ecdce2; --bg: #faf4f6;
            --font: "DM Sans", system-ui, sans-serif;
            --font-display: "Plus Jakarta Sans", system-ui, sans-serif;
            --r: 18px; --r-sm: 12px; --r-md: 22px;
            --sh-sm: 0 2px 8px rgba(66,11,27,.07);
            --sh-md: 0 10px 28px rgba(66,11,27,.10);
        }

        html { scroll-behavior: smooth; }
        body {
            font-family: var(--font); font-size: 16px; line-height: 1.65;
            color: var(--text); background: var(--bg);
            -webkit-font-smoothing: antialiased;
        }

        /* â”€â”€ Navbar â”€â”€ */
        .navbar {
            position: sticky; top: 0; z-index: 100;
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 max(24px, 5%); min-height: 66px;
            background: linear-gradient(135deg, #1a0309 0%, #420b1b 70%, #540e23 100%);
            box-shadow: 0 4px 24px rgba(26,3,9,.40);
            border-bottom: 1px solid rgba(255,255,255,.07);
        }
        .nav-brand {
            display: flex; align-items: center; gap: 10px;
            font: 800 20px var(--font-display); color: #fff; letter-spacing: -.03em;
            text-decoration: none;
        }
        .nav-brand-mark {
            display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px;
            background: linear-gradient(135deg, var(--wine-700), var(--rose));
            font-size: 14px; font-weight: 900; color: #fff;
            box-shadow: 0 4px 12px rgba(231,111,138,.3);
        }
        .nav-brand-plus { color: var(--rose); }
        .nav-links { display: flex; gap: 4px; }
        .nav-links a {
            padding: 9px 16px; border-radius: 10px;
            font: 600 14px var(--font); color: rgba(255,255,255,.78);
            text-decoration: none; transition: all .18s;
        }
        .nav-links a:hover { background: rgba(255,255,255,.14); color: #fff; }
        .nav-links a.nav-logout {
            background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14);
        }
        .nav-links a.nav-logout:hover { background: var(--danger); border-color: transparent; color: #fff; }

        /* â”€â”€ Layout â”€â”€ */
        .page-wrap { width: min(820px, 92%); margin: 0 auto; padding: 32px 0 80px; }

        /* â”€â”€ Breadcrumb â”€â”€ */
        .breadcrumb {
            display: flex; align-items: center; gap: 8px;
            margin-bottom: 24px; font-size: 14px; color: var(--faint);
        }
        .breadcrumb a {
            color: var(--wine-700); text-decoration: none; font-weight: 600; transition: color .18s;
        }
        .breadcrumb a:hover { color: var(--wine-900); text-decoration: underline; }
        .breadcrumb i { font-size: 12px; }

        /* â”€â”€ Page header â”€â”€ */
        .page-header {
            margin-bottom: 28px; padding-bottom: 24px; border-bottom: 1px solid var(--line);
        }
        .page-header .eyebrow {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 14px; border-radius: 999px;
            background: var(--wine-100); color: var(--wine-700);
            border: 1px solid var(--wine-200);
            font: 700 11.5px/1 var(--font); letter-spacing: .09em; text-transform: uppercase;
            margin-bottom: 14px;
        }
        .page-header h1 {
            font: 800 clamp(24px,3vw,32px)/1.15 var(--font-display);
            color: var(--wine-950); letter-spacing: -.03em; margin-bottom: 8px;
        }
        .page-header p { color: var(--muted); font-size: 15px; line-height: 1.6; margin: 0; }

        /* â”€â”€ Alerts â”€â”€ */
        .alert {
            display: flex; align-items: flex-start; gap: 10px;
            padding: 14px 18px; border-radius: 14px; margin-bottom: 22px;
            font-size: 14.5px; line-height: 1.5;
        }
        .alert i { flex-shrink: 0; font-size: 18px; margin-top: 1px; }
        .alert-success { background: var(--ok-bg); color: var(--ok); border: 1px solid rgba(25,107,52,.2); }
        .alert-error { background: var(--danger-bg); color: var(--danger); border: 1px solid rgba(178,30,53,.2); }
        .alert-info {
            background: var(--wine-100); color: var(--wine-900);
            border: 1px solid var(--wine-200);
            border-left: 4px solid var(--wine-700);
        }

        /* â”€â”€ Form card â”€â”€ */
        .form-card {
            background: #fff; border: 1.5px solid var(--line); border-radius: var(--r-md);
            box-shadow: var(--sh-sm); overflow: hidden;
        }

        /* â”€â”€ Form sections â”€â”€ */
        .form-section {
            padding: 28px 32px; border-bottom: 1px solid var(--line);
        }
        .form-section:last-of-type { border-bottom: none; }
        .section-title {
            display: flex; align-items: center; gap: 10px;
            font: 700 16px/1 var(--font-display); color: var(--wine-950);
            letter-spacing: -.02em; margin-bottom: 20px;
        }
        .section-title .icon-circle {
            display: grid; place-items: center; width: 34px; height: 34px;
            border-radius: 10px; flex-shrink: 0;
            background: linear-gradient(135deg, var(--wine-950), var(--wine-700));
            color: var(--rose); font-size: 15px;
            box-shadow: 0 3px 10px rgba(66,11,27,.18);
        }

        /* â”€â”€ Fields â”€â”€ */
        .field { margin-bottom: 18px; }
        .field:last-child { margin-bottom: 0; }
        .field > label {
            display: block; margin-bottom: 7px;
            font: 700 13.5px/1 var(--font); color: var(--wine-950);
        }
        .field > label .hint {
            font-weight: 400; color: var(--faint); font-size: 12.5px; margin-left: 4px;
        }
        .field-wrap { position: relative; }
        .field-wrap > .fi {
            position: absolute; left: 15px; top: 50%; transform: translateY(-50%);
            color: var(--wine-600); font-size: 16px; pointer-events: none;
        }

        input[type="text"], input[type="number"], input[type="datetime-local"],
        textarea, select {
            width: 100%; padding: 13px 16px;
            border: 1.5px solid var(--line); border-radius: 14px;
            font: 500 15px var(--font); color: var(--text); background: #fff;
            transition: border-color .18s, box-shadow .18s;
            -webkit-appearance: none; appearance: none;
        }
        .has-icon { padding-left: 42px; }
        input::placeholder, textarea::placeholder { color: var(--faint); }
        input:focus, textarea:focus, select:focus {
            outline: none; border-color: var(--wine-700);
            box-shadow: 0 0 0 4px rgba(132,24,58,.12);
        }
        textarea { min-height: 110px; resize: vertical; line-height: 1.6; }

        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }

        /* â”€â”€ Method selector â”€â”€ */
        .method-cards { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .method-card { position: relative; }
        .method-card input[type="radio"] { position: absolute; opacity: 0; pointer-events: none; }
        .method-card label {
            display: flex; flex-direction: column; align-items: center; gap: 8px;
            padding: 22px 16px; border: 2px solid var(--line); border-radius: 16px;
            cursor: pointer; text-align: center; background: #fff;
            transition: border-color .18s, box-shadow .18s, background .18s;
        }
        .method-card label i {
            font-size: 28px; color: var(--wine-600); transition: color .18s;
        }
        .method-card label .method-name {
            font: 700 15px var(--font); color: var(--wine-950);
        }
        .method-card label .method-desc {
            font: 400 12.5px var(--font); color: var(--faint); line-height: 1.4;
        }
        .method-card input:checked + label {
            border-color: var(--wine-700); background: var(--wine-100);
            box-shadow: 0 0 0 4px rgba(132,24,58,.1);
        }
        .method-card input:checked + label i { color: var(--wine-900); }

        /* â”€â”€ Stock info â”€â”€ */
        .stock-info {
            margin-top: 10px; padding: 12px 16px;
            background: var(--wine-100); border: 1px solid var(--wine-200); border-radius: var(--r-sm);
            color: var(--muted); font-size: 13.5px; line-height: 1.6;
        }
        .stock-info strong { color: var(--wine-900); }

        /* â”€â”€ Checkbox â”€â”€ */
        .checkbox-field {
            display: flex; gap: 12px; align-items: flex-start;
            padding: 16px 18px; border-radius: 14px;
            background: var(--wine-50); border: 1px solid var(--line);
        }
        .checkbox-field input[type="checkbox"] {
            width: 20px; height: 20px; margin-top: 2px; flex-shrink: 0;
            accent-color: var(--wine-700); cursor: pointer;
        }
        .checkbox-field label {
            margin: 0; font: 500 14px/1.6 var(--font); color: var(--text); cursor: pointer;
        }

        /* â”€â”€ Actions â”€â”€ */
        .form-actions { padding: 24px 32px; background: var(--wine-50); }
        .btn-submit {
            width: 100%; padding: 15px; border: none; border-radius: 999px;
            background: linear-gradient(135deg, var(--wine-900) 0%, var(--wine-700) 100%);
            color: #fff; font: 700 16px/1 var(--font); cursor: pointer;
            box-shadow: 0 8px 24px rgba(66,11,27,.28);
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
            display: flex; align-items: center; justify-content: center; gap: 8px;
        }
        .btn-submit:hover {
            background: linear-gradient(135deg, var(--wine-800), var(--wine-600));
            transform: translateY(-2px); box-shadow: 0 14px 32px rgba(66,11,27,.35);
        }
        .btn-submit:active { transform: translateY(0); }
        .btn-cancel {
            display: block; text-align: center; margin-top: 14px;
            color: var(--muted); text-decoration: none; font: 600 14px var(--font);
            transition: color .18s;
        }
        .btn-cancel:hover { color: var(--wine-900); text-decoration: underline; }

        /* â”€â”€ Responsive â”€â”€ */
        @media (max-width: 700px) {
            .row, .method-cards { grid-template-columns: 1fr; }
            .form-section { padding: 22px 20px; }
            .form-actions { padding: 20px; }
            .navbar { padding: 0 16px; }
            .page-wrap { padding: 24px 0 60px; }
        }
    </style>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<!-- â•â• Navbar â•â• -->
<nav class="navbar">
    <a href="dashboard.php" class="nav-brand">
        <span class="nav-brand-mark">S+</span>
        SANTAP<span class="nav-brand-plus">+</span>
    </a>
    <div class="nav-links">
        <a href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="food_create.php"><i class="bi bi-plus-circle"></i> Tambah</a>
        <a href="profile.php"><i class="bi bi-gear"></i> Profil</a>
        <a href="../auth/logout.php" class="nav-logout"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
</nav>

<main class="page-wrap">

    <!-- breadcrumb -->
    <div class="breadcrumb">
        <a href="dashboard.php">Dashboard</a>
        <i class="bi bi-chevron-right"></i>
        <span><?= $editMode ? "Edit Makanan" : "Tambah Makanan" ?></span>
    </div>

    <!-- header -->
    <div class="page-header">
        <div class="eyebrow">
            <i class="bi bi-<?= $editMode ? 'pencil-square' : 'plus-circle' ?>"></i>
            <?= $editMode ? "Mode Edit" : "Makanan Baru" ?>
        </div>
        <h1><?= $editMode ? "Edit Makanan" : "Tambah Makanan Surplus" ?></h1>
        <p><?= $editMode
            ? "Perbarui informasi makanan surplus yang sudah terdaftar."
            : "Bagikan makanan berlebih dari restoran kamu agar bisa diselamatkan." ?></p>
    </div>


    <!-- edit mode info -->
    <?php if ($editMode): ?>
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i>
            <div><strong>Mode Edit</strong><br>Data makanan akan diperbarui tanpa menghilangkan reservasi yang sudah dibuat.</div>
        </div>
    <?php endif; ?>

    <!-- alert messages -->
    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= e($messageType) ?>">
            <i class="bi bi-<?= $messageType === 'error' ? 'exclamation-triangle' : 'check-circle-fill' ?>"></i>
            <?= e($message) ?>
        </div>
    <?php endif; ?>


    <!-- â•â• Form â•â• -->
    <form method="POST">
        <?= csrfField() ?>

        <div class="form-card">

            <!-- Section 1: Info Dasar -->
            <div class="form-section">
                <div class="section-title">
                    <span class="icon-circle"><i class="bi bi-egg-fried"></i></span>
                    Informasi Makanan
                </div>

                <div class="field">
                    <label for="f-name">Nama makanan <span class="hint">*wajib</span></label>
                    <div class="field-wrap">
                        <i class="bi bi-tag fi"></i>
                        <input
                            id="f-name" type="text" name="name" class="has-icon"
                            placeholder="Contoh: Nasi Ayam Geprek"
                            value="<?= e($formName) ?>" required
                        >
                    </div>
                </div>

                <div class="field">
                    <label for="f-desc">Deskripsi <span class="hint">(opsional)</span></label>
                    <textarea
                        id="f-desc" name="description"
                        placeholder="Jelaskan makanan secara singkat, misalnya bahan utama atau kondisi penyimpanan..."
                    ><?= e($formDescription) ?></textarea>
                </div>

                <div class="field">
                    <label for="f-category">Kategori</label>
                    <div class="field-wrap">
                        <i class="bi bi-grid fi"></i>
                        <select id="f-category" name="category_id" class="has-icon">
                            <option value="">Pilih kategori</option>
                            <?php foreach ($categories as $category): ?>
                                <option
                                    value="<?= e($category["id"]) ?>"
                                    <?= (string) $formCategory === (string) $category["id"] ? "selected" : "" ?>
                                ><?= e($category["name"]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Section 2: Harga & Metode -->
            <div class="form-section">
                <div class="section-title">
                    <span class="icon-circle"><i class="bi bi-cash-coin"></i></span>
                    Harga &amp; Metode
                </div>

                <div class="field">
                    <label>Metode distribusi</label>
                    <div class="method-cards">
                        <div class="method-card">
                            <input type="radio" id="method-free" name="method" value="free"
                                <?= $formMethod === "free" ? "checked" : "" ?>>
                            <label for="method-free">
                                <i class="bi bi-gift"></i>
                                <span class="method-name">Gratis</span>
                                <span class="method-desc">Tidak ada biaya untuk penerima</span>
                            </label>
                        </div>
                        <div class="method-card">
                            <input type="radio" id="method-paid" name="method" value="paid"
                                <?= $formMethod === "paid" ? "checked" : "" ?>>
                            <label for="method-paid">
                                <i class="bi bi-cash-stack"></i>
                                <span class="method-name">Berbayar</span>
                                <span class="method-desc">Dengan harga diskon / rescue price</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="field">
                        <label for="f-original">Harga normal <span class="hint">(Rp)</span></label>
                        <div class="field-wrap">
                            <i class="bi bi-currency-dollar fi"></i>
                            <input
                                id="f-original" type="number" name="original_price" class="has-icon"
                                min="0" step="100"
                                value="<?= e($formOriginalPrice) ?>"
                            >
                        </div>
                    </div>
                    <div class="field">
                        <label for="f-rescue">Harga rescue <span class="hint">(Rp)</span></label>
                        <div class="field-wrap">
                            <i class="bi bi-tag-fill fi"></i>
                            <input
                                id="f-rescue" type="number" name="rescue_price" class="has-icon"
                                min="0" step="100"
                                value="<?= e($formRescuePrice) ?>"
                            >
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Stok & Waktu -->
            <div class="form-section">
                <div class="section-title">
                    <span class="icon-circle"><i class="bi bi-clock-history"></i></span>
                    Stok &amp; Waktu Pickup
                </div>

                <div class="field">
                    <label for="f-qty">Jumlah makanan <span class="hint">*wajib (porsi)</span></label>
                    <div class="field-wrap">
                        <i class="bi bi-box-seam fi"></i>
                        <input
                            id="f-qty" type="number" name="quantity" class="has-icon"
                            min="1" placeholder="Contoh: 10"
                            value="<?= e($formQuantity) ?>" required
                        >
                    </div>
                </div>

                <?php if ($editMode && $food): ?>
                    <?php $usedQuantity = (int) $food["quantity"] - (int) $food["available_quantity"]; ?>
                    <div class="stock-info">
                        <strong><i class="bi bi-info-circle"></i> Stok sudah dipesan:</strong>
                        <?= $usedQuantity ?> porsi
                        <?php if ($usedQuantity > 0): ?>
                            <br>Jumlah makanan tidak dapat diatur kurang dari <?= $usedQuantity ?> porsi.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="row" style="margin-top:18px;">
                    <div class="field">
                        <label for="f-start">Mulai pickup <span class="hint">*wajib</span></label>
                        <div class="field-wrap">
                            <input
                                id="f-start" type="datetime-local" name="pickup_start"
                                value="<?= e($formPickupStart) ?>" required
                            >
                        </div>
                    </div>
                    <div class="field">
                        <label for="f-end">Batas pickup <span class="hint">*wajib</span></label>
                        <div class="field-wrap">
                            <input
                                id="f-end" type="datetime-local" name="pickup_end"
                                value="<?= e($formPickupEnd) ?>" required
                            >
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4: Konfirmasi -->
            <div class="form-section">
                <div class="section-title">
                    <span class="icon-circle"><i class="bi bi-shield-check"></i></span>
                    Konfirmasi
                </div>

                <div class="checkbox-field">
                    <input
                        type="checkbox" id="f-suitable" name="suitable" value="1"
                        <?= $formSuitable ? "checked" : "" ?>
                    >
                    <label for="f-suitable">
                        Saya menyatakan makanan ini layak ditawarkan sesuai prosedur
                        keamanan makanan restoran saya dan memenuhi standar kualitas yang baik.
                    </label>
                </div>
            </div>

            <!-- Submit -->
            <div class="form-actions">
                <button type="submit" class="btn-submit">
                    <i class="bi bi-<?= $editMode ? 'check-circle' : 'plus-lg' ?>"></i>
                    <?= $editMode ? "Simpan Perubahan" : "Tambahkan Makanan" ?>
                </button>

                <?php if ($editMode): ?>
                    <a href="dashboard.php" class="btn-cancel">Batal, kembali ke dashboard</a>
                <?php endif; ?>
            </div>

        </div><!-- /.form-card -->
    </form>

</main>

</body>

</html>

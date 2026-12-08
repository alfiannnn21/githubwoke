<?php

date_default_timezone_set("Asia/Jakarta");

require_once "config/database.php";

$user = $_SESSION["user"] ?? null;


/* =========================
   JUMLAH NOTIFIKASI BELUM DIBACA
========================= */

$unreadNotifications = 0;

if ($user && $user["role"] === "user") {

    try {

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM notifications
             WHERE user_id = ?
             AND is_read = 0"
        );

        $stmt->execute([
            $user["id"]
        ]);

        $unreadNotifications = (int) $stmt->fetchColumn();

    } catch (PDOException $e) {

        $unreadNotifications = 0;

    }
}


/* =========================
   FILTER & SEARCH
========================= */

$search = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");


/* =========================
   DATA
========================= */

$foods = [];
$categories = [];

try {

    /* =========================
       KATEGORI
    ========================= */

    $stmt = $pdo->query(
        "SELECT *
         FROM categories
         ORDER BY name ASC"
    );

    $categories = $stmt->fetchAll();


    /* =========================
       MAKANAN AKTIF
    ========================= */

    $sql = "
        SELECT
            foods.*,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            restaurants.image AS restaurant_image,
            restaurants.logo AS restaurant_logo,
            categories.name AS category_name,
            (SELECT COALESCE(AVG(rating), 0) FROM ratings WHERE restaurant_id = restaurants.id) AS avg_rating,
            (SELECT COUNT(*) FROM ratings WHERE restaurant_id = restaurants.id) AS rating_count

        FROM foods

        INNER JOIN restaurants
            ON foods.restaurant_id = restaurants.id

        LEFT JOIN categories
            ON foods.category_id = categories.id

        WHERE foods.status = 'active'

        AND foods.available_quantity > 0

        AND restaurants.status = 'approved'

        AND foods.pickup_end > NOW()
    ";

    $params = [];


    /* =========================
       SEARCH
    ========================= */

    if ($search !== "") {

        $sql .= "
            AND (
                foods.name LIKE ?
                OR restaurants.name LIKE ?
                OR foods.description LIKE ?
            )
        ";

        $keyword = "%" . $search . "%";

        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }


    /* =========================
       CATEGORY
    ========================= */

    if ($category !== "") {

        $sql .= "
            AND categories.id = ?
        ";

        $params[] = $category;
    }


    $sql .= "
        ORDER BY foods.created_at DESC
        LIMIT 12
    ";


    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $foods = $stmt->fetchAll();


} catch (PDOException $e) {

    $foods = [];
    $categories = [];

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
        SANTAP+ | Selamatkan Makanan
    </title>


    <!-- GOOGLE FONT -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap"
        rel="stylesheet"
    >


    <!-- BOOTSTRAP ICON -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >


    <!-- CSS UTAMA -->

    <link
        rel="stylesheet"
        href="assets/css/style.css"
    >


    <!-- CSS NOTIFIKASI -->

    <style>

        .notification-link {
            position: relative !important;

            display: inline-flex !important;

            align-items: center;
            justify-content: center;

            width: 40px;
            height: 40px;

            padding: 0 !important;

            color: #420b1b !important;

            text-decoration: none;

            font-size: 19px;

            border-radius: 50%;

            transition: .2s ease;
        }


        .notification-link:hover {
            background: #fcecee;
        }


        .notification-link i {
            line-height: 1;
        }


        .notification-badge {
            position: absolute;

            top: -2px;
            right: -4px;

            min-width: 18px;
            height: 18px;

            padding: 0 5px;

            border-radius: 999px;

            background: #e76f8a;

            color: #ffffff;

            border: 2px solid #ffffff;

            display: flex;

            align-items: center;
            justify-content: center;

            font-size: 10px;

            font-weight: 800;

            line-height: 1;
        }


        @media (max-width: 850px) {

            .notification-link {

                width: auto;
                height: auto;

                justify-content: flex-start;

                padding: 10px !important;

                border-radius: 10px;

            }


            .notification-badge {

                top: 4px;
                left: 25px;
                right: auto;

            }

        }

    </style>

</head>


<body>


<!-- ==================================================
     NAVBAR
================================================== -->

<header class="site-header">

    <div class="container nav-wrap">


        <!-- BRAND -->

        <a
            href="index.php"
            class="brand"
        >

            <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
            <span class="brand-mark" style="display:none;">
                S+
            </span>

            <span>
                SANTAP<span class="brand-plus">+</span>
            </span>

        </a>


        <!-- MOBILE MENU -->

        <button
            class="menu-toggle"
            id="menuToggle"
            type="button"
        >

            <i class="bi bi-list"></i>

        </button>


        <!-- NAVIGATION -->

        <nav
            class="main-nav"
            id="mainNav"
        >


            <a href="#makanan">
                Cari Makanan
            </a>


            <a href="#cara-kerja">
                Cara Kerja
            </a>


            <?php if ($user): ?>


                <!-- USER -->

                <?php if ($user["role"] === "user"): ?>


                    <a href="user/dashboard.php">
                        Dashboard
                    </a>


                    <a href="user/reservations.php">
                        Reservasi
                    </a>


                    <!-- NOTIFIKASI -->

                    <a
                        href="user/notifications.php"
                        class="notification-link"
                        title="Notifikasi"
                    >

                        <i class="bi bi-bell"></i>


                        <?php if ($unreadNotifications > 0): ?>

                            <span class="notification-badge">

                                <?= $unreadNotifications > 99
                                    ? "99+"
                                    : $unreadNotifications; ?>

                            </span>

                        <?php endif; ?>


                    </a>


                <!-- RESTAURANT -->

                <?php elseif ($user["role"] === "restaurant"): ?>


                    <a href="restaurant/dashboard.php">
                        Dashboard
                    </a>


                <!-- ADMIN -->

                <?php elseif ($user["role"] === "admin"): ?>


                    <a href="admin/dashboard.php">
                        Dashboard
                    </a>


                <?php endif; ?>


                <a
                    href="auth/logout.php"
                    class="nav-login"
                >

                    Logout

                </a>


            <?php else: ?>


                <a
                    href="auth/login.php"
                    class="nav-login"
                >

                    Masuk

                </a>


                <a
                    href="auth/register.php"
                    class="nav-cta"
                >

                    Daftar

                </a>


            <?php endif; ?>


        </nav>

    </div>

</header>



<!-- ==================================================
     HERO
================================================== -->

<section class="hero">

    <div class="container hero-grid">


        <div class="hero-content">


            <div class="eyebrow">

                <i class="bi bi-leaf"></i>

                Food Rescue Platform

            </div>


            <h1>

                Makanan berlebih
                <span>jangan berakhir sia-sia.</span>

            </h1>


            <p>

                SANTAP+ membantu restoran
                menyalurkan makanan surplus
                kepada orang yang membutuhkannya
                sebelum terbuang.

            </p>


            <div class="hero-actions">


                <a
                    href="#makanan"
                    class="btn btn-primary"
                >

                    <i class="bi bi-search"></i>

                    Cari Makanan

                </a>


                <?php if (!$user): ?>


                    <a
                        href="auth/register.php"
                        class="btn btn-outline"
                    >

                        Jadi Partner Restoran

                    </a>


                <?php elseif ($user["role"] === "restaurant"): ?>


                    <a
                        href="restaurant/food_create.php"
                        class="btn btn-outline"
                    >

                        Tambah Makanan

                    </a>


                <?php endif; ?>


            </div>


            <div class="hero-stats">


                <div>

                    <strong>
                        <?= count($foods); ?>
                    </strong>

                    <span>
                        makanan tersedia
                    </span>

                </div>


                <div>

                    <strong>
                        <?= count($categories); ?>
                    </strong>

                    <span>
                        kategori makanan
                    </span>

                </div>


                <div>

                    <strong>
                        24/7
                    </strong>

                    <span>
                        platform aktif
                    </span>

                </div>


            </div>


        </div>



        <div class="hero-visual">


            <div class="hero-card">


                <div class="hero-card-top">

                    <span class="live-badge">

                        <i class="bi bi-circle-fill"></i>

                        LIVE

                    </span>


                    <span>
                        Food Rescue
                    </span>

                </div>


                <div class="food-preview">
                    <img
                        src="https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=160&auto=format&fit=crop&q=80"
                        alt="Makanan Surplus"
                        class="food-preview-img"
                    >
                    <div>
                        <span>Makanan surplus segar</span>
                        <strong>Siap diselamatkan!</strong>
                    </div>
                </div>


                <div class="preview-info">


                    <div>

                        <span>
                            Harga rescue
                        </span>

                        <strong>
                            Mulai dari Rp0
                        </strong>

                    </div>


                    <div>

                        <span>
                            Pickup
                        </span>

                        <strong>
                            Hari ini
                        </strong>

                    </div>


                </div>


                <div class="preview-bar">

                    <span></span>

                </div>


                <small>

                    Setiap porsi yang diselamatkan
                    berarti satu porsi lebih sedikit
                    yang terbuang.

                </small>


            </div>


            <div class="floating-card floating-one">

                <i class="bi bi-heart-fill"></i>

                <div>

                    <strong>
                        Food Saved
                    </strong>

                    <span>
                        Bersama kita
                    </span>

                </div>

            </div>


            <div class="floating-card floating-two">

                <i class="bi bi-recycle"></i>

                <div>

                    <strong>
                        Kurangi Limbah
                    </strong>

                    <span>
                        Mulai dari makanan
                    </span>

                </div>

            </div>


        </div>

    </div>

</section>



<!-- ==================================================
     MAKANAN
================================================== -->

<section
    class="food-section"
    id="makanan"
>

    <div class="container">


        <div class="section-heading">


            <div>

                <span class="section-label">
                    TEMUKAN MAKANAN
                </span>

                <h2>
                    Makanan yang bisa
                    kamu selamatkan
                </h2>

            </div>


            <p>

                Temukan makanan surplus
                dari restoran di sekitarmu.

            </p>


        </div>



        <!-- SEARCH -->

        <form
            method="GET"
            action="index.php"
            class="search-box"
        >


            <div class="search-input">

                <i class="bi bi-search"></i>

                <input
                    type="text"
                    name="search"
                    value="<?= e($search); ?>"
                    placeholder="Cari makanan atau restoran..."
                >

            </div>


            <button
                type="submit"
                class="search-button"
            >

                Cari

            </button>


        </form>



        <!-- FILTER -->

        <div class="filter-row">


            <a
                href="index.php#makanan"
                class="filter-chip <?= $category === "" ? "active" : ""; ?>"
            >

                Semua

            </a>


            <?php foreach ($categories as $cat): ?>


                <a
                    href="index.php?category=<?= e($cat["id"]); ?>#makanan"
                    class="filter-chip <?= $category == $cat["id"] ? "active" : ""; ?>"
                >

                    <?= e($cat["name"]); ?>

                </a>


            <?php endforeach; ?>


        </div>



        <!-- FOOD GRID -->

        <?php if (count($foods) > 0): ?>


            <div class="food-grid">


                <?php foreach ($foods as $food): ?>


                    <article class="food-card">


                        <div class="food-image food-blend">
                            <?php
                                $foodImg = getFoodImage($food["category_name"] ?? '', $food["name"] ?? '', $food["image"] ?? null);
                                $building = getRestaurantBuilding($food["restaurant_image"] ?? null);
                                $logo = getRestaurantLogo($food["restaurant_logo"] ?? null, $food["restaurant_name"] ?? "Resto");
                            ?>
                            <img class="blend-building" src="<?= e($building); ?>" alt="Bangunan restoran" loading="lazy">
                            <img class="blend-food" src="<?= e($foodImg); ?>" alt="<?= e($food["name"]); ?>" loading="lazy">
                            <img class="blend-logo" src="<?= e($logo); ?>" alt="Logo restoran">
                            <span class="food-badge <?= $food["method"] === "free" ? "food-badge-free" : "food-badge-paid" ?>">
                                <?= $food["method"] === "free" ? "GRATIS" : "RESCUE PRICE"; ?>
                            </span>
                        </div>



                        <div class="food-body">


                            <div class="food-category">

                                <?= e(
                                    $food["category_name"]
                                    ?? "Lainnya"
                                ); ?>

                            </div>


                            <h3>

                                <?= e(
                                    $food["name"]
                                ); ?>

                            </h3>


                            <p class="restaurant-name">
                                <i class="bi bi-shop"></i>
                                <?= e($food["restaurant_name"]); ?>
                            </p>
                            <?= starsHtml($food["avg_rating"] ?? 0, (int) ($food["rating_count"] ?? 0)); ?>


                            <p class="food-location">

                                <i class="bi bi-geo-alt"></i>

                                <?= e(
                                    $food["restaurant_address"]
                                ); ?>

                            </p>


                            <div class="food-meta">


                                <div>

                                    <span>
                                        Harga
                                    </span>


                                    <strong>

                                        <?php if (
                                            $food["method"] === "free"
                                        ): ?>

                                            GRATIS

                                        <?php else: ?>

                                            Rp
                                            <?= number_format(
                                                $food["rescue_price"],
                                                0,
                                                ",",
                                                "."
                                            ); ?>

                                        <?php endif; ?>

                                    </strong>

                                </div>


                                <div>

                                    <span>
                                        Stok
                                    </span>


                                    <strong>

                                        <?= e(
                                            $food["available_quantity"]
                                        ); ?>

                                        porsi

                                    </strong>

                                </div>


                            </div>


                            <div class="pickup-info">

                                <i class="bi bi-clock"></i>

                                Pickup sampai

                                <?= date(
                                    "H:i",
                                    strtotime(
                                        $food["pickup_end"]
                                    )
                                ); ?>

                            </div>


                            <a
                                href="user/detail.php?id=<?= e($food["id"]); ?>"
                                class="food-button"
                            >

                                Lihat Detail

                                <i class="bi bi-arrow-right"></i>

                            </a>


                        </div>


                    </article>


                <?php endforeach; ?>


            </div>


        <?php else: ?>


            <div class="empty-food">


                <div class="empty-icon">

                    <i class="bi bi-basket"></i>

                </div>


                <h3>
                    Belum ada makanan tersedia
                </h3>


                <p>

                    Coba gunakan kata kunci lain
                    atau pilih kategori berbeda.

                </p>


                <a
                    href="index.php#makanan"
                    class="btn btn-primary"
                >

                    Lihat Semua

                </a>


            </div>


        <?php endif; ?>


    </div>

</section>



<!-- ==================================================
     CARA KERJA
================================================== -->

<section
    class="how-section"
    id="cara-kerja"
>

    <div class="container">


        <div class="section-heading centered">


            <div>

                <span class="section-label">
                    CARA KERJA
                </span>

                <h2>
                    Semudah menyelamatkan
                    satu porsi makanan
                </h2>

            </div>


            <p>

                Dari restoran ke meja makan,
                semuanya dilakukan melalui SANTAP+.

            </p>


        </div>



        <div class="steps">


            <div class="step-card">

                <div class="step-number">
                    01
                </div>

                <i class="bi bi-search step-icon"></i>

                <h3>
                    Cari
                </h3>

                <p>
                    Temukan makanan surplus
                    yang tersedia dari restoran.
                </p>

            </div>


            <div class="step-card">

                <div class="step-number">
                    02
                </div>

                <i class="bi bi-hand-index-thumb step-icon"></i>

                <h3>
                    Reservasi
                </h3>

                <p>
                    Pilih jumlah makanan dan
                    lakukan reservasi.
                </p>

            </div>


            <div class="step-card">

                <div class="step-number">
                    03
                </div>

                <i class="bi bi-qr-code step-icon"></i>

                <h3>
                    Dapatkan Kode
                </h3>

                <p>
                    Simpan QR atau kode pickup
                    dari reservasi kamu.
                </p>

            </div>


            <div class="step-card">

                <div class="step-number">
                    04
                </div>

                <i class="bi bi-bag-check step-icon"></i>

                <h3>
                    Ambil
                </h3>

                <p>
                    Datang ke restoran dan
                    tunjukkan kode pickup.
                </p>

            </div>


        </div>

    </div>

</section>



<!-- ==================================================
     RESTAURANT CTA
================================================== -->

<section class="restaurant-cta">

    <div class="container">

        <div class="cta-box">


            <div>

                <span class="section-label">
                    UNTUK RESTORAN
                </span>


                <h2>
                    Jangan biarkan makanan
                    berlebih menjadi sampah.
                </h2>


                <p>

                    Jadikan makanan surplus
                    sebagai kesempatan untuk
                    membantu lebih banyak orang
                    sekaligus mengurangi food waste.

                </p>

            </div>


            <?php if (!$user || $user["role"] !== "restaurant"): ?>


                <a
                    href="auth/register.php"
                    class="btn btn-light"
                >

                    Daftar sebagai Restoran

                    <i class="bi bi-arrow-right"></i>

                </a>


            <?php else: ?>


                <a
                    href="restaurant/food_create.php"
                    class="btn btn-light"
                >

                    Tambah Makanan

                    <i class="bi bi-arrow-right"></i>

                </a>


            <?php endif; ?>


        </div>

    </div>

</section>



<!-- ==================================================
     IMPACT
================================================== -->

<section class="impact-section">

    <div class="container">

        <div class="impact-grid">


            <div>

                <span class="section-label">
                    DAMPAK SANTAP+
                </span>


                <h2>
                    Setiap makanan
                    yang terselamatkan
                    punya arti.
                </h2>


                <p>

                    SANTAP+ dibangun untuk
                    mempertemukan makanan
                    surplus dengan orang yang
                    masih bisa memanfaatkannya.

                </p>

            </div>


            <div class="impact-number">

                <strong>
                    0
                </strong>

                <span>
                    porsi terselamatkan
                </span>

            </div>


            <div class="impact-number">

                <strong>
                    <?= count($foods); ?>
                </strong>

                <span>
                    makanan tersedia
                </span>

            </div>


        </div>

    </div>

</section>



<!-- ==================================================
     FINAL CTA
================================================== -->

<section class="final-cta">

    <div class="container">


        <h2>
            Yuk, selamatkan makanan
            mulai hari ini.
        </h2>


        <p>

            Satu reservasi kecil bisa
            menjadi satu makanan yang
            tidak terbuang.

        </p>


        <a
            href="#makanan"
            class="btn btn-primary"
        >

            Mulai Cari Makanan

            <i class="bi bi-arrow-down"></i>

        </a>


    </div>

</section>



<!-- ==================================================
     FOOTER
================================================== -->

<footer class="footer">

    <div class="container footer-grid">


        <div>

            <div class="brand footer-brand">

                <span class="brand-mark">
                    S+
                </span>

                <span>
                    SANTAP<span class="brand-plus">+</span>
                </span>

            </div>


            <p>

                Selamatkan makanan.
                Kurangi pemborosan.
                Ciptakan dampak.

            </p>

        </div>


        <div>

            <h4>
                SANTAP+
            </h4>

            <a href="#makanan">
                Cari Makanan
            </a>

            <a href="#cara-kerja">
                Cara Kerja
            </a>

        </div>


        <div>

            <h4>
                Akun
            </h4>


            <?php if ($user): ?>


                <a href="user/dashboard.php">
                    Dashboard
                </a>


                <?php if ($user["role"] === "user"): ?>

                    <a href="user/notifications.php">
                        Notifikasi
                    </a>

                <?php endif; ?>


                <a href="auth/logout.php">
                    Logout
                </a>


            <?php else: ?>


                <a href="auth/login.php">
                    Masuk
                </a>


                <a href="auth/register.php">
                    Daftar
                </a>


            <?php endif; ?>


        </div>


    </div>


    <div class="footer-bottom">

        <div class="container">

            © <?= date("Y"); ?> SANTAP+.
            Selamatkan makanan,
            kurangi pemborosan.

        </div>

    </div>

</footer>



<script src="assets/js/app.js"></script>


</body>

</html>
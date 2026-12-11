<?php
date_default_timezone_set("Asia/Jakarta");
require_once "config/database.php";

$search   = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");

$foods = [];
$categories = [];

try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

    $sql = "SELECT foods.*, restaurants.name AS restaurant_name,
                   restaurants.address AS restaurant_address,
                   categories.name AS category_name
            FROM foods
            INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
            LEFT JOIN categories ON foods.category_id = categories.id
            WHERE foods.status = 'active'
              AND foods.available_quantity > 0
              AND restaurants.status = 'approved'
              AND foods.pickup_end > NOW()";
    $params = [];

    if ($search !== "") {
        $sql .= " AND (foods.name LIKE ? OR restaurants.name LIKE ? OR foods.description LIKE ?)";
        array_push($params, "%$search%", "%$search%", "%$search%");
    }
    if ($category !== "") {
        $sql .= " AND categories.id = ?";
        $params[] = $category;
    }

    $stmt = $pdo->prepare($sql . " ORDER BY foods.created_at DESC LIMIT 12");
    $stmt->execute($params);
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    // halaman tetap tampil, hanya daftar makanan yang kosong
}

$base = "";
$pageTitle = "Selamatkan Makanan";
include "partials/header.php";
?>

<section class="hero">
    <div class="container">
        <h1>Makanan berlebih tidak harus berakhir di tempat sampah.</h1>
        <p>SANTAP+ menghubungkan restoran yang punya makanan surplus dengan orang yang mau mengambilnya, gratis atau dengan harga rescue.</p>

        <form method="GET" action="index.php#makanan">
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari makanan atau restoran">
            <button class="btn" type="submit">Cari</button>
        </form>
    </div>
</section>

<main class="container" id="makanan">
    <h2>Makanan tersedia</h2>

    <div class="chips">
        <a href="index.php#makanan" class="<?= $category === "" ? "active" : "" ?>">Semua</a>
        <?php foreach ($categories as $c): ?>
            <a href="index.php?category=<?= e($c["id"]) ?>#makanan" class="<?= $category == $c["id"] ? "active" : "" ?>">
                <?= e($c["name"]) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($foods): ?>
        <div class="grid">
            <?php foreach ($foods as $f): ?>
                <article class="card food">
                    <?php if (!empty($f["image"])): ?>
                        <img src="<?= e($f["image"]) ?>" alt="<?= e($f["name"]) ?>">
                    <?php else: ?>
                        <div class="noimg"></div>
                    <?php endif; ?>

                    <div class="body">
                        <span class="muted"><?= e($f["category_name"] ?? "Lainnya") ?></span>
                        <h3><?= e($f["name"]) ?></h3>
                        <small><?= e($f["restaurant_name"]) ?> · <?= e($f["restaurant_address"]) ?></small>
                        <small>Sisa <?= e($f["available_quantity"]) ?> porsi · pickup sampai <?= date("H:i", strtotime($f["pickup_end"])) ?></small>

                        <div class="price">
                            <?= $f["method"] === "free" ? "Gratis" : "Rp " . number_format($f["rescue_price"], 0, ",", ".") ?>
                        </div>
                        <a class="btn outline" style="margin-top:12px" href="user/detail.php?id=<?= e($f["id"]) ?>">Lihat detail</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card">
            <h3>Belum ada makanan yang cocok</h3>
            <p class="muted">Coba kata kunci lain atau pilih kategori berbeda.</p>
            <a class="btn" href="index.php#makanan">Lihat semua</a>
        </div>
    <?php endif; ?>

    <hr>

    <h2 id="cara-kerja">Cara kerja</h2>
    <ol class="steps">
        <li><h3>Cari</h3><p class="muted">Temukan makanan surplus dari restoran terdekat.</p></li>
        <li><h3>Reservasi</h3><p class="muted">Pilih jumlah porsi lalu buat reservasi.</p></li>
        <li><h3>Dapatkan kode</h3><p class="muted">Simpan kode pickup dari reservasimu.</p></li>
        <li><h3>Ambil</h3><p class="muted">Datang ke restoran dan tunjukkan kodenya.</p></li>
    </ol>

    <?php if (!isset($_SESSION["user"])): ?>
        <hr>
        <div class="card">
            <h2>Punya restoran?</h2>
            <p class="muted">Salurkan makanan sisa hari ini ke orang yang membutuhkan, bukan ke tempat sampah.</p>
            <a class="btn" href="auth/register.php">Daftar sebagai restoran</a>
        </div>
    <?php endif; ?>
</main>

<?php include "partials/footer.php"; ?>

<?php

require_once "../config/database.php";
require_once "../config/csrf.php";

$message = "";
$messageType = "";
$selectedRole = $_POST["role"] ?? "user";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $name     = trim($_POST["name"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role     = $_POST["role"] ?? "user";

    $restoName  = trim($_POST["resto_name"] ?? "");
    $ownerName  = trim($_POST["owner_name"] ?? "");
    $phone      = trim($_POST["phone"] ?? "");
    $city       = trim($_POST["city"] ?? "");
    $address    = trim($_POST["address"] ?? "");
    $openHours  = trim($_POST["open_hours"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($name === "" || $email === "" || $password === "") {
        $message = "Semua data akun wajib diisi.";
        $messageType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Format email tidak valid.";
        $messageType = "error";
    } elseif (strlen($password) < 6) {
        $message = "Password minimal 6 karakter.";
        $messageType = "error";
    } elseif (!in_array($role, ["user", "restaurant"], true)) {
        $message = "Role tidak valid.";
        $messageType = "error";
    } elseif ($role === "restaurant" && ($restoName === "" || $address === "" || $city === "" || $phone === "")) {
        $message = "Nama restoran, alamat, kota, dan telepon wajib diisi.";
        $messageType = "error";
        $selectedRole = "restaurant";
    } else {
        try {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);

            if ($check->fetch()) {
                $message = "Email sudah terdaftar.";
                $messageType = "error";
            } else {
                $pdo->beginTransaction();
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)"
                );
                $stmt->execute([$name, $email, $hashedPassword, $role]);
                $userId = (int) $pdo->lastInsertId();

                if ($role === "restaurant") {
                    $logoName = saveUploadedImage($_FILES["logo"] ?? ["error" => UPLOAD_ERR_NO_FILE], "restaurants", "logo");
                    $buildingName = saveUploadedImage($_FILES["building"] ?? ["error" => UPLOAD_ERR_NO_FILE], "restaurants", "building");

                    $restaurant = $pdo->prepare(
                        "INSERT INTO restaurants
                        (user_id, name, owner_name, description, address, city, phone, open_hours, image, logo, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
                    );
                    $restaurant->execute([
                        $userId,
                        $restoName,
                        $ownerName !== "" ? $ownerName : $name,
                        $description !== "" ? $description : null,
                        $address,
                        $city,
                        $phone,
                        $openHours !== "" ? $openHours : null,
                        $buildingName,
                        $logoName,
                    ]);
                    $message = "Pendaftaran restoran lengkap terkirim. Akun menunggu verifikasi admin sebelum dashboard bisa dibuka.";
                } else {
                    $message = "Pendaftaran berhasil. Silakan login.";
                }

                $pdo->commit();
                $messageType = "success";
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $messageType = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar | SANTAP+</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-page">
<div class="auth-wrap">
    <aside class="auth-side">
        <a class="brand" href="../index.php">
            <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
            <span class="brand-mark" style="display:none;">S+</span>
            <span>SANTAP<span class="brand-plus">+</span></span>
        </a>
        <h2>Daftar restoran lewat beberapa tahap yang rapi.</h2>
        <p>Akun pelanggan langsung aktif. Mitra restoran mengisi alamat, foto bangunan, dan logo, lalu menunggu admin.</p>
    </aside>
    <main class="auth-panel">
        <div class="eyebrow">Buat akun</div>
        <h1>Daftar ke SANTAP+</h1>
        <?php if ($message !== ""): ?>
            <div class="alert <?= $messageType === "error" ? "alert-error" : "alert-ok" ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="registerForm">
            <?= csrfField() ?>
            <div class="role-cards">
                <label class="role-card">
                    <input type="radio" name="role" value="user" <?= $selectedRole !== "restaurant" ? "checked" : "" ?>>
                    <span><i class="bi bi-person"></i> Pelanggan</span>
                </label>
                <label class="role-card">
                    <input type="radio" name="role" value="restaurant" <?= $selectedRole === "restaurant" ? "checked" : "" ?>>
                    <span><i class="bi bi-shop"></i> Restoran</span>
                </label>
            </div>

            <div class="wizard-nav resto-only">
                <button type="button" class="step-dot active" data-goto="1">1. Akun</button>
                <button type="button" class="step-dot" data-goto="2">2. Restoran</button>
                <button type="button" class="step-dot" data-goto="3">3. Foto</button>
            </div>

            <section class="wizard-step" data-step="1">
                <label>Nama lengkap<input name="name" required value="<?= e($_POST["name"] ?? "") ?>"></label>
                <label>Email<input type="email" name="email" required value="<?= e($_POST["email"] ?? "") ?>"></label>
                <label>Password<input type="password" name="password" minlength="6" required></label>
                <button type="button" class="btn btn-primary next-step resto-only">Lanjut ke data restoran</button>
            </section>

            <section class="wizard-step resto-only" data-step="2" hidden>
                <label>Nama restoran<input name="resto_name" value="<?= e($_POST["resto_name"] ?? "") ?>"></label>
                <label>Nama pemilik<input name="owner_name" value="<?= e($_POST["owner_name"] ?? "") ?>"></label>
                <label>Telepon<input name="phone" value="<?= e($_POST["phone"] ?? "") ?>"></label>
                <label>Kota<input name="city" value="<?= e($_POST["city"] ?? "") ?>"></label>
                <label>Alamat lengkap<textarea name="address"><?= e($_POST["address"] ?? "") ?></textarea></label>
                <label>Jam operasional<input name="open_hours" placeholder="Contoh: 10.00–22.00" value="<?= e($_POST["open_hours"] ?? "") ?>"></label>
                <label>Deskripsi<textarea name="description"><?= e($_POST["description"] ?? "") ?></textarea></label>
                <div class="wizard-actions">
                    <button type="button" class="btn btn-outline prev-step">Kembali</button>
                    <button type="button" class="btn btn-primary next-step">Lanjut ke foto</button>
                </div>
            </section>

            <section class="wizard-step resto-only" data-step="3" hidden>
                <label>Logo restoran<input type="file" name="logo" accept="image/jpeg,image/png,image/webp"></label>
                <label>Foto bangunan restoran<input type="file" name="building" accept="image/jpeg,image/png,image/webp"></label>
                <p class="muted">Foto membantu admin meninjau pengajuan. Dashboard baru terbuka setelah restoran disetujui.</p>
                <div class="wizard-actions">
                    <button type="button" class="btn btn-outline prev-step">Kembali</button>
                    <button class="btn btn-primary" type="submit">Kirim pengajuan restoran</button>
                </div>
            </section>

            <button class="btn btn-primary user-only" type="submit">Buat akun pelanggan</button>
        </form>
        <p class="muted" style="margin-top:18px">Sudah punya akun? <a href="login.php">Masuk</a></p>
    </main>
</div>
<script>
(function () {
    const form = document.getElementById("registerForm");
    const roleInputs = form.querySelectorAll('input[name="role"]');
    let step = 1;

    function isResto() {
        return form.querySelector('input[name="role"]:checked').value === "restaurant";
    }

    function sync() {
        const resto = isResto();
        document.querySelectorAll(".resto-only").forEach((el) => el.style.display = resto ? "" : "none");
        document.querySelectorAll(".user-only").forEach((el) => el.style.display = resto ? "none" : "");
        form.querySelectorAll(".wizard-step").forEach((panel) => {
            const n = Number(panel.dataset.step);
            if (!resto) {
                panel.hidden = n !== 1;
            } else {
                panel.hidden = n !== step;
            }
        });
        form.querySelectorAll(".step-dot").forEach((dot) => {
            dot.classList.toggle("active", Number(dot.dataset.goto) === step);
        });
        form.querySelector("[name=resto_name]").required = resto;
        form.querySelector("[name=address]").required = resto;
        form.querySelector("[name=city]").required = resto;
        form.querySelector("[name=phone]").required = resto;
    }

    roleInputs.forEach((input) => input.addEventListener("change", () => { step = 1; sync(); }));
    form.querySelectorAll(".next-step").forEach((btn) => btn.addEventListener("click", () => { step = Math.min(3, step + 1); sync(); }));
    form.querySelectorAll(".prev-step").forEach((btn) => btn.addEventListener("click", () => { step = Math.max(1, step - 1); sync(); }));
    form.querySelectorAll(".step-dot").forEach((btn) => btn.addEventListener("click", () => { step = Number(btn.dataset.goto); sync(); }));
    sync();
})();
</script>
</body>
</html>

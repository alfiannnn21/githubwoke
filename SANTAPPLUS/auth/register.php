<?php

require_once "../config/database.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "user";

    if ($name === "" || $email === "" || $password === "") {

        $message = "Semua data wajib diisi.";
        $messageType = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Format email tidak valid.";
        $messageType = "error";

    } elseif (strlen($password) < 6) {

        $message = "Password minimal 6 karakter.";
        $messageType = "error";

    } elseif (!in_array($role, ["user", "restaurant"])) {

        $message = "Role tidak valid.";
        $messageType = "error";

    } else {

        try {

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ?"
            );

            $check->execute([$email]);

            if ($check->fetch()) {

                $message = "Email sudah terdaftar.";
                $messageType = "error";

            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (name, email, password, role)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $hashedPassword,
                    $role
                ]);

                $userId = $pdo->lastInsertId();

                if ($role === "restaurant") {

                    $restaurant = $pdo->prepare(
                        "INSERT INTO restaurants
                        (user_id, name, address, status)
                        VALUES (?, ?, ?, 'pending')"
                    );

                    $restaurant->execute([
                        $userId,
                        $name,
                        "Belum diisi"
                    ]);

                    $message =
                        "Pendaftaran restoran berhasil. " .
                        "Akun menunggu persetujuan admin.";

                } else {

                    $message =
                        "Pendaftaran berhasil. " .
                        "Silakan login.";

                }

                $messageType = "success";
            }

        } catch (PDOException $e) {

            $message = "Terjadi kesalahan pada database.";
            $messageType = "error";

        }
    }
}

$base = "../";
$pageTitle = "Daftar";
include "../partials/header.php";
?>

<main class="auth">
    <div class="card">
        <h1>Buat akun</h1>
        <p class="muted">Daftar untuk mulai menyelamatkan makanan.</p>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType) ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <label for="name">Nama</label>
            <input id="name" type="text" name="name" required>

            <label for="email">Email</label>
            <input id="email" type="email" name="email" placeholder="nama@email.com" required>

            <label for="password">Password</label>
            <input id="password" type="password" name="password" placeholder="Minimal 6 karakter" required>

            <label for="role">Daftar sebagai</label>
            <select id="role" name="role" required>
                <option value="user">Pengguna</option>
                <option value="restaurant">Restoran</option>
            </select>

            <button type="submit">Daftar</button>
        </form>

        <p style="margin:20px 0 0" class="muted">Sudah punya akun? <a href="login.php">Masuk</a></p>
    </div>
</main>

<?php include "../partials/footer.php"; ?>

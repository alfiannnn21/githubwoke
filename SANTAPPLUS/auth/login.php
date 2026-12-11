<?php

require_once "../config/database.php";
require_once "../config/csrf.php";

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifyCsrf();

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $message = "Email dan password wajib diisi.";
        $messageType = "error";

    } else {

        try {

            $stmt = $pdo->prepare(
                "SELECT *
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);

            $user = $stmt->fetch();

            if (!$user) {

                $message = "Email atau password salah.";
                $messageType = "error";

            } elseif (
                !password_verify(
                    $password,
                    $user["password"]
                )
            ) {

                $message = "Email atau password salah.";
                $messageType = "error";

            } elseif ($user["status"] !== "active") {

                $message = "Akun kamu sedang tidak aktif.";
                $messageType = "error";

            } else {

                // Regenerasi session setelah login
                session_regenerate_id(true);

                $_SESSION["user"] = [
                    "id" => $user["id"],
                    "name" => $user["name"],
                    "email" => $user["email"],
                    "role" => $user["role"]
                ];

                if ($user["role"] === "user") {

                    header(
                        "Location: ../user/dashboard.php"
                    );
                    exit;

                } elseif ($user["role"] === "restaurant") {

                    header(
                        "Location: ../restaurant/dashboard.php"
                    );
                    exit;

                } elseif ($user["role"] === "admin") {

                    header(
                        "Location: ../admin/dashboard.php"
                    );
                    exit;

                } else {

                    $message =
                        "Role akun tidak dikenali.";

                    $messageType = "error";
                }

            }

        } catch (PDOException $e) {

            $message =
                "Terjadi kesalahan pada database.";

            $messageType = "error";
        }

    }
}

$base = "../";
$pageTitle = "Masuk";
include "../partials/header.php";
?>

<main class="auth">
    <div class="card">
        <h1>Masuk</h1>
        <p class="muted">Masuk untuk melanjutkan ke akun kamu.</p>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType) ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>

            <label for="email">Email</label>
            <input id="email" type="email" name="email" placeholder="nama@email.com" required>

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required>

            <button type="submit">Masuk</button>
        </form>

        <p style="margin:20px 0 0" class="muted">Belum punya akun? <a href="register.php">Daftar</a></p>
    </div>
</main>

<?php include "../partials/footer.php"; ?>

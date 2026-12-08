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

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Login | SANTAP+</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;

            min-height: 100vh;

            display: flex;

            justify-content: center;

            align-items: center;

            background: #f5f7f3;

            font-family: Arial, sans-serif;
        }

        .container {
            width: 100%;

            max-width: 450px;

            padding: 25px;
        }

        .card {
            background: white;

            padding: 35px;

            border-radius: 18px;

            box-shadow:
                0 10px 35px
                rgba(0,0,0,.08);
        }

        h1 {
            margin-top: 0;

            color: #173f35;
        }

        p {
            color: #666;
        }

        label {
            display: block;

            margin-top: 18px;

            margin-bottom: 7px;

            font-weight: bold;
        }

        input {
            width: 100%;

            padding: 13px;

            border: 1px solid #ddd;

            border-radius: 10px;

            font-size: 15px;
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

        .message {
            padding: 12px;

            border-radius: 10px;

            margin-bottom: 15px;
        }

        .error {
            background: #fdeaea;

            color: #a12c2c;
        }

        .register {
            text-align: center;

            margin-top: 20px;
        }

        a {
            color: #173f35;

            font-weight: bold;

            text-decoration: none;
        }

    </style>

</head>

<body>

<div class="container">

    <div class="card">

        <h1>
            Login SANTAP+
        </h1>

        <p>
            Masuk untuk melanjutkan ke akun kamu.
        </p>


        <?php if ($message !== ""): ?>

            <div class="message <?= e($messageType); ?>">

                <?= e($message); ?>

            </div>

        <?php endif; ?>


        <form method="POST">

            <?= csrfField(); ?>


            <label>
                Email
            </label>

            <input
                type="email"
                name="email"
                placeholder="nama@email.com"
                required
            >


            <label>
                Password
            </label>

            <input
                type="password"
                name="password"
                placeholder="Masukkan password"
                required
            >


            <button type="submit">
                Login
            </button>

        </form>


        <div class="register">

            Belum punya akun?

            <a href="register.php">
                Daftar
            </a>

        </div>

    </div>

</div>

</body>

</html>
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

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Daftar | SANTAP+</title>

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
            box-shadow: 0 10px 35px rgba(0,0,0,.08);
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

        input,
        select {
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

        .success {
            background: #e6f5e8;
            color: #236b31;
        }

        .error {
            background: #fdeaea;
            color: #a12c2c;
        }

        .login {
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

        <h1>Daftar SANTAP+</h1>

        <p>
            Buat akun untuk mulai menggunakan SANTAP+.
        </p>

        <?php if ($message !== ""): ?>

            <div class="message <?= $messageType ?>">
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <form method="POST">

            <label>Nama</label>

            <input
                type="text"
                name="name"
                placeholder="Masukkan nama"
                required
            >

            <label>Email</label>

            <input
                type="email"
                name="email"
                placeholder="nama@email.com"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Minimal 6 karakter"
                required
            >

            <label>Daftar sebagai</label>

            <select name="role" required>

                <option value="user">
                    User
                </option>

                <option value="restaurant">
                    Restaurant
                </option>

            </select>

            <button type="submit">
                Daftar
            </button>

        </form>

        <div class="login">

            Sudah punya akun?

            <a href="login.php">
                Login
            </a>

        </div>

    </div>

</div>

</body>

</html>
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

                session_regenerate_id(true);

                $_SESSION["user"] = [
                    "id"    => $user["id"],
                    "name"  => $user["name"],
                    "email" => $user["email"],
                    "role"  => $user["role"]
                ];

                if ($user["role"] === "user") {
                    header("Location: ../user/dashboard.php");
                    exit;
                } elseif ($user["role"] === "restaurant") {
                    $resto = $pdo->prepare("SELECT status FROM restaurants WHERE user_id = ? LIMIT 1");
                    $resto->execute([$user["id"]]);
                    $status = $resto->fetchColumn();
                    header("Location: " . ($status === "approved"
                        ? "../restaurant/dashboard.php"
                        : "../restaurant/waiting.php"));
                    exit;
                } elseif ($user["role"] === "admin") {
                    header("Location: ../admin/dashboard.php");
                    exit;
                } else {
                    $message = "Role akun tidak dikenali.";
                    $messageType = "error";
                }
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | SANTAP+</title>
    <meta name="description" content="Masuk ke akun SANTAP+ dan mulai selamatkan makanan surplus dari restoran favoritmu.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --wine-950: #1a0309;
            --wine-900: #420b1b;
            --wine-800: #63122c;
            --wine-700: #84183a;
            --wine-600: #a7234d;
            --wine-200: #f6dbe2;
            --wine-100: #fbf0f3;
            --rose: #e76f8a;
            --gold: #f2ba7c;
            --font: "DM Sans", system-ui, sans-serif;
            --font-display: "Plus Jakarta Sans", system-ui, sans-serif;
        }

        html, body {
            height: 100%;
            font-family: var(--font);
            -webkit-font-smoothing: antialiased;
        }

        /* ── layout ── */
        .auth-wrap {
            display: grid;
            grid-template-columns: 1fr 1fr;
            min-height: 100vh;
        }

        /* ── LEFT: collage panel ── */
        .auth-visual {
            position: relative;
            overflow: hidden;
            background: var(--wine-950);
        }

        .collage-track {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 12px 0;
        }

        .collage-row {
            display: flex;
            gap: 12px;
            flex-shrink: 0;
            animation: slide-ltr 28s linear infinite;
        }
        .collage-row:nth-child(even) {
            animation: slide-rtl 32s linear infinite;
        }
        .collage-row:nth-child(3n) {
            animation-duration: 24s;
        }

        @keyframes slide-ltr {
            from { transform: translateX(0); }
            to   { transform: translateX(-50%); }
        }
        @keyframes slide-rtl {
            from { transform: translateX(-50%); }
            to   { transform: translateX(0); }
        }

        .collage-img {
            flex-shrink: 0;
            width: 200px;
            height: 140px;
            border-radius: 16px;
            object-fit: cover;
            border: 2px solid rgba(255,255,255,.08);
            transition: transform .3s ease;
        }

        /* dark overlay + gradient fade */
        .auth-visual::after {
            content: "";
            position: absolute;
            inset: 0;
            background:
                linear-gradient(to right, transparent 60%, var(--wine-950) 100%),
                linear-gradient(to bottom, var(--wine-950) 0%, transparent 12%, transparent 88%, var(--wine-950) 100%),
                rgba(26, 3, 9, .52);
            pointer-events: none;
        }

        /* branding overlay on top of images */
        .visual-brand {
            position: absolute;
            inset: 0;
            z-index: 2;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            padding: 48px 44px;
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font: 800 26px/1 var(--font-display);
            color: #fff;
            text-decoration: none;
            letter-spacing: -.03em;
            margin-bottom: auto;
        }
        .brand-logo-mark {
            display: grid;
            place-items: center;
            width: 44px; height: 44px;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--wine-700), var(--rose));
            font-size: 18px;
            font-weight: 900;
            color: #fff;
            box-shadow: 0 6px 20px rgba(231,111,138,.35);
        }
        .brand-logo-plus { color: var(--rose); }

        .visual-tagline {
            position: absolute;
            bottom: 48px;
            left: 44px;
            right: 44px;
            z-index: 2;
        }
        .visual-tagline h2 {
            font: 800 clamp(26px, 2.8vw, 38px)/1.2 var(--font-display);
            color: #fff;
            letter-spacing: -.03em;
            margin-bottom: 10px;
        }
        .visual-tagline h2 span {
            background: linear-gradient(135deg, var(--rose), var(--gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .visual-tagline p {
            color: rgba(255,255,255,.72);
            font-size: 15px;
            line-height: 1.6;
            max-width: 380px;
        }

        .visual-stats {
            position: absolute;
            top: 28px;
            right: 28px;
            z-index: 2;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .stat-pill {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 999px;
            background: rgba(255,255,255,.12);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255,255,255,.15);
            color: #fff;
            font: 700 13px var(--font);
            white-space: nowrap;
        }
        .stat-pill i { color: var(--rose); font-size: 15px; }

        /* ── RIGHT: form panel ── */
        .auth-form-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 48px 40px;
            background: #fdf8f9;
            overflow-y: auto;
        }

        .auth-form-inner {
            width: 100%;
            max-width: 420px;
        }

        .form-header {
            margin-bottom: 36px;
        }
        .form-header .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            border-radius: 999px;
            background: var(--wine-100);
            color: var(--wine-700);
            border: 1px solid var(--wine-200);
            font: 700 12px/1 var(--font);
            letter-spacing: .08em;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        .form-header h1 {
            font: 800 clamp(26px, 3vw, 34px)/1.15 var(--font-display);
            color: var(--wine-950);
            letter-spacing: -.03em;
            margin-bottom: 10px;
        }
        .form-header p {
            color: #6e4d58;
            font-size: 15px;
            line-height: 1.6;
        }

        /* alert */
        .alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 14px 16px;
            border-radius: 14px;
            margin-bottom: 24px;
            font-size: 14.5px;
            line-height: 1.5;
        }
        .alert-error {
            background: #fdebee;
            color: #b21e35;
            border: 1px solid rgba(178,30,53,.2);
        }
        .alert i { flex-shrink: 0; font-size: 17px; margin-top: 1px; }

        /* form fields */
        .field { margin-bottom: 20px; }
        .field label {
            display: block;
            margin-bottom: 7px;
            font: 700 13.5px/1 var(--font);
            color: var(--wine-950);
            letter-spacing: .01em;
        }
        .field-wrap {
            position: relative;
        }
        .field-wrap i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--wine-700);
            font-size: 16px;
            pointer-events: none;
        }
        .field input {
            width: 100%;
            padding: 13px 16px 13px 42px;
            border: 1.5px solid #ecdce2;
            border-radius: 14px;
            font: 500 15px/1 var(--font);
            color: #2a0813;
            background: #fff;
            transition: border-color .18s, box-shadow .18s;
        }
        .field input::placeholder { color: #b39aa6; }
        .field input:focus {
            outline: none;
            border-color: var(--wine-700);
            box-shadow: 0 0 0 4px rgba(132,24,58,.12);
        }

        /* show/hide password toggle */
        .toggle-pw {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #b39aa6;
            font-size: 16px;
            padding: 4px;
            transition: color .18s;
        }
        .toggle-pw:hover { color: var(--wine-700); }

        /* submit */
        .btn-submit {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--wine-900) 0%, var(--wine-700) 100%);
            color: #fff;
            font: 700 16px/1 var(--font);
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(66,11,27,.28);
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 8px;
        }
        .btn-submit:hover {
            background: linear-gradient(135deg, var(--wine-800) 0%, var(--wine-600) 100%);
            transform: translateY(-2px);
            box-shadow: 0 14px 32px rgba(66,11,27,.35);
        }
        .btn-submit:active { transform: translateY(0); }

        /* divider */
        .divider {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 28px 0;
            color: #b39aa6;
            font-size: 13px;
            font-weight: 600;
        }
        .divider::before, .divider::after {
            content: "";
            flex: 1;
            height: 1px;
            background: #ecdce2;
        }

        /* register link */
        .auth-switch {
            text-align: center;
            color: #6e4d58;
            font-size: 14.5px;
        }
        .auth-switch a {
            color: var(--wine-700);
            font-weight: 700;
            text-decoration: none;
            transition: color .18s;
        }
        .auth-switch a:hover {
            color: var(--wine-900);
            text-decoration: underline;
        }

        /* trust badges */
        .trust-row {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 32px;
            flex-wrap: wrap;
        }
        .trust-item {
            display: flex;
            align-items: center;
            gap: 6px;
            color: #b39aa6;
            font: 600 12px var(--font);
        }
        .trust-item i { color: var(--wine-700); font-size: 14px; }

        /* ── responsive ── */
        @media (max-width: 860px) {
            .auth-wrap { grid-template-columns: 1fr; }
            .auth-visual { display: none; }
            .auth-form-panel { padding: 36px 24px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .collage-row { animation: none !important; }
        }
    </style>
</head>
<body>

<div class="auth-wrap">

    <!-- ══ LEFT: visual collage panel ══ -->
    <div class="auth-visual">

        <!-- scrolling food images collage -->
        <div class="collage-track" aria-hidden="true">

            <?php
            // 5 rows × 10 images each (doubled for seamless loop)
            $foodImages = [
                // row 1 – main dishes
                [
                    "https://images.unsplash.com/photo-1568901346375-23c9450c58cd?w=400&q=80",
                    "https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=400&q=80",
                    "https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=400&q=80",
                    "https://images.unsplash.com/photo-1563379091339-03b21ab4a4f8?w=400&q=80",
                    "https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?w=400&q=80",
                    "https://images.unsplash.com/photo-1555396273-367ea4eb4db5?w=400&q=80",
                    "https://images.unsplash.com/photo-1601050690597-df0568f70950?w=400&q=80",
                    "https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?w=400&q=80",
                    "https://images.unsplash.com/photo-1571091718767-18b5b1457add?w=400&q=80",
                    "https://images.unsplash.com/photo-1540189549336-e6e99c3679fe?w=400&q=80",
                ],
                // row 2 – rice & noodles
                [
                    "https://images.unsplash.com/photo-1563379091339-03b21ab4a4f8?w=400&q=80",
                    "https://images.unsplash.com/photo-1582878826629-29b7ad1cdc43?w=400&q=80",
                    "https://images.unsplash.com/photo-1603133872878-684f208fb84b?w=400&q=80",
                    "https://images.unsplash.com/photo-1534422298391-e4f8c172dddb?w=400&q=80",
                    "https://images.unsplash.com/photo-1455619452474-d2be8b1e70cd?w=400&q=80",
                    "https://images.unsplash.com/photo-1569050467447-ce54b3bbc37d?w=400&q=80",
                    "https://images.unsplash.com/photo-1551782450-17144efb9c50?w=400&q=80",
                    "https://images.unsplash.com/photo-1473093295043-cdd812d0e601?w=400&q=80",
                    "https://images.unsplash.com/photo-1448043552756-e747b7a2b2b8?w=400&q=80",
                    "https://images.unsplash.com/photo-1587040273238-9ba47c714796?w=400&q=80",
                ],
                // row 3 – desserts & drinks
                [
                    "https://images.unsplash.com/photo-1551024601-bec78aea704b?w=400&q=80",
                    "https://images.unsplash.com/photo-1563729784474-d77dbb933a9e?w=400&q=80",
                    "https://images.unsplash.com/photo-1571877227200-a0d98ea607e9?w=400&q=80",
                    "https://images.unsplash.com/photo-1614777986387-7b8f6b65e0e1?w=400&q=80",
                    "https://images.unsplash.com/photo-1488477181946-6428a0291777?w=400&q=80",
                    "https://images.unsplash.com/photo-1497034825429-c343d7c6a68f?w=400&q=80",
                    "https://images.unsplash.com/photo-1516684732162-798a0062be99?w=400&q=80",
                    "https://images.unsplash.com/photo-1559620192-032c4bc4674e?w=400&q=80",
                    "https://images.unsplash.com/photo-1578985545062-69928b1d9587?w=400&q=80",
                    "https://images.unsplash.com/photo-1504754524776-8f4f37790ca0?w=400&q=80",
                ],
                // row 4 – snacks & salads
                [
                    "https://images.unsplash.com/photo-1512058564366-18510be2db19?w=400&q=80",
                    "https://images.unsplash.com/photo-1490645935967-10de6ba17061?w=400&q=80",
                    "https://images.unsplash.com/photo-1623428187969-5da2dcea5ebf?w=400&q=80",
                    "https://images.unsplash.com/photo-1623428187969-5da2dcea5ebf?w=400&q=80",
                    "https://images.unsplash.com/photo-1467003909585-2f8a72700288?w=400&q=80",
                    "https://images.unsplash.com/photo-1617196034183-421b4040ed20?w=400&q=80",
                    "https://images.unsplash.com/photo-1505253716362-afaea1d3d1af?w=400&q=80",
                    "https://images.unsplash.com/photo-1432139509613-5c4255815697?w=400&q=80",
                    "https://images.unsplash.com/photo-1476224203421-9ac39bcb3327?w=400&q=80",
                    "https://images.unsplash.com/photo-1529042410759-befb1204b468?w=400&q=80",
                ],
                // row 5 – soups & vegetables
                [
                    "https://images.unsplash.com/photo-1547592180-85f173990554?w=400&q=80",
                    "https://images.unsplash.com/photo-1500980204248-a0a4d5bfef75?w=400&q=80",
                    "https://images.unsplash.com/photo-1588166524941-3bf61a9c41db?w=400&q=80",
                    "https://images.unsplash.com/photo-1559847844-5315695dadae?w=400&q=80",
                    "https://images.unsplash.com/photo-1600335895229-6e75511892c8?w=400&q=80",
                    "https://images.unsplash.com/photo-1571939228382-b2f2b585ce15?w=400&q=80",
                    "https://images.unsplash.com/photo-1498837167922-ddd27525d352?w=400&q=80",
                    "https://images.unsplash.com/photo-1559742811-822873691df8?w=400&q=80",
                    "https://images.unsplash.com/photo-1607532941433-304659e8198a?w=400&q=80",
                    "https://images.unsplash.com/photo-1543362906-acfc16c67564?w=400&q=80",
                ],
            ];

            foreach ($foodImages as $rowImgs): ?>
                <div class="collage-row">
                    <?php
                    // duplicate for seamless loop
                    $doubled = array_merge($rowImgs, $rowImgs);
                    foreach ($doubled as $img): ?>
                        <img class="collage-img" src="<?= $img ?>" alt="Makanan" loading="lazy">
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

        </div>

        <!-- brand top-left -->
        <div class="visual-brand" aria-hidden="true">
            <a href="../index.php" class="brand-logo" style="display:flex; align-items:center; gap:12px;">
                <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" onerror="this.style.display='none';this.nextElementSibling.style.display='grid'">
                <span class="brand-logo-mark" style="display:none;">S+</span>
                <span>SANTAP<span class="brand-logo-plus">+</span></span>
            </a>
        </div>

        <!-- stats pills top-right -->
        <div class="visual-stats" aria-hidden="true">
            <div class="stat-pill"><i class="bi bi-shop"></i> 100+ Mitra Restoran</div>
            <div class="stat-pill"><i class="bi bi-heart-fill"></i> Makanan Diselamatkan</div>
            <div class="stat-pill"><i class="bi bi-leaf"></i> Zero Food Waste</div>
        </div>

        <!-- tagline bottom-left -->
        <div class="visual-tagline" aria-hidden="true">
            <h2>Selamatkan <span>makanan surplus</span>,<br>beri dampak nyata.</h2>
            <p>Bergabung dengan komunitas SANTAP+ dan jadilah bagian dari gerakan mengurangi limbah makanan bersama.</p>
        </div>

    </div><!-- /.auth-visual -->


    <!-- ══ RIGHT: form panel ══ -->
    <div class="auth-form-panel">

        <div class="auth-form-inner">

            <!-- header -->
            <div class="form-header">
                <div style="margin-bottom: 16px;">
                    <a href="../index.php" style="display:inline-flex; align-items:center; gap:10px; text-decoration:none; color:var(--wine-950); font:800 20px var(--font-display);">
                        <img src="<?= e(getBrandLogo()); ?>" alt="SANTAP+ Logo" class="brand-img" style="width:38px; height:38px;" onerror="this.style.display='none'">
                        <span>SANTAP<span style="color:var(--rose);">+</span></span>
                    </a>
                </div>
                <div class="eyebrow">
                    <i class="bi bi-shield-check"></i>
                    Masuk ke Akun
                </div>
                <h1>Selamat datang<br>kembali! 👋</h1>
                <p>Masukkan email dan password kamu untuk melanjutkan.</p>
            </div>


            <!-- alert -->
            <?php if ($message !== ""): ?>
                <div class="alert alert-<?= e($messageType) ?>">
                    <i class="bi bi-<?= $messageType === 'error' ? 'exclamation-circle' : 'check-circle' ?>"></i>
                    <?= e($message) ?>
                </div>
            <?php endif; ?>


            <!-- form -->
            <form method="POST" autocomplete="on" id="loginForm">
                <?= csrfField() ?>

                <!-- email -->
                <div class="field">
                    <label for="email">Email</label>
                    <div class="field-wrap">
                        <i class="bi bi-envelope"></i>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            placeholder="nama@email.com"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <!-- password -->
                <div class="field">
                    <label for="password">Password</label>
                    <div class="field-wrap">
                        <i class="bi bi-lock"></i>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="toggle-pw" id="togglePw" aria-label="Tampilkan password">
                            <i class="bi bi-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="bi bi-box-arrow-in-right"></i>
                    Masuk Sekarang
                </button>

            </form>


            <div class="divider">atau</div>

            <div class="auth-switch">
                Belum punya akun?
                <a href="register.php">Daftar Gratis</a>
            </div>

            <div class="trust-row">
                <div class="trust-item"><i class="bi bi-shield-lock"></i> Data Aman</div>
                <div class="trust-item"><i class="bi bi-lock"></i> Terenkripsi</div>
                <div class="trust-item"><i class="bi bi-patch-check"></i> Terpercaya</div>
            </div>

        </div>

    </div><!-- /.auth-form-panel -->

</div><!-- /.auth-wrap -->


<script>
    // toggle show/hide password
    document.getElementById('togglePw').addEventListener('click', function () {
        const pw = document.getElementById('password');
        const icon = document.getElementById('toggleIcon');
        if (pw.type === 'password') {
            pw.type = 'text';
            icon.className = 'bi bi-eye-slash';
        } else {
            pw.type = 'password';
            icon.className = 'bi bi-eye';
        }
    });
</script>

</body>
</html>
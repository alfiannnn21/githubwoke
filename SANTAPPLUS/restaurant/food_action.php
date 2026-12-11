<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = $_SESSION["user"]["id"];


// =========================
// CEK REQUEST
// =========================

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: dashboard.php");
    exit;

}

verifyCsrf();


// =========================
// AMBIL DATA POST
// =========================

$foodId = (int) ($_POST["food_id"] ?? 0);
$action = $_POST["action"] ?? "";


// =========================
// VALIDASI
// =========================

$allowedActions = [
    "close",
    "reopen"
];

if (
    $foodId <= 0 ||
    !in_array($action, $allowedActions, true)
) {

    header(
        "Location: dashboard.php?error=invalid_action"
    );

    exit;
}


try {

    // =========================
    // AMBIL RESTORAN
    // =========================

    $stmt = $pdo->prepare(
        "SELECT *
         FROM restaurants
         WHERE user_id = ?
         LIMIT 1"
    );

    $stmt->execute([
        $userId
    ]);

    $restaurant = $stmt->fetch();

    if (!$restaurant) {

        die(
            "Data restoran tidak ditemukan."
        );

    }


    if ($restaurant["status"] !== "approved") {

        die(
            "Restoran belum disetujui oleh admin."
        );

    }


    // =========================
    // TRANSACTION
    // =========================

    $pdo->beginTransaction();


    // =========================
    // LOCK DATA MAKANAN
    // =========================

    $stmt = $pdo->prepare(
        "SELECT *
         FROM foods
         WHERE id = ?
         AND restaurant_id = ?
         FOR UPDATE"
    );

    $stmt->execute([
        $foodId,
        $restaurant["id"]
    ]);

    $food = $stmt->fetch();


    if (!$food) {

        throw new Exception(
            "Makanan tidak ditemukan."
        );

    }


    // =========================
    // AKSI TUTUP
    // =========================

    if ($action === "close") {

        if ($food["status"] === "closed") {

            throw new Exception(
                "Makanan sudah ditutup."
            );

        }


        if ($food["status"] === "expired") {

            throw new Exception(
                "Makanan sudah kedaluwarsa."
            );

        }


        if ($food["status"] === "sold_out") {

            throw new Exception(
                "Makanan sudah habis."
            );

        }


        // Ubah menjadi closed

        $stmt = $pdo->prepare(
            "UPDATE foods
             SET status = 'closed'
             WHERE id = ?
             AND restaurant_id = ?"
        );

        $stmt->execute([
            $foodId,
            $restaurant["id"]
        ]);


        // Activity log

        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
            (
                user_id,
                action,
                description
            )
            VALUES (?, ?, ?)"
        );

        $stmt->execute([
            $userId,
            "food_closed",
            "Makanan " .
            $food["name"] .
            " ditutup oleh restoran."
        ]);


        $pdo->commit();


        header(
            "Location: dashboard.php?success=food_closed"
        );

        exit;
    }


    // =========================
    // AKSI BUKA KEMBALI
    // =========================

    if ($action === "reopen") {

        if ($food["status"] === "active") {

            throw new Exception(
                "Makanan masih aktif."
            );

        }


        if ($food["status"] === "expired") {

            throw new Exception(
                "Makanan sudah kedaluwarsa dan tidak dapat dibuka kembali."
            );

        }


        if ($food["status"] === "sold_out") {

            throw new Exception(
                "Makanan sudah habis. Tambahkan stok melalui menu edit."
            );

        }


        if (
            strtotime($food["pickup_end"])
            <= time()
        ) {

            throw new Exception(
                "Waktu pickup makanan sudah berakhir."
            );

        }


        if (
            (int) $food["available_quantity"]
            <= 0
        ) {

            throw new Exception(
                "Stok makanan sudah habis."
            );

        }


        // Buka kembali

        $stmt = $pdo->prepare(
            "UPDATE foods
             SET status = 'active'
             WHERE id = ?
             AND restaurant_id = ?"
        );

        $stmt->execute([
            $foodId,
            $restaurant["id"]
        ]);


        // Activity log

        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs
            (
                user_id,
                action,
                description
            )
            VALUES (?, ?, ?)"
        );

        $stmt->execute([
            $userId,
            "food_reopened",
            "Makanan " .
            $food["name"] .
            " dibuka kembali oleh restoran."
        ]);


        $pdo->commit();


        header(
            "Location: dashboard.php?success=food_reopened"
        );

        exit;
    }


    throw new Exception(
        "Aksi tidak dikenali."
    );


} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }


    header(
        "Location: dashboard.php?error=" .
        urlencode($e->getMessage())
    );

    exit;

}
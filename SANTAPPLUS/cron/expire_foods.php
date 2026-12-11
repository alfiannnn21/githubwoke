<?php

date_default_timezone_set("Asia/Jakarta");

require_once "../config/database.php";

try {

    $pdo->beginTransaction();


    // ==========================================
    // 1. KEDALUWARSAKAN MAKANAN
    // ==========================================

    $stmt = $pdo->prepare(
        "UPDATE foods
         SET status = 'expired'
         WHERE status = 'active'
         AND pickup_end <= NOW()"
    );

    $stmt->execute();

    $expiredFoods = $stmt->rowCount();


    // ==========================================
    // 2. KEDALUWARSAKAN RESERVASI
    // ==========================================

    $stmt = $pdo->prepare(
        "SELECT
            reservations.id,
            reservations.user_id,
            reservations.food_id,
            reservations.quantity,
            foods.name AS food_name
         FROM reservations
         INNER JOIN foods
            ON reservations.food_id = foods.id
         WHERE reservations.status = 'reserved'
         AND foods.pickup_end <= NOW()"
    );

    $stmt->execute();

    $reservations = $stmt->fetchAll();


    $expiredReservations = 0;


    foreach ($reservations as $reservation) {

        // Ubah status reservasi menjadi expired
        $stmtUpdate = $pdo->prepare(
            "UPDATE reservations
             SET status = 'expired'
             WHERE id = ?
             AND status = 'reserved'"
        );

        $stmtUpdate->execute([
            $reservation["id"]
        ]);


        if ($stmtUpdate->rowCount() > 0) {

            $expiredReservations++;


            // Notifikasi user
            $stmtNotification = $pdo->prepare(
                "INSERT INTO notifications
                (
                    user_id,
                    type,
                    title,
                    message,
                    link
                )
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmtNotification->execute([
                $reservation["user_id"],
                "reservation_expired",
                "Reservasi Kedaluwarsa",
                "Reservasi makanan " .
                $reservation["food_name"] .
                " telah kedaluwarsa karena waktu pickup sudah berakhir.",
                "reservations.php"
            ]);


            // Activity log
            $stmtLog = $pdo->prepare(
                "INSERT INTO activity_logs
                (
                    user_id,
                    action,
                    description
                )
                VALUES (?, ?, ?)"
            );

            $stmtLog->execute([
                $reservation["user_id"],
                "reservation_expired",
                "Reservasi #" .
                $reservation["id"] .
                " untuk makanan " .
                $reservation["food_name"] .
                " telah kedaluwarsa."
            ]);

        }

    }


    $pdo->commit();


    echo "Expiry process berhasil dijalankan.<br>";
    echo "Makanan expired: " .
        $expiredFoods .
        "<br>";

    echo "Reservasi expired: " .
        $expiredReservations;


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "Terjadi kesalahan database.";

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "Terjadi kesalahan.";

}
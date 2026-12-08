<?php

function loginRequired()
{
    if (!isset($_SESSION['user'])) {
        header("Location: ../auth/login.php");
        exit;
    }
}

function roleRequired($role)
{
    loginRequired();

    if ($_SESSION['user']['role'] !== $role) {
        header("Location: ../index.php");
        exit;
    }
}

function currentUser()
{
    return $_SESSION['user'] ?? null;
}

function requireApprovedRestaurant(PDO $pdo): array
{
    roleRequired("restaurant");

    $stmt = $pdo->prepare(
        "SELECT * FROM restaurants WHERE user_id = ? LIMIT 1"
    );
    $stmt->execute([$_SESSION["user"]["id"]]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }

    if ($restaurant["status"] !== "approved") {
        header("Location: waiting.php");
        exit;
    }

    return $restaurant;
}

function currentRestaurant(PDO $pdo): ?array
{
    if (!isset($_SESSION["user"]) || $_SESSION["user"]["role"] !== "restaurant") {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM restaurants WHERE user_id = ? LIMIT 1"
    );
    $stmt->execute([$_SESSION["user"]["id"]]);
    return $stmt->fetch() ?: null;
}
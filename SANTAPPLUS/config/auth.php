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
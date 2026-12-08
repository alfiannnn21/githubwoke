<?php

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrateSantapSchema(PDO $pdo): void
{
    if (!tableExists($pdo, "restaurants")) {
        return;
    }

    $alters = [
        "logo" => "ALTER TABLE restaurants ADD COLUMN logo varchar(255) DEFAULT NULL AFTER image",
        "city" => "ALTER TABLE restaurants ADD COLUMN city varchar(100) DEFAULT NULL AFTER address",
        "open_hours" => "ALTER TABLE restaurants ADD COLUMN open_hours varchar(120) DEFAULT NULL AFTER phone",
        "owner_name" => "ALTER TABLE restaurants ADD COLUMN owner_name varchar(100) DEFAULT NULL AFTER name",
    ];

    foreach ($alters as $column => $sql) {
        if (!columnExists($pdo, "restaurants", $column)) {
            $pdo->exec($sql);
        }
    }

    if (!tableExists($pdo, "ratings")) {
        $pdo->exec(
            "CREATE TABLE ratings (
                id int(11) NOT NULL AUTO_INCREMENT,
                user_id int(11) NOT NULL,
                restaurant_id int(11) NOT NULL,
                reservation_id int(11) NOT NULL,
                rating tinyint(1) NOT NULL,
                comment text DEFAULT NULL,
                created_at timestamp NOT NULL DEFAULT current_timestamp(),
                PRIMARY KEY (id),
                UNIQUE KEY reservation_id (reservation_id),
                KEY fk_rating_user (user_id),
                KEY fk_rating_restaurant (restaurant_id),
                CONSTRAINT fk_rating_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                CONSTRAINT fk_rating_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
                CONSTRAINT fk_rating_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );
    }

    $pdo->exec("INSERT IGNORE INTO categories (id, name) VALUES (9, 'Kopi')");
}

function publicPath(string $file): string
{
    $script = str_replace("\\", "/", $_SERVER["SCRIPT_NAME"] ?? "");
    $inSub = str_contains($script, "/auth/")
        || str_contains($script, "/user/")
        || str_contains($script, "/restaurant/")
        || str_contains($script, "/admin/")
        || str_contains($script, "/cron/");

    return ($inSub ? "../" : "") . ltrim($file, "/");
}

function getBrandLogo(): string
{
    return publicPath("assets/brand-logo.jpg");
}

function getFoodImage($categoryName = "", $foodName = "", $customImage = null)
{
    if (!empty($customImage)) {
        if (preg_match("#^https?://#i", $customImage)) {
            return $customImage;
        }
        return publicPath("uploads/foods/" . ltrim($customImage, "/"));
    }

    $c = strtolower((string) $categoryName);
    $f = strtolower((string) $foodName);
    $blob = $c . " " . $f;

    $map = [
        ["kopi|coffee|espresso|latte|cappuccino|americano|cold brew", "https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=900&auto=format&fit=crop&q=80"],
        ["minum|drink|jus|tea|teh|smoothie|boba|milk|soda", "https://images.unsplash.com/photo-1513558161293-cdaf765d22c0?w=900&auto=format&fit=crop&q=80"],
        ["sushi|sashimi|mentai|jepang|bento", "https://images.unsplash.com/photo-1579871494447-9811cf80d66d?w=900&auto=format&fit=crop&q=80"],
        ["nasi|rice|kebuli|biryani|fried rice|goreng", "https://images.unsplash.com/photo-1512058564366-18510be2db19?w=900&auto=format&fit=crop&q=80"],
        ["mie|pasta|ramen|ramyon|spaghetti|noodles|udon|kwetiau", "https://images.unsplash.com/photo-1569718212165-3a8278d5f624?w=900&auto=format&fit=crop&q=80"],
        ["roti|pastry|bakery|bread|croissant|donut|bagel|sandwich", "https://images.unsplash.com/photo-1509440159596-0249088772ff?w=900&auto=format&fit=crop&q=80"],
        ["snack|camilan|kentang|fries|kriuk|chips|gorengan", "https://images.unsplash.com/photo-1576107232684-1279f3908594?w=900&auto=format&fit=crop&q=80"],
        ["dessert|kue|cake|pudding|ice cream|es krim|tart|brownies", "https://images.unsplash.com/photo-1551024601-bec78aea704b?w=900&auto=format&fit=crop&q=80"],
        ["lauk|ayam|daging|ikan|chicken|beef|bulgogi|sate|seafood|meat", "https://images.unsplash.com/photo-1544025162-d76694265947?w=900&auto=format&fit=crop&q=80"],
        ["salad|sayur|vegetable|healthy|vegan", "https://images.unsplash.com/photo-1512621776951-a57141f2eefd?w=900&auto=format&fit=crop&q=80"],
    ];

    foreach ($map as [$pattern, $url]) {
        if (preg_match("/$pattern/i", $blob)) {
            return $url;
        }
    }

    return "https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=900&auto=format&fit=crop&q=80";
}

function getRestaurantBuilding($customImage = null): string
{
    if (!empty($customImage)) {
        if (preg_match("#^https?://#i", $customImage)) {
            return $customImage;
        }
        return publicPath("uploads/restaurants/" . ltrim($customImage, "/"));
    }

    return "https://images.unsplash.com/photo-1517248135467-4c7edcad34c4?w=1200&auto=format&fit=crop&q=80";
}

function getRestaurantLogo($customLogo = null, $name = "Resto"): string
{
    if (!empty($customLogo)) {
        if (preg_match("#^https?://#i", $customLogo)) {
            return $customLogo;
        }
        return publicPath("uploads/restaurants/" . ltrim($customLogo, "/"));
    }

    return "https://ui-avatars.com/api/?name=" . urlencode($name) . "&background=420b1b&color=fff&bold=true&size=128";
}

function starsHtml($rating, $count = 0): string
{
    $rating = (float) $rating;
    $full = (int) floor($rating);
    $half = ($rating - $full) >= 0.4;
    $html = '<span class="stars" aria-label="Rating ' . e(number_format($rating, 1)) . ' dari 5">';

    for ($i = 1; $i <= 5; $i++) {
        if ($i <= $full) {
            $html .= '<i class="bi bi-star-fill"></i>';
        } elseif ($i === $full + 1 && $half) {
            $html .= '<i class="bi bi-star-half"></i>';
        } else {
            $html .= '<i class="bi bi-star"></i>';
        }
    }

    $html .= '<em>' . e(number_format($rating, 1));
    if ($count > 0) {
        $html .= " ({$count})";
    }
    $html .= "</em></span>";

    return $html;
}

function saveUploadedImage(array $file, string $folder, string $prefix): ?string
{
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new Exception("Unggahan foto gagal.");
    }

    if (($file["size"] ?? 0) > 3 * 1024 * 1024) {
        throw new Exception("Ukuran foto maksimal 3 MB.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);
    $extMap = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
    ];

    if (!isset($extMap[$mime])) {
        throw new Exception("Foto harus JPG, PNG, atau WEBP.");
    }

    $dir = dirname(__DIR__) . "/uploads/" . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new Exception("Folder unggahan tidak dapat dibuat.");
    }

    $name = $prefix . "_" . bin2hex(random_bytes(6)) . "." . $extMap[$mime];
    $dest = $dir . "/" . $name;

    if (!move_uploaded_file($file["tmp_name"], $dest)) {
        throw new Exception("Foto gagal disimpan.");
    }

    return $name;
}

function restaurantRating(PDO $pdo, int $restaurantId): array
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(AVG(rating), 0) AS avg_rating, COUNT(*) AS total
         FROM ratings WHERE restaurant_id = ?"
    );
    $stmt->execute([$restaurantId]);
    $row = $stmt->fetch() ?: ["avg_rating" => 0, "total" => 0];

    return [
        "avg" => (float) $row["avg_rating"],
        "total" => (int) $row["total"],
    ];
}

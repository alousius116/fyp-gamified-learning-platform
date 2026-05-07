<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();
$message = "";

$user_stmt = $conn->prepare("SELECT gold FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();

if (isset($_POST['buy_item'])) {
    cm_verify_csrf();
    $item_id = (int)($_POST['item_id'] ?? 0);

    $item_stmt = $conn->prepare("SELECT * FROM shop_items WHERE id = ?");
    $item_stmt->bind_param("i", $item_id);
    $item_stmt->execute();
    $item = $item_stmt->get_result()->fetch_assoc();

    if ($item && (int)$user['gold'] >= (int)$item['price']) {
        $price = (int)$item['price'];

        $deduct = $conn->prepare("UPDATE users SET gold = gold - ? WHERE id = ?");
        $deduct->bind_param("ii", $price, $user_id);
        $deduct->execute();

        $insert = $conn->prepare("INSERT INTO inventory (user_id, item_id) VALUES (?, ?)");
        $insert->bind_param("ii", $user_id, $item_id);
        $insert->execute();

        $user['gold'] -= $price;
        $message = "<p class='success'>Purchase successful. Item added to your collection.</p>";
    } else {
        $message = "<p class='danger'>Not enough gold yet. Clear more quests and come back.</p>";
    }
}

$items = $conn->query("SELECT * FROM shop_items ORDER BY price ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reward Shop | CasaMeltDown</title>
    <link rel="stylesheet" href="assets/theme.css">
    <style>
        :root { color-scheme: dark; }
        body { font-family: 'Segoe UI', sans-serif; background: #101827; color: white; margin: 0; padding: 32px; }
        .shell { max-width: 1120px; margin: 0 auto; }
        .nav { display: flex; gap: 18px; margin-bottom: 28px; flex-wrap: wrap; }
        .nav a { color: #7dd3fc; text-decoration: none; font-weight: 800; }
        .top { display: flex; justify-content: space-between; gap: 16px; align-items: center; margin-bottom: 22px; }
        .balance { padding: 12px 16px; background: #261b0d; border: 1px solid #b45309; border-radius: 8px; color: #fde68a; font-weight: 900; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
        .item { background: #182235; border: 1px solid #314158; border-radius: 8px; padding: 18px; display: flex; flex-direction: column; justify-content: space-between; min-height: 210px; }
        .type { display: inline-block; width: fit-content; padding: 5px 9px; border-radius: 999px; background: #0b1220; border: 1px solid #314158; color: #bfdbfe; font-size: .8rem; font-weight: 800; }
        .muted { color: #a8b3c7; }
        .price { color: #fde68a; font-weight: 900; font-size: 1.15rem; }
        button { width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #16a34a; color: white; font-weight: 900; cursor: pointer; }
        button:disabled { background: #475569; cursor: not-allowed; }
        .success { color: #86efac; }
        .danger { color: #fca5a5; }
        @media (max-width: 700px) { .top { align-items: flex-start; flex-direction: column; } body { padding: 20px; } }
    </style>
</head>
<body>
<div class="shell">
    <div class="nav">
        <a href="index.php">Dashboard</a>
        <a href="tasks.php">Quest Board</a>
        <a href="shop.php">Shop</a>
        <a href="profile.php">Profile</a>
        <?php if (($_SESSION['role'] ?? 'student') === 'admin'): ?>
            <a href="admin/index.php">Admin</a>
        <?php endif; ?>
    </div>

    <div class="top">
        <div>
            <h1>Reward Shop</h1>
            <p class="muted">Buy support items, profile trophies, and boss-ready collectibles.</p>
        </div>
        <div class="balance"><?php echo (int)$user['gold']; ?> Gold</div>
    </div>

    <?php echo $message; ?>

    <div class="grid">
        <?php while ($item = $items->fetch_assoc()): ?>
            <article class="item">
                <div>
                    <span class="type"><?php echo htmlspecialchars($item['item_type'] ?? 'Item'); ?></span>
                    <h3><?php echo htmlspecialchars($item['item_name']); ?></h3>
                    <p class="muted"><?php echo htmlspecialchars($item['item_description']); ?></p>
                </div>
                <form method="POST">
                    <?php echo cm_csrf_input(); ?>
                    <p class="price"><?php echo (int)$item['price']; ?> Gold</p>
                    <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                    <button type="submit" name="buy_item" <?php echo ((int)$user['gold'] < (int)$item['price']) ? 'disabled' : ''; ?>>Buy Item</button>
                </form>
            </article>
        <?php endwhile; ?>
    </div>
</div>
</body>
</html>

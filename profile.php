<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();

$user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();

$inventory_stmt = $conn->prepare("
    SELECT shop_items.item_name, shop_items.item_type
    FROM inventory
    JOIN shop_items ON inventory.item_id = shop_items.id
    WHERE inventory.user_id = ?
    ORDER BY inventory.id DESC
");
$inventory_stmt->bind_param("i", $user_id);
$inventory_stmt->execute();
$inventory = $inventory_stmt->get_result();

$loot_stmt = $conn->prepare("
    SELECT loot_name, rarity, created_at
    FROM loot_log
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 8
");
$loot_stmt->bind_param("i", $user_id);
$loot_stmt->execute();
$loot_log = $loot_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Profile | CasaMeltDown</title>
    <link rel="stylesheet" href="assets/theme.css">
    <style>
        :root { color-scheme: dark; }
        body { font-family: 'Segoe UI', sans-serif; background: #101827; color: white; margin: 0; padding: 32px; }
        .shell { max-width: 980px; margin: 0 auto; }
        .nav { display: flex; gap: 18px; margin-bottom: 28px; flex-wrap: wrap; }
        .nav a { color: #7dd3fc; text-decoration: none; font-weight: 800; }
        .grid { display: grid; grid-template-columns: .8fr 1.2fr; gap: 22px; align-items: start; }
        .panel { background: #182235; border: 1px solid #314158; border-radius: 8px; padding: 22px; }
        .avatar { width: 98px; height: 98px; border-radius: 50%; background: #172554; border: 2px solid #60a5fa; display: grid; place-items: center; font-size: 2rem; font-weight: 950; margin-bottom: 16px; }
        .muted { color: #a8b3c7; }
        .badge-grid { display: flex; gap: 10px; flex-wrap: wrap; }
        .badge { padding: 8px 11px; border-radius: 999px; border: 1px solid #b45309; background: #261b0d; color: #fde68a; font-size: .86rem; font-weight: 800; }
        .row { display: flex; justify-content: space-between; gap: 16px; padding: 11px 0; border-bottom: 1px solid #314158; }
        .row:last-child { border-bottom: 0; }
        .logout { display: inline-block; margin-top: 18px; color: #fca5a5; text-decoration: none; font-weight: 800; }
        @media (max-width: 780px) { .grid { grid-template-columns: 1fr; } body { padding: 20px; } }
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

    <div class="grid">
        <section class="panel">
            <div class="avatar"><?php echo strtoupper(substr($user['username'] ?? 'S', 0, 1)); ?></div>
            <h1><?php echo htmlspecialchars($user['username'] ?? 'Student'); ?></h1>
            <p class="muted">Level <?php echo (int)($user['level'] ?? 1); ?> Adventurer</p>
            <p><strong><?php echo (int)($user['gold'] ?? 0); ?></strong> Gold</p>
            <p><strong><?php echo (int)($user['xp'] ?? 0); ?></strong> / 100 XP</p>
            <a href="logout.php" class="logout">Logout</a>
        </section>

        <section class="panel">
            <h2>Collections</h2>
            <div class="badge-grid">
                <?php if ($inventory->num_rows === 0): ?>
                    <p class="muted">No shop items yet.</p>
                <?php else: ?>
                    <?php while ($item = $inventory->fetch_assoc()): ?>
                        <span class="badge"><?php echo htmlspecialchars($item['item_name']); ?> | <?php echo htmlspecialchars($item['item_type']); ?></span>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>

            <h2 style="margin-top: 26px;">Loot History</h2>
            <?php if ($loot_log->num_rows === 0): ?>
                <p class="muted">No loot collected yet.</p>
            <?php else: ?>
                <?php while ($loot = $loot_log->fetch_assoc()): ?>
                    <div class="row">
                        <span><?php echo htmlspecialchars($loot['loot_name']); ?></span>
                        <strong><?php echo htmlspecialchars($loot['rarity']); ?></strong>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </section>
    </div>
</div>
</body>
</html>

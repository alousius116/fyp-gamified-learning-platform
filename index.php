<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();
cm_generate_due_notifications($conn, $user_id);
$productivity = cm_productivity_stats($conn, $user_id);
$notifications = cm_get_notifications($conn, $user_id, 5);

$user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();

$stats_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM tasks WHERE user_id = ? AND status = 'Completed'");
$stats_stmt->bind_param("i", $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

$active_task = cm_get_active_task($conn, $user_id);

$loot_stmt = $conn->prepare("
    SELECT *
    FROM loot_log
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 5
");
$loot_stmt->bind_param("i", $user_id);
$loot_stmt->execute();
$recent_loot = $loot_stmt->get_result();

$last_reward = $_SESSION['last_reward'] ?? null;
unset($_SESSION['last_reward']);

$xp_width = min(100, max(0, (int)($user['xp'] ?? 0)));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard | CasaMeltDown</title>
    <link rel="stylesheet" href="assets/theme.css">
    <style>
        :root { color-scheme: dark; }
        body { font-family: 'Segoe UI', sans-serif; background: #101827; color: white; margin: 0; padding: 32px; }
        .shell { max-width: 1120px; margin: 0 auto; }
        .nav { display: flex; gap: 18px; margin-bottom: 28px; flex-wrap: wrap; }
        .nav a { color: #7dd3fc; text-decoration: none; font-weight: 800; }
        .hero { display: grid; grid-template-columns: 1fr auto; gap: 22px; align-items: center; margin-bottom: 22px; }
        .panel { background: #182235; border: 1px solid #314158; border-radius: 8px; padding: 22px; }
        .stats { display: grid; grid-template-columns: repeat(5, 1fr); gap: 16px; margin-bottom: 22px; }
        .stat { background: #0d1422; border: 1px solid #314158; border-radius: 8px; padding: 18px; }
        .stat h2 { margin: 4px 0; font-size: 2rem; }
        .muted { color: #a8b3c7; }
        .bar { height: 14px; background: #334155; border-radius: 999px; overflow: hidden; margin-top: 10px; }
        .fill { height: 100%; width: <?php echo $xp_width; ?>%; background: #38bdf8; transition: width .4s ease; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
        .btn { display: inline-block; margin-top: 12px; padding: 12px 16px; border-radius: 8px; background: #2563eb; color: white; text-decoration: none; font-weight: 900; }
        .btn.red { background: #dc2626; }
        .reward { background: #261b0d; border-color: #b45309; color: #fde68a; }
        .loot-row { display: flex; justify-content: space-between; gap: 16px; padding: 11px 0; border-bottom: 1px solid #314158; }
        .loot-row:last-child { border-bottom: 0; }
        .map { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 14px; }
        .node { text-align: center; padding: 12px 8px; border-radius: 8px; background: #0d1422; border: 1px solid #314158; color: #a8b3c7; font-weight: 800; font-size: .82rem; }
        .node.clear { background: #052e1b; border-color: #22c55e; color: #bbf7d0; }
        .node.active { background: #172554; border-color: #60a5fa; color: #bfdbfe; }
        @media (max-width: 820px) { .hero, .stats, .grid, .map { grid-template-columns: 1fr; } body { padding: 20px; } }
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

    <section class="hero panel">
        <div>
            <h1>Welcome back, <?php echo htmlspecialchars($user['username'] ?? 'Student'); ?></h1>
            <p class="muted">Turn today's study work into battles, loot, and progress you can actually see.</p>
        </div>
        <a class="btn <?php echo $active_task ? 'red' : ''; ?>" href="<?php echo $active_task ? 'battle.php' : 'tasks.php'; ?>">
            <?php echo $active_task ? 'Continue Battle' : 'Create Quest'; ?>
        </a>
    </section>

    <?php if ($last_reward): ?>
        <section class="panel reward" style="margin-bottom: 22px;">
            <strong>Loot Collected:</strong>
            <?php echo htmlspecialchars($last_reward['rarity']); ?> - <?php echo htmlspecialchars($last_reward['loot_name']); ?>
            | +<?php echo (int)$last_reward['gold']; ?> Gold
            | +<?php echo (int)$last_reward['xp']; ?> XP
        </section>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <span class="muted">Level</span>
            <h2><?php echo (int)($user['level'] ?? 1); ?></h2>
            <div class="bar"><div class="fill"></div></div>
            <p class="muted"><?php echo (int)($user['xp'] ?? 0); ?> / 100 XP</p>
        </div>
        <div class="stat">
            <span class="muted">Gold</span>
            <h2><?php echo (int)($user['gold'] ?? 0); ?></h2>
            <p class="muted">Spend it in the reward shop.</p>
        </div>
        <div class="stat">
            <span class="muted">Quests Completed</span>
            <h2><?php echo (int)($stats['total'] ?? 0); ?></h2>
            <p class="muted">Every clear moves the boss gate.</p>
        </div>
        <div class="stat">
            <span class="muted">Boss Gate</span>
            <h2><?php echo ((int)($stats['total'] ?? 0)) % 3; ?>/3</h2>
            <p class="muted">Clear 3 quests to open a boss battle.</p>
        </div>
        <div class="stat">
            <span class="muted">Completion Rate</span>
            <h2><?php echo (int)$productivity['completion_rate']; ?>%</h2>
            <p class="muted"><?php echo (int)$productivity['pending_tasks']; ?> pending | <?php echo (int)$productivity['overdue_tasks']; ?> overdue</p>
        </div>
    </section>

    <section class="grid">
        <div class="panel">
            <h2>Current Route</h2>
            <?php if ($active_task): ?>
                <p><strong><?php echo htmlspecialchars($active_task['title']); ?></strong></p>
                <p class="muted"><?php echo htmlspecialchars($active_task['subject']); ?> | <?php echo htmlspecialchars($active_task['difficulty']); ?> | <?php echo htmlspecialchars($active_task['quest_type']); ?></p>
                <a class="btn red" href="battle.php">Enter Battle</a>
            <?php else: ?>
                <p class="muted">No active quest. Create one or start the daily dungeon.</p>
                <a class="btn" href="tasks.php">Go to Quest Board</a>
            <?php endif; ?>

            <div class="map">
                <div class="node clear">Plan</div>
                <div class="node <?php echo $active_task ? 'active' : ''; ?>">Battle</div>
                <div class="node">Reflect</div>
                <div class="node">Loot</div>
                <div class="node">Boss</div>
            </div>
        </div>

        <div class="panel">
            <h2>Recent Loot</h2>
            <?php if ($recent_loot->num_rows === 0): ?>
                <p class="muted">No loot yet. Win a quest to roll your first reward.</p>
            <?php else: ?>
                <?php while ($loot = $recent_loot->fetch_assoc()): ?>
                    <div class="loot-row">
                        <span><?php echo htmlspecialchars($loot['loot_name']); ?></span>
                        <strong><?php echo htmlspecialchars($loot['rarity']); ?></strong>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h2>Notifications</h2>
            <?php if ($notifications->num_rows === 0): ?>
                <p class="muted">No reminders yet.</p>
            <?php else: ?>
                <?php while ($notice = $notifications->fetch_assoc()): ?>
                    <div class="loot-row">
                        <span><?php echo htmlspecialchars($notice['title']); ?><br><small class="muted"><?php echo htmlspecialchars($notice['message']); ?></small></span>
                        <strong><?php echo htmlspecialchars($notice['notification_type']); ?></strong>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h2>Study Analytics</h2>
            <p class="muted">Focused minutes completed: <?php echo (int)$productivity['focused_minutes']; ?></p>
            <p class="muted">Total quests: <?php echo (int)$productivity['total_tasks']; ?></p>
            <p class="muted">Completed quests: <?php echo (int)$productivity['completed_tasks']; ?></p>
        </div>
    </section>
</div>
</body>
</html>

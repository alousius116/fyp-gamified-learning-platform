<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();
cm_generate_due_notifications($conn, $user_id);
$active_task = cm_get_active_task($conn, $user_id);
cm_ensure_steps_for_task($conn, $active_task);
$task_backlog = cm_get_task_backlog($conn, $user_id);
$productivity = cm_productivity_stats($conn, $user_id);

$completed_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM tasks WHERE user_id = ? AND status = 'Completed'");
$completed_stmt->bind_param("i", $user_id);
$completed_stmt->execute();
$completed_total = (int)($completed_stmt->get_result()->fetch_assoc()['total'] ?? 0);
$boss_unlocked = !$active_task && $completed_total >= 3 && $completed_total % 3 === 0;

$today = cm_today();
$daily_title = "Daily Dungeon: Deadline Breaker";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quest Board | CasaMeltDown</title>
    <link rel="stylesheet" href="assets/theme.css">
    <style>
        :root { color-scheme: dark; }
        body { font-family: 'Segoe UI', sans-serif; background: #101827; color: white; margin: 0; padding: 32px; }
        .shell { max-width: 1120px; margin: 0 auto; }
        .nav { display: flex; gap: 18px; margin-bottom: 28px; flex-wrap: wrap; }
        .nav a { color: #7dd3fc; text-decoration: none; font-weight: 800; }
        .grid { display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 22px; align-items: start; }
        .panel { background: #182235; border: 1px solid #314158; border-radius: 8px; padding: 24px; }
        .panel.alt { background: #13241f; border-color: #2f5e51; }
        .panel.warn { background: #2a1f12; border-color: #7c4a18; }
        .muted { color: #a8b3c7; }
        .title-row { display: flex; justify-content: space-between; gap: 16px; align-items: center; }
        .badge { display: inline-flex; align-items: center; padding: 6px 10px; border-radius: 999px; background: #0b1220; border: 1px solid #314158; color: #bfdbfe; font-size: .84rem; font-weight: 800; }
        label { display: block; margin-top: 15px; color: #dbeafe; font-weight: 800; }
        input, select { box-sizing: border-box; width: 100%; padding: 13px; margin-top: 8px; border: 1px solid #314158; border-radius: 8px; background: #0b1220; color: white; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        button, .btn { display: inline-block; width: 100%; box-sizing: border-box; margin-top: 18px; padding: 14px 18px; border: 0; border-radius: 8px; background: #2563eb; color: white; font-weight: 900; cursor: pointer; text-decoration: none; text-align: center; }
        .btn-danger { background: #dc2626; }
        .btn-gold { background: #b45309; }
        .steps { display: grid; gap: 10px; margin-top: 18px; }
        .step { display: flex; justify-content: space-between; gap: 12px; padding: 12px; background: #0b1220; border: 1px solid #314158; border-radius: 8px; }
        .step.done { border-color: #22c55e; color: #bbf7d0; }
        .map { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-top: 16px; }
        .node { padding: 12px 8px; text-align: center; border-radius: 8px; background: #0b1220; border: 1px solid #314158; color: #a8b3c7; font-size: .82rem; font-weight: 800; }
        .node.active { background: #172554; color: #bfdbfe; border-color: #60a5fa; }
        .node.clear { background: #052e1b; color: #bbf7d0; border-color: #22c55e; }
        @media (max-width: 820px) { .grid, .row, .map { grid-template-columns: 1fr; } body { padding: 20px; } }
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
        <main class="panel">
            <?php if ($active_task): ?>
                <?php
                $subject_config = cm_subject_config($active_task['subject'] ?? 'General');
                $steps = cm_get_steps($conn, (int)$active_task['id']);
                ?>
                <div class="title-row">
                    <div>
                        <h1>Active Quest</h1>
                        <p class="muted">Your task has become a battle route. Clear each phase to finish it.</p>
                    </div>
                    <span class="badge"><?php echo htmlspecialchars($active_task['difficulty'] ?? 'Normal'); ?></span>
                </div>

                <h2><?php echo htmlspecialchars($active_task['title']); ?></h2>
                <p>
                    <span class="badge"><?php echo htmlspecialchars($active_task['subject'] ?? 'General'); ?></span>
                    <span class="badge"><?php echo htmlspecialchars($active_task['quest_type'] ?? 'Quiz Battle'); ?></span>
                    <?php if ((int)($active_task['is_boss'] ?? 0) === 1): ?><span class="badge">Boss Quest</span><?php endif; ?>
                </p>
                <p class="muted">Enemy: <?php echo htmlspecialchars($subject_config['monster']); ?>. Trait: <?php echo htmlspecialchars($subject_config['trait']); ?></p>

                <div class="steps">
                    <?php while ($step = $steps->fetch_assoc()): ?>
                        <div class="step <?php echo $step['status'] === 'Completed' ? 'done' : ''; ?>">
                            <strong><?php echo htmlspecialchars($step['step_title']); ?></strong>
                            <span><?php echo htmlspecialchars($step['status']); ?></span>
                        </div>
                    <?php endwhile; ?>
                </div>

                <a class="btn btn-danger" href="battle.php">Enter Battle</a>
            <?php else: ?>
                <h1>Create Quest</h1>
                <p class="muted">Choose the learning objective, difficulty, and activity type. CasaMeltDown will split it into phases and generate a battle.</p>

                <form action="actions/add_task.php" method="POST">
                    <?php echo cm_csrf_input(); ?>
                    <label for="title">Objective</label>
                    <input id="title" type="text" name="title" placeholder="Example: Build PHP login validation" required>

                    <div class="row">
                        <div>
                            <label for="subject">Subject</label>
                            <select id="subject" name="subject">
                                <option value="Python">Python Programming</option>
                                <option value="Science">General Science</option>
                                <option value="History">World History</option>
                                <option value="General">General Study</option>
                            </select>
                        </div>
                        <div>
                            <label for="difficulty">Difficulty</label>
                            <select id="difficulty" name="difficulty">
                                <option value="Normal">Normal</option>
                                <option value="Easy">Easy</option>
                                <option value="Hard">Hard</option>
                            </select>
                        </div>
                    </div>

                    <label for="quest_type">Quest Type</label>
                    <select id="quest_type" name="quest_type">
                        <option value="Quiz Battle">Quiz Battle</option>
                        <option value="Coding Practice">Coding Practice</option>
                        <option value="Reading Mission">Reading Mission</option>
                    </select>

                    <div class="row">
                        <div>
                            <label for="priority">Priority</label>
                            <select id="priority" name="priority">
                                <option value="High">High</option>
                                <option value="Medium" selected>Medium</option>
                                <option value="Low">Low</option>
                            </select>
                        </div>
                        <div>
                            <label for="estimated_minutes">Estimated Minutes</label>
                            <input id="estimated_minutes" type="number" name="estimated_minutes" min="10" max="480" value="30">
                        </div>
                    </div>

                    <label for="due_date">Due Date</label>
                    <input id="due_date" type="date" name="due_date">

                    <button type="submit">Deploy Quest</button>
                </form>
            <?php endif; ?>
        </main>

        <aside>
            <section class="panel alt">
                <h2>Daily Dungeon</h2>
                <p class="muted">A quick daily challenge for streaks, gold, and loot.</p>
                <form action="actions/add_task.php" method="POST">
                    <?php echo cm_csrf_input(); ?>
                    <input type="hidden" name="title" value="<?php echo htmlspecialchars($daily_title . ' - ' . $today); ?>">
                    <input type="hidden" name="subject" value="General">
                    <input type="hidden" name="difficulty" value="Normal">
                    <input type="hidden" name="quest_type" value="Quiz Battle">
                    <input type="hidden" name="priority" value="Medium">
                    <input type="hidden" name="estimated_minutes" value="25">
                    <input type="hidden" name="due_date" value="<?php echo htmlspecialchars($today); ?>">
                    <button class="btn-gold" type="submit" <?php echo $active_task ? 'disabled' : ''; ?>>Start Daily Dungeon</button>
                </form>
            </section>

            <section class="panel warn" style="margin-top: 22px;">
                <h2>Boss Gate</h2>
                <p class="muted">Clear 3 normal quests to unlock a boss challenge. Completed quests: <?php echo $completed_total; ?></p>
                <?php if ($boss_unlocked): ?>
                    <form action="actions/add_task.php" method="POST">
                        <?php echo cm_csrf_input(); ?>
                        <input type="hidden" name="title" value="Boss Battle: Exam Hydra">
                        <input type="hidden" name="subject" value="General">
                        <input type="hidden" name="difficulty" value="Hard">
                        <input type="hidden" name="quest_type" value="Quiz Battle">
                        <input type="hidden" name="is_boss" value="1">
                        <input type="hidden" name="priority" value="High">
                        <input type="hidden" name="estimated_minutes" value="45">
                        <button class="btn-gold" type="submit">Open Boss Battle</button>
                    </form>
                <?php else: ?>
                    <button disabled>Boss Locked</button>
                <?php endif; ?>
            </section>

            <section class="panel" style="margin-top: 22px;">
                <h2>Progress Map</h2>
                <div class="map">
                    <div class="node clear">Quest</div>
                    <div class="node <?php echo $active_task ? 'active' : ''; ?>">Battle</div>
                    <div class="node">Loot</div>
                    <div class="node <?php echo $boss_unlocked ? 'active' : ''; ?>">Boss</div>
                </div>
            </section>

            <section class="panel" style="margin-top: 22px;">
                <h2>Productivity Snapshot</h2>
                <p class="muted">Completion rate: <?php echo (int)$productivity['completion_rate']; ?>%</p>
                <p class="muted">Pending: <?php echo (int)$productivity['pending_tasks']; ?> | Overdue: <?php echo (int)$productivity['overdue_tasks']; ?></p>
                <p class="muted">Focused minutes earned: <?php echo (int)$productivity['focused_minutes']; ?></p>
            </section>

            <section class="panel" style="margin-top: 22px;">
                <h2>Quest Backlog</h2>
                <?php if ($task_backlog->num_rows === 0): ?>
                    <p class="muted">No pending quests.</p>
                <?php else: ?>
                    <div class="steps">
                        <?php while ($backlog = $task_backlog->fetch_assoc()): ?>
                            <div class="step">
                                <strong><?php echo htmlspecialchars($backlog['title']); ?></strong>
                                <span><?php echo htmlspecialchars($backlog['priority']); ?></span>
                                <small class="muted">Due: <?php echo htmlspecialchars($backlog['due_date'] ?? 'No date'); ?> | <?php echo (int)$backlog['estimated_minutes']; ?> min</small>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
</body>
</html>

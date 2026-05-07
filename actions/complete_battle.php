<?php
session_start();
include '../config/db.php';
include '../includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = $_SESSION['user_id'] ?? 1;
$win = (int)($_GET['win'] ?? 0);

$task_stmt = $conn->prepare("
    SELECT id
    FROM tasks
    WHERE user_id = ? AND status = 'Pending'
    ORDER BY id ASC
    LIMIT 1
");
$task_stmt->bind_param("i", $user_id);
$task_stmt->execute();
$task = $task_stmt->get_result()->fetch_assoc();

if ($task && $win === 1) {
    if (cm_steps_remaining($conn, (int)$task['id']) <= 1) {
        cm_complete_next_step($conn, (int)$task['id']);
    }

    if (cm_steps_remaining($conn, (int)$task['id']) > 0) {
        unset($_SESSION['battle_init'], $_SESSION['player_hp'], $_SESSION['monster_hp'], $_SESSION['streak'], $_SESSION['battle_task_id']);
        header("Location: ../battle.php");
        exit();
    }

    $combo = (int)($_SESSION['streak'] ?? 0);
    $task_data = $conn->query("SELECT reward_gold, reward_xp FROM tasks WHERE id = " . (int)$task['id'])->fetch_assoc();
    $loot = cm_roll_loot();
    $gold = (int)($task_data['reward_gold'] ?? 50) + ($combo * 8) + $loot['gold'];
    $xp = (int)($task_data['reward_xp'] ?? 100) + $loot['xp'];

    $update_task = $conn->prepare("UPDATE tasks SET status = 'Completed' WHERE id = ? AND user_id = ?");
    $update_task->bind_param("ii", $task['id'], $user_id);
    $update_task->execute();

    cm_update_user_rewards($conn, $user_id, $gold, $xp);

    $loot_stmt = $conn->prepare("
        INSERT INTO loot_log (user_id, task_id, loot_name, rarity, gold_bonus, xp_bonus)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $loot_stmt->bind_param("iissii", $user_id, $task['id'], $loot['name'], $loot['rarity'], $loot['gold'], $loot['xp']);
    $loot_stmt->execute();

    $_SESSION['last_reward'] = [
        'gold' => $gold,
        'xp' => $xp,
        'loot_name' => $loot['name'],
        'rarity' => $loot['rarity']
    ];
}

unset($_SESSION['battle_init'], $_SESSION['player_hp'], $_SESSION['monster_hp'], $_SESSION['streak']);

header("Location: ../index.php");
exit();
?>

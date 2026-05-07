<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();
$task = cm_get_active_task($conn, $user_id);

$player_hp = (int)($_GET['p_hp'] ?? $_SESSION['player_hp'] ?? 100);
$monster_hp = (int)($_GET['m_hp'] ?? $_SESSION['monster_hp'] ?? 100);
$streak = (int)($_GET['streak'] ?? $_SESSION['streak'] ?? 0);
$answered_correctly = (int)($_GET['correct'] ?? 0);
$skill = trim($_GET['skill'] ?? 'quick');

if ($task && $answered_correctly === 1) {
    cm_log_battle_answer($conn, $user_id, (int)$task['id'], $task['subject'] ?? 'General', $skill, true);
    cm_complete_next_step($conn, (int)$task['id']);
    if (cm_steps_remaining($conn, (int)$task['id']) === 0) {
        $monster_hp = 0;
    } elseif ($monster_hp <= 0) {
        $monster_hp = 1;
    }
} elseif ($task) {
    cm_log_battle_answer($conn, $user_id, (int)$task['id'], $task['subject'] ?? 'General', $skill, false);
}

$_SESSION['player_hp'] = max(0, min(100, $player_hp));
$_SESSION['monster_hp'] = max(0, $monster_hp);
$_SESSION['streak'] = max(0, $streak);

header("Location: battle.php");
exit();
?>

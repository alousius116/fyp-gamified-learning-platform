<?php
session_start();
include '../config/db.php';
include '../includes/game_helpers.php';

cm_ensure_game_schema($conn);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../tasks.php");
    exit();
}

cm_verify_csrf();

$user_id = cm_user_id_from_subdir();
$title = trim($_POST['title'] ?? '');
$subject = trim($_POST['subject'] ?? 'General');
$difficulty = trim($_POST['difficulty'] ?? 'Normal');
$quest_type = trim($_POST['quest_type'] ?? 'Quiz Battle');
$is_boss = isset($_POST['is_boss']) ? 1 : 0;
$priority = in_array($_POST['priority'] ?? 'Medium', ['Low', 'Medium', 'High'], true) ? $_POST['priority'] : 'Medium';
$due_date = trim($_POST['due_date'] ?? '');
$due_date = $due_date === '' ? null : $due_date;
$estimated_minutes = max(10, min(480, (int)($_POST['estimated_minutes'] ?? 30)));

if ($title === '') {
    header("Location: ../tasks.php?error=empty");
    exit();
}

$config = cm_difficulty_config($difficulty, $is_boss === 1);

$stmt = $conn->prepare("
    INSERT INTO tasks (user_id, title, subject, difficulty, quest_type, is_boss, reward_gold, reward_xp, priority, due_date, estimated_minutes, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
");
$stmt->bind_param(
    "issssiiissi",
    $user_id,
    $title,
    $subject,
    $difficulty,
    $quest_type,
    $is_boss,
    $config['gold'],
    $config['xp'],
    $priority,
    $due_date,
    $estimated_minutes
);

if ($stmt->execute()) {
    $task_id = $stmt->insert_id;
    cm_create_steps($conn, $task_id, $title, $quest_type, $is_boss === 1);
    if ($due_date) {
        cm_create_notification($conn, $user_id, $task_id, 'Quest scheduled', $title . ' is scheduled for ' . $due_date . '.', 'Schedule');
    }
    unset($_SESSION['battle_init']);
    header("Location: ../battle.php");
    exit();
}

echo "Error: " . htmlspecialchars($conn->error);
?>

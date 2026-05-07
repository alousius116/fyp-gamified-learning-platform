<?php
session_start();
include __DIR__ . '/../config/db.php';
include __DIR__ . '/../includes/game_helpers.php';

cm_ensure_game_schema($conn);
cm_require_admin();

$message = "";
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    cm_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_question') {
        $subject = trim($_POST['subject'] ?? 'General');
        $question = trim($_POST['question'] ?? '');
        $choice_a = trim($_POST['choice_a'] ?? '');
        $choice_b = trim($_POST['choice_b'] ?? '');
        $correct_answer = $_POST['correct_answer'] === 'B' ? 'B' : 'A';
        $explanation = trim($_POST['explanation'] ?? '');

        if ($question !== '' && $choice_a !== '' && $choice_b !== '') {
            $stmt = $conn->prepare("
                INSERT INTO quiz_library (subject, question, choice_a, choice_b, correct_answer, explanation)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("ssssss", $subject, $question, $choice_a, $choice_b, $correct_answer, $explanation);
            $stmt->execute();
            $message = "Question added.";
        }
    }

    if ($action === 'delete_question') {
        $question_id = (int)($_POST['question_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM quiz_library WHERE id = ?");
        $stmt->bind_param("i", $question_id);
        $stmt->execute();
        $message = "Question deleted.";
    }

    if ($action === 'update_role') {
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        $role = ($_POST['role'] ?? 'student') === 'admin' ? 'admin' : 'student';
        if ($target_user_id !== (int)$_SESSION['user_id']) {
            $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->bind_param("si", $role, $target_user_id);
            $stmt->execute();
            $message = "User role updated.";
        } else {
            $message = "You cannot change your own admin role here.";
        }
    }

    if ($action === 'remove_demo_questions') {
        $conn->query("
            DELETE FROM quiz_library
            WHERE question IN (
                'Which symbol assigns a value in Python?',
                'Which symbol is used to assign a value in Python?',
                'Which one is a valid Python variable name?',
                'What do plants need for photosynthesis?',
                'Which tool is best for measuring temperature?',
                'What does a timeline show?',
                'A timeline is used to show what?',
                'Primary sources are usually created...',
                'What is the best way to finish a large task?',
                'A good reflection should explain...'
            )
        ");
        cm_seed_quizzes($conn);
        $message = "Old demo questions removed. Practical starter questions are available.";
    }
}

$totals = [
    'students' => $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'] ?? 0,
    'quests' => $conn->query("SELECT COUNT(*) AS total FROM tasks")->fetch_assoc()['total'] ?? 0,
    'completed' => $conn->query("SELECT COUNT(*) AS total FROM tasks WHERE status = 'Completed'")->fetch_assoc()['total'] ?? 0,
    'questions' => $conn->query("SELECT COUNT(*) AS total FROM quiz_library")->fetch_assoc()['total'] ?? 0
];

$students = $conn->query("
    SELECT users.id, users.username, users.level, users.xp, users.gold, users.role, users.streak_days,
           COUNT(tasks.id) AS total_tasks,
           SUM(CASE WHEN tasks.status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
           SUM(CASE WHEN tasks.status = 'Pending' AND tasks.due_date IS NOT NULL AND tasks.due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_tasks
    FROM users
    LEFT JOIN tasks ON tasks.user_id = users.id
    GROUP BY users.id, users.username, users.level, users.xp, users.gold, users.role, users.streak_days
    ORDER BY completed_tasks DESC, users.level DESC
");

$productivity_rows = $conn->query("
    SELECT DATE(created_at) AS day,
           COUNT(*) AS created_tasks,
           SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
           SUM(estimated_minutes) AS planned_minutes
    FROM tasks
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY day DESC
");

$subject_stats = $conn->query("
    SELECT subject,
           COUNT(*) AS attempts,
           SUM(is_correct) AS correct_count,
           ROUND((SUM(is_correct) / COUNT(*)) * 100, 1) AS accuracy
    FROM battle_answers
    GROUP BY subject
    ORDER BY accuracy ASC, attempts DESC
");

$recent_tasks = $conn->query("
    SELECT tasks.title, tasks.subject, tasks.difficulty, tasks.status, users.username
    FROM tasks
    JOIN users ON users.id = tasks.user_id
    ORDER BY tasks.id DESC
    LIMIT 8
");

$questions = $conn->query("
    SELECT *
    FROM quiz_library
    ORDER BY subject ASC, id DESC
    LIMIT 30
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard | CasaMeltDown</title>
    <link rel="stylesheet" href="../assets/theme.css">
    <style>
        :root { color-scheme: dark; }
        body { font-family: 'Segoe UI', sans-serif; background: #101827; color: white; margin: 0; padding: 32px; }
        .shell { max-width: 1240px; margin: 0 auto; }
        .nav { display: flex; gap: 18px; margin-bottom: 28px; flex-wrap: wrap; }
        .nav a { color: #7dd3fc; text-decoration: none; font-weight: 800; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: start; }
        .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 20px; }
        .panel, .stat { background: #182235; border: 1px solid #314158; border-radius: 8px; padding: 18px; }
        .stat h2 { margin: 6px 0 0; font-size: 2rem; }
        .muted { color: #a8b3c7; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border-bottom: 1px solid #314158; text-align: left; vertical-align: top; }
        th { color: #bfdbfe; font-size: .86rem; }
        input, select, textarea { box-sizing: border-box; width: 100%; padding: 11px; margin-top: 8px; border: 1px solid #314158; border-radius: 8px; background: #0b1220; color: white; }
        textarea { min-height: 92px; resize: vertical; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        button { padding: 11px 14px; border: 0; border-radius: 8px; background: #2563eb; color: white; font-weight: 900; cursor: pointer; }
        button.danger { background: #dc2626; }
        .message { color: #86efac; font-weight: 800; }
        .pill { display: inline-block; padding: 4px 8px; border-radius: 999px; background: #0b1220; border: 1px solid #314158; color: #bfdbfe; font-size: .8rem; font-weight: 800; }
        @media (max-width: 920px) { .grid, .stats, .row { grid-template-columns: 1fr; } body { padding: 20px; } }
    </style>
</head>
<body>
<div class="shell">
    <div class="nav">
        <a href="../index.php">Student Dashboard</a>
        <a href="../tasks.php">Quest Board</a>
        <a href="index.php">Admin</a>
    </div>

    <h1>Admin Dashboard</h1>
    <p class="muted">Manage real learning content and watch where students are struggling.</p>
    <?php if ($message): ?><p class="message"><?php echo htmlspecialchars($message); ?></p><?php endif; ?>

    <section class="stats">
        <div class="stat"><span class="muted">Students</span><h2><?php echo (int)$totals['students']; ?></h2></div>
        <div class="stat"><span class="muted">Quests</span><h2><?php echo (int)$totals['quests']; ?></h2></div>
        <div class="stat"><span class="muted">Completed</span><h2><?php echo (int)$totals['completed']; ?></h2></div>
        <div class="stat"><span class="muted">Questions</span><h2><?php echo (int)$totals['questions']; ?></h2></div>
    </section>

    <div class="grid">
        <section class="panel">
            <h2>Student Progress</h2>
            <table>
                <thead><tr><th>Student</th><th>Role</th><th>Level</th><th>Gold</th><th>Quests</th><th>Risk</th></tr></thead>
                <tbody>
                <?php while ($student = $students->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($student['username']); ?></td>
                        <td>
                            <?php echo htmlspecialchars($student['role']); ?>
                            <form method="POST" style="margin-top:8px;">
                                <?php echo cm_csrf_input(); ?>
                                <input type="hidden" name="action" value="update_role">
                                <input type="hidden" name="user_id" value="<?php echo (int)$student['id']; ?>">
                                <select name="role">
                                    <option value="student" <?php echo $student['role'] === 'student' ? 'selected' : ''; ?>>student</option>
                                    <option value="admin" <?php echo $student['role'] === 'admin' ? 'selected' : ''; ?>>admin</option>
                                </select>
                                <button type="submit" style="margin-top:6px;">Save</button>
                            </form>
                        </td>
                        <td><?php echo (int)$student['level']; ?> <span class="muted">(<?php echo (int)$student['xp']; ?> XP)</span></td>
                        <td><?php echo (int)$student['gold']; ?></td>
                        <td><?php echo (int)$student['completed_tasks']; ?> / <?php echo (int)$student['total_tasks']; ?></td>
                        <td><?php echo (int)$student['overdue_tasks']; ?> overdue | <?php echo (int)$student['streak_days']; ?> day streak</td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </section>

        <section class="panel">
            <h2>Weak Subject Analytics</h2>
            <?php if (!$subject_stats || $subject_stats->num_rows === 0): ?>
                <p class="muted">No battle answer data yet. Students need to answer a few questions first.</p>
            <?php else: ?>
                <table>
                    <thead><tr><th>Subject</th><th>Attempts</th><th>Accuracy</th><th>Signal</th></tr></thead>
                    <tbody>
                    <?php while ($stat = $subject_stats->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($stat['subject']); ?></td>
                            <td><?php echo (int)$stat['attempts']; ?></td>
                            <td><?php echo htmlspecialchars($stat['accuracy']); ?>%</td>
                            <td><?php echo (float)$stat['accuracy'] < 70 ? 'Needs revision' : 'Stable'; ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2>Add Useful Question</h2>
            <form method="POST">
                <?php echo cm_csrf_input(); ?>
                <input type="hidden" name="action" value="add_question">
                <div class="row">
                    <div>
                        <label>Subject</label>
                        <select name="subject">
                            <option value="Python">Python</option>
                            <option value="Science">Science</option>
                            <option value="History">History</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div>
                        <label>Correct Answer</label>
                        <select name="correct_answer">
                            <option value="A">Choice A</option>
                            <option value="B">Choice B</option>
                        </select>
                    </div>
                </div>
                <label>Question</label>
                <textarea name="question" placeholder="Ask about application, reasoning, debugging, evidence, or decision-making." required></textarea>
                <div class="row">
                    <div><label>Choice A</label><input name="choice_a" required></div>
                    <div><label>Choice B</label><input name="choice_b" required></div>
                </div>
                <label>Explanation</label>
                <textarea name="explanation" placeholder="Explain why the correct answer is useful, not just correct."></textarea>
                <button type="submit" style="margin-top:12px;">Add Question</button>
            </form>
        </section>

        <section class="panel">
            <h2>Recent Quests</h2>
            <table>
                <thead><tr><th>Student</th><th>Quest</th><th>Status</th></tr></thead>
                <tbody>
                <?php while ($task = $recent_tasks->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($task['username']); ?></td>
                        <td><?php echo htmlspecialchars($task['title']); ?><br><span class="pill"><?php echo htmlspecialchars($task['subject']); ?> | <?php echo htmlspecialchars($task['difficulty']); ?></span></td>
                        <td><?php echo htmlspecialchars($task['status']); ?></td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel" style="margin-top:20px;">
        <h2>Question Bank</h2>
        <form method="POST" style="margin-bottom: 12px;">
            <?php echo cm_csrf_input(); ?>
            <input type="hidden" name="action" value="remove_demo_questions">
            <button class="danger" type="submit">Remove Old Demo Questions</button>
        </form>
        <table>
            <thead><tr><th>Subject</th><th>Question</th><th>Correct</th><th>Action</th></tr></thead>
            <tbody>
            <?php while ($question = $questions->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($question['subject']); ?></td>
                    <td>
                        <?php echo htmlspecialchars($question['question']); ?><br>
                        <span class="muted">A: <?php echo htmlspecialchars($question['choice_a']); ?></span><br>
                        <span class="muted">B: <?php echo htmlspecialchars($question['choice_b']); ?></span>
                    </td>
                    <td><?php echo htmlspecialchars($question['correct_answer']); ?></td>
                    <td>
                        <form method="POST">
                            <?php echo cm_csrf_input(); ?>
                            <input type="hidden" name="action" value="delete_question">
                            <input type="hidden" name="question_id" value="<?php echo (int)$question['id']; ?>">
                            <button class="danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </section>

    <section class="panel" style="margin-top:20px;">
        <h2>7-Day Productivity Trend</h2>
        <?php if (!$productivity_rows || $productivity_rows->num_rows === 0): ?>
            <p class="muted">No recent productivity data yet.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Date</th><th>Created</th><th>Completed</th><th>Planned Minutes</th></tr></thead>
                <tbody>
                <?php while ($row = $productivity_rows->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['day']); ?></td>
                        <td><?php echo (int)$row['created_tasks']; ?></td>
                        <td><?php echo (int)$row['completed_tasks']; ?></td>
                        <td><?php echo (int)$row['planned_minutes']; ?></td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
</body>
</html>

<?php

function cm_user_id()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }

    return (int)$_SESSION['user_id'];
}

function cm_user_id_from_subdir()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php");
        exit();
    }

    return (int)$_SESSION['user_id'];
}

function cm_require_admin()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php");
        exit();
    }

    if (($_SESSION['role'] ?? 'student') !== 'admin') {
        http_response_code(403);
        exit('Access denied. Admin role required.');
    }
}

function cm_csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function cm_csrf_input()
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(cm_csrf_token(), ENT_QUOTES) . '">';
}

function cm_verify_csrf()
{
    $posted = $_POST['csrf_token'] ?? '';
    if (!$posted || !hash_equals($_SESSION['csrf_token'] ?? '', $posted)) {
        http_response_code(419);
        exit('Invalid form token. Please refresh and try again.');
    }
}

function cm_column_exists($conn, $table, $column)
{
    $table = $conn->real_escape_string($table);
    $column = $conn->real_escape_string($column);
    try {
        $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
        return $result && $result->num_rows > 0;
    } catch (mysqli_sql_exception $e) {
        return false;
    }
}

function cm_add_column($conn, $table, $column, $definition)
{
    if (!cm_column_exists($conn, $table, $column)) {
        try {
            $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        } catch (mysqli_sql_exception $e) {
            if (stripos($e->getMessage(), 'Duplicate column') === false) {
                throw $e;
            }
        }
    }
}

function cm_ensure_game_schema($conn)
{
    cm_add_column($conn, 'tasks', 'subject', "VARCHAR(100) DEFAULT 'General'");
    cm_add_column($conn, 'tasks', 'difficulty', "VARCHAR(40) DEFAULT 'Normal'");
    cm_add_column($conn, 'tasks', 'quest_type', "VARCHAR(60) DEFAULT 'Quiz Battle'");
    cm_add_column($conn, 'tasks', 'is_boss', "TINYINT(1) DEFAULT 0");
    cm_add_column($conn, 'tasks', 'reward_gold', "INT DEFAULT 50");
    cm_add_column($conn, 'tasks', 'reward_xp', "INT DEFAULT 100");
    cm_add_column($conn, 'tasks', 'priority', "VARCHAR(20) DEFAULT 'Medium'");
    cm_add_column($conn, 'tasks', 'due_date', "DATE NULL");
    cm_add_column($conn, 'tasks', 'estimated_minutes', "INT DEFAULT 30");
    cm_add_column($conn, 'tasks', 'reminder_sent', "TINYINT(1) DEFAULT 0");

    cm_add_column($conn, 'users', 'streak_days', "INT DEFAULT 0");
    cm_add_column($conn, 'users', 'last_daily_date', "DATE NULL");
    cm_add_column($conn, 'users', 'role', "VARCHAR(20) DEFAULT 'student'");

    $admin_count = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'admin'")->fetch_assoc()['total'] ?? 0;
    if ((int)$admin_count === 0) {
        $conn->query("UPDATE users SET role = 'admin' WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM users) AS first_user)");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS quest_steps (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            step_title VARCHAR(255) NOT NULL,
            step_type VARCHAR(60) DEFAULT 'Quiz',
            status VARCHAR(30) DEFAULT 'Pending',
            sort_order INT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS loot_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            task_id INT NOT NULL,
            loot_name VARCHAR(120) NOT NULL,
            rarity VARCHAR(40) NOT NULL,
            gold_bonus INT DEFAULT 0,
            xp_bonus INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS battle_answers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            task_id INT NOT NULL,
            subject VARCHAR(100) NOT NULL,
            selected_skill VARCHAR(40) DEFAULT 'quick',
            is_correct TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS quiz_library (
            id INT AUTO_INCREMENT PRIMARY KEY,
            subject VARCHAR(100) NOT NULL,
            question TEXT NOT NULL,
            choice_a TEXT NOT NULL,
            choice_b TEXT NOT NULL,
            correct_answer CHAR(1) NOT NULL,
            explanation TEXT
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS inventory (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            item_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            task_id INT NULL,
            title VARCHAR(160) NOT NULL,
            message TEXT NOT NULL,
            notification_type VARCHAR(40) DEFAULT 'Reminder',
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    if (cm_column_exists($conn, 'shop_items', 'id')) {
        cm_add_column($conn, 'shop_items', 'item_type', "VARCHAR(80) DEFAULT 'Cosmetic'");
    }

    cm_remove_old_demo_questions($conn);
    cm_seed_quizzes($conn);
    cm_seed_shop_items($conn);
}

function cm_remove_old_demo_questions($conn)
{
    try {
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
    } catch (mysqli_sql_exception $e) {
        return;
    }
}

function cm_seed_quizzes($conn)
{
    $rows = [
        ['Python', 'A login page stores the logged-in user ID in $_SESSION. What is the main reason for calling session_start() before reading it?', 'It opens the current session data so PHP can read and write $_SESSION.', 'It encrypts every password in the database automatically.', 'A', 'session_start() resumes or creates the session. Without it, $_SESSION data is not reliably available.'],
        ['Python', 'In Python, why is this condition risky: if password == "admin123"?', 'It hardcodes a secret, which is easy to leak and hard to rotate.', 'It makes Python run slower because strings are expensive.', 'A', 'Hardcoded secrets are a security risk. Passwords should be hashed and stored outside source code.'],
        ['Python', 'A function repeats the same database query in three places. What is the best refactor?', 'Move the query into one reusable function with clear parameters.', 'Copy the query again so every page is independent.', 'A', 'A small reusable function reduces duplication and keeps future changes safer.'],
        ['Python', 'When validating form input, which check should happen on the server?', 'Required fields, allowed values, and permission checks.', 'Only button color and page animation timing.', 'A', 'Client-side validation helps UX, but server-side validation protects the system.'],
        ['Science', 'A student claims a plant grew faster because of fertilizer. What makes the experiment stronger?', 'Use a control group and keep light, water, and pot size consistent.', 'Change several conditions at once to finish faster.', 'A', 'A control group and controlled variables make the conclusion more reliable.'],
        ['Science', 'Why should repeated trials be used in an experiment?', 'They reduce the chance that the result was caused by random variation.', 'They guarantee the hypothesis becomes true.', 'A', 'Repeated trials improve confidence by showing whether the result is consistent.'],
        ['Science', 'A thermometer reading rises after being held in direct sunlight. What is the likely measurement issue?', 'The instrument is measuring sunlight heating, not just air temperature.', 'The thermometer has converted Celsius into mass.', 'A', 'Measurement conditions matter. Direct sunlight can bias temperature readings.'],
        ['History', 'When comparing two historical sources that disagree, what should you check first?', 'Author, date, purpose, audience, and evidence used.', 'Which source has the more dramatic writing style.', 'A', 'Source evaluation requires context: who made it, why, when, and with what evidence.'],
        ['History', 'Why can a primary source still be biased?', 'The creator had a perspective, purpose, and limited information.', 'Primary sources are always written by anonymous authors.', 'A', 'Primary sources are valuable, but they still reflect human perspective and context.'],
        ['History', 'A cause-and-effect answer is stronger when it includes...', 'A clear link between event, reason, and consequence.', 'A long list of dates without explanation.', 'A', 'Historical reasoning needs explanation, not just memorized facts.'],
        ['General', 'You have a two-hour assignment and keep delaying it. What is the most useful first action?', 'Define a 15-minute starting task with a visible output.', 'Wait until motivation appears naturally.', 'A', 'A small concrete starting action lowers friction and creates momentum.'],
        ['General', 'Which reflection is most useful after completing a quest?', 'I understood X because I applied it to Y, but I still need to improve Z.', 'Done.', 'A', 'Good reflection identifies learning, evidence, and next improvement.']
    ];

    $stmt = $conn->prepare("
        INSERT INTO quiz_library (subject, question, choice_a, choice_b, correct_answer, explanation)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $exists = $conn->prepare("SELECT id FROM quiz_library WHERE question = ? LIMIT 1");

    foreach ($rows as $row) {
        $exists->bind_param("s", $row[1]);
        $exists->execute();
        if ($exists->get_result()->num_rows > 0) {
            continue;
        }
        $stmt->bind_param("ssssss", $row[0], $row[1], $row[2], $row[3], $row[4], $row[5]);
        $stmt->execute();
    }
}

function cm_seed_shop_items($conn)
{
    $table = $conn->query("SHOW TABLES LIKE 'shop_items'");
    if (!$table || $table->num_rows === 0) {
        $conn->query("
            CREATE TABLE shop_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_name VARCHAR(120) NOT NULL,
                item_description TEXT,
                price INT NOT NULL,
                item_type VARCHAR(80) DEFAULT 'Cosmetic'
            )
        ");
    }

    $count = $conn->query("SELECT COUNT(*) AS total FROM shop_items")->fetch_assoc()['total'] ?? 0;
    if ((int)$count > 0) {
        return;
    }

    $items = [
        ['Hint Ticket', 'Use as a learning support item when you need a clue during battle.', 35, 'Support'],
        ['Shield Token', 'A defensive badge for careful learners. Great for tough quests.', 45, 'Support'],
        ['Double XP Potion', 'A rare study booster theme item for your collection.', 80, 'Boost'],
        ['Focus Frame', 'Cosmetic profile frame for students with strong daily focus.', 60, 'Cosmetic'],
        ['Boss Key', 'A trophy item that represents readiness for boss challenges.', 120, 'Boss']
    ];

    $stmt = $conn->prepare("
        INSERT INTO shop_items (item_name, item_description, price, item_type)
        VALUES (?, ?, ?, ?)
    ");

    foreach ($items as $item) {
        $stmt->bind_param("ssis", $item[0], $item[1], $item[2], $item[3]);
        $stmt->execute();
    }
}

function cm_subject_config($subject)
{
    $configs = [
        'Python' => ['monster' => 'Syntax Serpent', 'trait' => 'Combo damage grows faster on correct answers.', 'icon' => 'PY'],
        'Science' => ['monster' => 'Lab Mutant', 'trait' => 'Higher HP, but shield actions are stronger.', 'icon' => 'SC'],
        'History' => ['monster' => 'Timeline Phantom', 'trait' => 'Wrong answers hurt your combo more.', 'icon' => 'HX'],
        'General' => ['monster' => 'Focus Guardian', 'trait' => 'Balanced enemy for general study quests.', 'icon' => 'FG']
    ];

    return $configs[$subject] ?? $configs['General'];
}

function cm_difficulty_config($difficulty, $is_boss = false)
{
    $configs = [
        'Easy' => ['hp' => 90, 'gold' => 35, 'xp' => 60],
        'Normal' => ['hp' => 130, 'gold' => 55, 'xp' => 90],
        'Hard' => ['hp' => 180, 'gold' => 85, 'xp' => 130]
    ];

    $config = $configs[$difficulty] ?? $configs['Normal'];
    if ($is_boss) {
        $config['hp'] += 90;
        $config['gold'] += 80;
        $config['xp'] += 120;
    }

    return $config;
}

function cm_step_templates($title, $quest_type, $is_boss = false)
{
    if ($is_boss) {
        return [
            ['Boss Warm Up', 'Quiz'],
            ['Mixed Skill Check', 'Quiz'],
            ['Pressure Round', 'Quiz'],
            ['Final Reflection', 'Reflection']
        ];
    }

    if ($quest_type === 'Coding Practice') {
        return [
            ['Understand the requirement', 'Quiz'],
            ['Choose the correct code idea', 'Quiz'],
            ['Final reflection: what did you build?', 'Reflection']
        ];
    }

    if ($quest_type === 'Reading Mission') {
        return [
            ['Preview the main idea', 'Quiz'],
            ['Check key detail', 'Quiz'],
            ['Write one learning takeaway', 'Reflection']
        ];
    }

    return [
        ['Warm up: start the objective', 'Quiz'],
        ['Skill check: prove understanding', 'Quiz'],
        ['Final strike: reflect on learning', 'Reflection']
    ];
}

function cm_create_steps($conn, $task_id, $title, $quest_type, $is_boss = false)
{
    $steps = cm_step_templates($title, $quest_type, $is_boss);
    $stmt = $conn->prepare("
        INSERT INTO quest_steps (task_id, step_title, step_type, sort_order)
        VALUES (?, ?, ?, ?)
    ");

    foreach ($steps as $index => $step) {
        $order = $index + 1;
        $stmt->bind_param("issi", $task_id, $step[0], $step[1], $order);
        $stmt->execute();
    }
}

function cm_ensure_steps_for_task($conn, $task)
{
    if (!$task) {
        return;
    }

    $task_id = (int)$task['id'];
    $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM quest_steps WHERE task_id = ?");
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);

    if ($total === 0) {
        cm_create_steps(
            $conn,
            $task_id,
            $task['title'] ?? 'Learning Quest',
            $task['quest_type'] ?? 'Quiz Battle',
            (int)($task['is_boss'] ?? 0) === 1
        );
    }
}

function cm_get_active_task($conn, $user_id)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM tasks
        WHERE user_id = ? AND status = 'Pending'
        ORDER BY id ASC
        LIMIT 1
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function cm_get_task_backlog($conn, $user_id)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM tasks
        WHERE user_id = ? AND status = 'Pending'
        ORDER BY
            CASE priority WHEN 'High' THEN 1 WHEN 'Medium' THEN 2 ELSE 3 END,
            due_date IS NULL,
            due_date ASC,
            id ASC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result();
}

function cm_get_steps($conn, $task_id)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM quest_steps
        WHERE task_id = ?
        ORDER BY sort_order ASC
    ");
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    return $stmt->get_result();
}

function cm_complete_next_step($conn, $task_id)
{
    $stmt = $conn->prepare("
        SELECT id
        FROM quest_steps
        WHERE task_id = ? AND status = 'Pending'
        ORDER BY sort_order ASC
        LIMIT 1
    ");
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $step = $stmt->get_result()->fetch_assoc();

    if (!$step) {
        return;
    }

    $update = $conn->prepare("UPDATE quest_steps SET status = 'Completed' WHERE id = ?");
    $update->bind_param("i", $step['id']);
    $update->execute();
}

function cm_steps_remaining($conn, $task_id)
{
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM quest_steps
        WHERE task_id = ? AND status = 'Pending'
    ");
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    return (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
}

function cm_roll_loot()
{
    $roll = random_int(1, 100);

    if ($roll >= 95) {
        return ['name' => 'Legendary Boss Key Fragment', 'rarity' => 'Legendary', 'gold' => 80, 'xp' => 80];
    }
    if ($roll >= 78) {
        return ['name' => 'Epic Double XP Potion', 'rarity' => 'Epic', 'gold' => 35, 'xp' => 60];
    }
    if ($roll >= 48) {
        return ['name' => 'Rare Hint Ticket', 'rarity' => 'Rare', 'gold' => 20, 'xp' => 25];
    }

    return ['name' => 'Common Gold Cache', 'rarity' => 'Common', 'gold' => 10, 'xp' => 10];
}

function cm_update_user_rewards($conn, $user_id, $gold, $xp)
{
    $stmt = $conn->prepare("
        UPDATE users
        SET gold = gold + ?,
            xp = (xp + ?) % 100,
            level = level + FLOOR((xp + ?) / 100)
        WHERE id = ?
    ");
    $stmt->bind_param("iiii", $gold, $xp, $xp, $user_id);
    $stmt->execute();
}

function cm_refresh_streak($conn, $user_id)
{
    $today = cm_today();
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    $stmt = $conn->prepare("SELECT streak_days, last_daily_date FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || ($user['last_daily_date'] ?? null) === $today) {
        return;
    }

    $new_streak = (($user['last_daily_date'] ?? null) === $yesterday) ? ((int)$user['streak_days'] + 1) : 1;
    $update = $conn->prepare("UPDATE users SET streak_days = ?, last_daily_date = ? WHERE id = ?");
    $update->bind_param("isi", $new_streak, $today, $user_id);
    $update->execute();
}

function cm_create_notification($conn, $user_id, $task_id, $title, $message, $type = 'Reminder')
{
    $stmt = $conn->prepare("
        INSERT INTO notifications (user_id, task_id, title, message, notification_type)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("iisss", $user_id, $task_id, $title, $message, $type);
    $stmt->execute();
}

function cm_generate_due_notifications($conn, $user_id)
{
    $today = cm_today();
    $soon = date('Y-m-d', strtotime('+2 days'));

    $stmt = $conn->prepare("
        SELECT id, title, due_date, priority
        FROM tasks
        WHERE user_id = ?
          AND status = 'Pending'
          AND due_date IS NOT NULL
          AND due_date <= ?
          AND reminder_sent = 0
    ");
    $stmt->bind_param("is", $user_id, $soon);
    $stmt->execute();
    $tasks = $stmt->get_result();

    while ($task = $tasks->fetch_assoc()) {
        $type = $task['due_date'] < $today ? 'Overdue' : 'Reminder';
        $title = $type === 'Overdue' ? 'Overdue quest' : 'Quest due soon';
        $message = $task['title'] . ' is due on ' . $task['due_date'] . ' with ' . $task['priority'] . ' priority.';
        cm_create_notification($conn, $user_id, (int)$task['id'], $title, $message, $type);

        $update = $conn->prepare("UPDATE tasks SET reminder_sent = 1 WHERE id = ?");
        $update->bind_param("i", $task['id']);
        $update->execute();
    }
}

function cm_get_notifications($conn, $user_id, $limit = 5)
{
    $stmt = $conn->prepare("
        SELECT *
        FROM notifications
        WHERE user_id = ?
        ORDER BY is_read ASC, id DESC
        LIMIT ?
    ");
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    return $stmt->get_result();
}

function cm_productivity_stats($conn, $user_id)
{
    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS total_tasks,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_tasks,
            SUM(CASE WHEN status = 'Pending' AND due_date IS NOT NULL AND due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_tasks,
            SUM(CASE WHEN status = 'Completed' AND due_date IS NOT NULL AND due_date >= DATE(created_at) THEN 1 ELSE 0 END) AS completed_with_due_date,
            SUM(CASE WHEN status = 'Completed' THEN estimated_minutes ELSE 0 END) AS focused_minutes
        FROM tasks
        WHERE user_id = ?
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stats = $stmt->get_result()->fetch_assoc();

    $total = max(1, (int)($stats['total_tasks'] ?? 0));
    $stats['completion_rate'] = round(((int)($stats['completed_tasks'] ?? 0) / $total) * 100);
    return $stats;
}

function cm_log_battle_answer($conn, $user_id, $task_id, $subject, $skill, $is_correct)
{
    $stmt = $conn->prepare("
        INSERT INTO battle_answers (user_id, task_id, subject, selected_skill, is_correct)
        VALUES (?, ?, ?, ?, ?)
    ");
    $correct_value = $is_correct ? 1 : 0;
    $stmt->bind_param("iissi", $user_id, $task_id, $subject, $skill, $correct_value);
    $stmt->execute();
}

function cm_today()
{
    return date('Y-m-d');
}
?>

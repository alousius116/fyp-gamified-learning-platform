<?php
session_start();
include 'config/db.php';
include 'includes/game_helpers.php';

cm_ensure_game_schema($conn);

$user_id = cm_user_id();
$task = cm_get_active_task($conn, $user_id);

if (!$task) {
    header("Location: tasks.php");
    exit();
}

cm_ensure_steps_for_task($conn, $task);

$subject = $task['subject'] ?? 'General';
$difficulty = $task['difficulty'] ?? 'Normal';
$is_boss = (int)($task['is_boss'] ?? 0) === 1;
$subject_config = cm_subject_config($subject);
$difficulty_config = cm_difficulty_config($difficulty, $is_boss);
$max_hp = $difficulty_config['hp'];

if (!isset($_SESSION['battle_task_id']) || (int)$_SESSION['battle_task_id'] !== (int)$task['id']) {
    $_SESSION['battle_task_id'] = (int)$task['id'];
    $_SESSION['player_hp'] = 100;
    $_SESSION['monster_hp'] = $max_hp;
    $_SESSION['streak'] = 0;
}

$steps_result = cm_get_steps($conn, (int)$task['id']);
$steps = [];
$active_step = null;
$pending_count = 0;
while ($step = $steps_result->fetch_assoc()) {
    if (!$active_step && $step['status'] === 'Pending') {
        $active_step = $step;
    }
    if ($step['status'] === 'Pending') {
        $pending_count++;
    }
    $steps[] = $step;
}

if (!$active_step) {
    $_SESSION['monster_hp'] = 0;
}

$quiz_stmt = $conn->prepare("
    SELECT *
    FROM quiz_library
    WHERE subject = ?
    ORDER BY RAND()
    LIMIT 1
");
$quiz_stmt->bind_param("s", $subject);
$quiz_stmt->execute();
$quiz = $quiz_stmt->get_result()->fetch_assoc();

if (!$quiz) {
    $quiz = [
        'question' => 'What is the best learning move right now?',
        'choice_a' => 'Complete the next small step.',
        'choice_b' => 'Skip the step and claim the reward.',
        'correct_answer' => 'A',
        'explanation' => 'Learning progress needs a real completed action.'
    ];
}

if (random_int(0, 1) === 1) {
    $old_a = $quiz['choice_a'];
    $quiz['choice_a'] = $quiz['choice_b'];
    $quiz['choice_b'] = $old_a;
    $quiz['correct_answer'] = $quiz['correct_answer'] === 'A' ? 'B' : 'A';
}

$player_hp = (int)($_SESSION['player_hp'] ?? 100);
$monster_hp = (int)($_SESSION['monster_hp'] ?? $max_hp);
$streak = (int)($_SESSION['streak'] ?? 0);
$monster_percent = $max_hp > 0 ? min(100, max(0, ($monster_hp / $max_hp) * 100)) : 0;
$battle_events = [
    ['name' => 'Focus Surge', 'desc' => 'Correct answers deal +8 damage this round.', 'damage_bonus' => 8, 'penalty_bonus' => 0, 'heal' => 0],
    ['name' => 'Pressure Spike', 'desc' => 'Wrong answers cost +6 HP this round.', 'damage_bonus' => 0, 'penalty_bonus' => 6, 'heal' => 0],
    ['name' => 'Second Wind', 'desc' => 'Correct answers restore 8 HP this round.', 'damage_bonus' => 0, 'penalty_bonus' => 0, 'heal' => 8],
    ['name' => 'Clear Mind', 'desc' => 'A stable round with no extra modifier.', 'damage_bonus' => 0, 'penalty_bonus' => 0, 'heal' => 0]
];
$battle_event = $battle_events[array_rand($battle_events)];
$taunts = [
    'Python' => 'Show me code that can survive a real bug.',
    'Science' => 'Evidence first. Guesswork will not pass.',
    'History' => 'Context decides whether your answer stands.',
    'General' => 'Focus is built one decision at a time.'
];
$monster_taunt = $taunts[$subject] ?? $taunts['General'];
$theme_classes = [
    'Python' => 'theme-python',
    'Science' => 'theme-science',
    'History' => 'theme-history',
    'General' => 'theme-general'
];
$theme_class = $theme_classes[$subject] ?? 'theme-general';
$avatar_classes = [
    'Python' => 'avatar-serpent',
    'Science' => 'avatar-mutant',
    'History' => 'avatar-phantom',
    'General' => 'avatar-guardian'
];
$avatar_class = $avatar_classes[$subject] ?? 'avatar-guardian';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Battle | CasaMeltDown</title>
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.5.1/dist/confetti.browser.min.js"></script>
    <style>
        :root { color-scheme: dark; --accent: #38bdf8; --accent2: #fbbf24; --danger: #ef4444; --panel: rgba(12, 20, 34, .9); }
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', sans-serif;
            background:
                linear-gradient(135deg, rgba(56, 189, 248, .12), transparent 32%),
                radial-gradient(circle at 76% 18%, rgba(251, 191, 36, .14), transparent 30%),
                #080d15;
            color: white;
            margin: 0;
            min-height: 100vh;
            padding: 24px;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
            background-image:
                linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
            background-size: 42px 42px;
            mask-image: radial-gradient(circle at center, black 0, transparent 72%);
        }
        body.flash-correct { animation: flashCorrect .35s; }
        body.flash-wrong { animation: flashWrong .35s; }
        @keyframes flashCorrect { 50% { background-color: #063820; } }
        @keyframes flashWrong { 50% { background-color: #3b0b12; } }
        .theme-python { --accent: #22d3ee; --accent2: #a3e635; }
        .theme-science { --accent: #34d399; --accent2: #fbbf24; }
        .theme-history { --accent: #c084fc; --accent2: #f59e0b; }
        .theme-general { --accent: #60a5fa; --accent2: #fbbf24; }
        .arena { max-width: 1220px; margin: 0 auto; display: grid; grid-template-columns: 280px 1fr; gap: 20px; position: relative; }
        .panel { background: var(--panel); border: 1px solid rgba(148, 163, 184, .28); border-radius: 8px; padding: 18px; box-shadow: 0 20px 80px rgba(0,0,0,.28); backdrop-filter: blur(8px); }
        .battlefield { min-height: 720px; display: flex; flex-direction: column; justify-content: space-between; position: relative; overflow: hidden; }
        .battlefield::before {
            content: "";
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at 50% 34%, color-mix(in srgb, var(--accent) 24%, transparent), transparent 32%),
                linear-gradient(180deg, transparent 0 56%, rgba(255,255,255,.035) 57%, transparent 58%);
            pointer-events: none;
        }
        .battlefield > * { position: relative; z-index: 1; }
        .top { display: grid; grid-template-columns: 1fr auto 1fr; gap: 18px; align-items: start; }
        .stat { background: rgba(2, 6, 23, .44); border: 1px solid rgba(148, 163, 184, .2); border-radius: 8px; padding: 12px; }
        .stat.right { text-align: right; }
        .bar { height: 18px; background: #172033; border: 1px solid rgba(219, 234, 254, .5); border-radius: 999px; overflow: hidden; margin: 8px 0; }
        .fill { height: 100%; transition: width .35s ease; }
        .player { width: <?php echo $player_hp; ?>%; background: linear-gradient(90deg, #16a34a, #86efac); }
        .monster-hp { width: <?php echo $monster_percent; ?>%; background: linear-gradient(90deg, #fb7185, #ef4444); }
        .combo { color: var(--accent2); font-weight: 900; min-width: 130px; text-align: center; background: rgba(2, 6, 23, .48); border: 1px solid rgba(251, 191, 36, .25); border-radius: 8px; padding: 12px; }
        .event-banner { margin: 16px 0; padding: 12px 14px; border-radius: 8px; background: rgba(39, 31, 14, .88); border: 1px solid #b45309; color: #fde68a; font-weight: 800; }
        .meter { height: 10px; background: #334155; border-radius: 999px; overflow: hidden; margin-top: 8px; }
        .meter-fill { height: 100%; width: <?php echo min(100, $streak * 34); ?>%; background: linear-gradient(90deg, var(--accent2), #fff7ad); transition: width .3s ease; box-shadow: 0 0 20px var(--accent2); }
        .monster-zone { display: grid; place-items: center; min-height: 320px; perspective: 900px; }
        .cinematic-stage {
            width: min(760px, 100%);
            min-height: 310px;
            position: relative;
            border: 1px solid rgba(148, 163, 184, .2);
            border-radius: 8px;
            overflow: hidden;
            background:
                linear-gradient(180deg, rgba(15, 23, 42, .5) 0 58%, rgba(2, 6, 23, .82) 59%),
                radial-gradient(circle at 74% 36%, color-mix(in srgb, var(--accent) 18%, transparent), transparent 30%);
        }
        .cinematic-stage::before {
            content: "";
            position: absolute;
            left: 8%;
            right: 8%;
            bottom: 54px;
            height: 90px;
            background:
                linear-gradient(25deg, transparent 0 47%, rgba(96, 165, 250, .28) 48% 52%, transparent 53%),
                linear-gradient(-25deg, transparent 0 47%, rgba(251, 191, 36, .2) 48% 52%, transparent 53%);
            opacity: .8;
        }
        .cinematic-stage.camera-hit { animation: cameraHit .32s both; }
        @keyframes cameraHit { 20% { transform: translateX(-8px); } 45% { transform: translateX(7px); } 70% { transform: translateX(-4px); } }
        .hero-avatar {
            position: absolute;
            left: 66px;
            bottom: 42px;
            width: 96px;
            height: 132px;
            transition: transform .45s ease, left .45s ease, bottom .45s ease;
            z-index: 5;
            animation: heroIdle 1.2s infinite alternate ease-in-out;
        }
        @keyframes heroIdle { from { transform: translateY(0); } to { transform: translateY(-5px); } }
        .hero-avatar::before {
            content: "";
            position: absolute;
            left: 24px;
            top: 0;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(145deg, #dbeafe, #60a5fa);
            border: 2px solid #bfdbfe;
            box-shadow: 0 0 18px rgba(96, 165, 250, .55);
        }
        .hero-avatar::after {
            content: "";
            position: absolute;
            left: 16px;
            top: 43px;
            width: 64px;
            height: 58px;
            border-radius: 18px 18px 12px 12px;
            background: linear-gradient(145deg, #1d4ed8, #0f172a);
            border: 2px solid #60a5fa;
        }
        .hero-face {
            position: absolute;
            left: 38px;
            top: 20px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #0f172a;
            box-shadow: 20px 0 0 #0f172a;
            z-index: 9;
        }
        .hero-arm, .hero-leg {
            position: absolute;
            border-radius: 999px;
            background: #93c5fd;
            border: 1px solid #dbeafe;
            z-index: 4;
        }
        .hero-arm.left { left: 8px; top: 54px; width: 16px; height: 52px; transform-origin: top center; animation: armSwingLeft 1s infinite alternate; }
        .hero-arm.right { right: 8px; top: 54px; width: 16px; height: 52px; transform-origin: top center; animation: armSwingRight 1s infinite alternate; }
        .hero-leg.left { left: 26px; top: 96px; width: 17px; height: 38px; transform-origin: top center; animation: legStepLeft 1s infinite alternate; }
        .hero-leg.right { right: 26px; top: 96px; width: 17px; height: 38px; transform-origin: top center; animation: legStepRight 1s infinite alternate; }
        @keyframes armSwingLeft { from { transform: rotate(12deg); } to { transform: rotate(-18deg); } }
        @keyframes armSwingRight { from { transform: rotate(-16deg); } to { transform: rotate(18deg); } }
        @keyframes legStepLeft { from { transform: rotate(-10deg); } to { transform: rotate(12deg); } }
        @keyframes legStepRight { from { transform: rotate(12deg); } to { transform: rotate(-10deg); } }
        .hero-blade {
            position: absolute;
            right: -28px;
            top: 58px;
            width: 68px;
            height: 8px;
            border-radius: 999px;
            background: #fef3c7;
            box-shadow: 0 0 16px #fbbf24;
            transform: rotate(-18deg);
            z-index: 10;
        }
        .hero-shadow, .boss-shadow {
            position: absolute;
            height: 18px;
            border-radius: 50%;
            background: rgba(0,0,0,.45);
            filter: blur(1px);
            z-index: 1;
        }
        .hero-shadow { left: 48px; bottom: 34px; width: 122px; }
        .boss-shadow { right: 86px; bottom: 42px; width: 230px; }
        .hero-avatar.route-a { transform: translate(178px, -44px) scale(1.04); }
        .hero-avatar.route-b { transform: translate(178px, 38px) scale(1.04); }
        .hero-avatar.retreat { transform: translate(-16px, 10px) rotate(-4deg); }
        .hero-avatar.attacking .hero-blade { animation: slash .34s both; }
        @keyframes slash { 45% { transform: rotate(-42deg) translateX(22px); box-shadow: 0 0 26px #fbbf24; } }
        .boss-slot {
            position: absolute;
            right: 70px;
            top: 46px;
            width: 260px;
            height: 220px;
            display: grid;
            place-items: center;
            transition: transform .25s ease;
            z-index: 4;
        }
        .boss-slot.hit { animation: bossHit .3s both; }
        @keyframes bossHit { 25% { transform: translateX(12px) rotate(2deg); } 70% { transform: translateX(-7px) rotate(-1deg); } }
        .route-label {
            position: absolute;
            left: 174px;
            padding: 7px 10px;
            border-radius: 999px;
            font-size: .78rem;
            font-weight: 950;
            background: rgba(2, 6, 23, .72);
            border: 1px solid rgba(148, 163, 184, .32);
            color: #dbeafe;
        }
        .route-label.top { top: 74px; }
        .route-label.bottom { bottom: 70px; }
        .projectile {
            position: absolute;
            left: 162px;
            bottom: 104px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: var(--accent2);
            box-shadow: 0 0 18px var(--accent2);
            opacity: 0;
            z-index: 7;
        }
        .projectile.fire-a { animation: projectileA .5s ease forwards; }
        .projectile.fire-b { animation: projectileB .5s ease forwards; }
        @keyframes projectileA { 0% { opacity: 1; transform: translate(0, 0) scale(.7); } 100% { opacity: 0; transform: translate(405px, -70px) scale(1.5); } }
        @keyframes projectileB { 0% { opacity: 1; transform: translate(0, 0) scale(.7); } 100% { opacity: 0; transform: translate(405px, 42px) scale(1.5); } }
        .monster-card {
            width: min(380px, 88%);
            aspect-ratio: 1.28;
            display: grid;
            place-items: center;
            border: 2px solid color-mix(in srgb, var(--accent) 60%, #475569);
            border-radius: 8px;
            background:
                radial-gradient(circle at center, color-mix(in srgb, var(--accent) 24%, transparent) 0, transparent 42%),
                linear-gradient(145deg, rgba(15, 23, 42, .98), rgba(2, 6, 23, .96));
            box-shadow: 0 24px 110px color-mix(in srgb, var(--accent) 20%, rgba(0,0,0,.7));
            transform: rotateX(4deg);
            position: relative;
            overflow: hidden;
        }
        .monster-card::before, .monster-card::after {
            content: "";
            position: absolute;
            border: 1px solid color-mix(in srgb, var(--accent) 55%, transparent);
            inset: 22%;
            border-radius: 50%;
            animation: pulseRing 2.4s infinite;
        }
        .monster-card::after { inset: 34%; animation-delay: .45s; }
        @keyframes pulseRing { 50% { transform: scale(1.08); opacity: .45; } }
        .monster-icon { font-size: clamp(3.4rem, 8vw, 6.4rem); font-weight: 950; letter-spacing: 0; color: #f8fafc; animation: idle 1.6s infinite alternate; text-shadow: 0 0 22px var(--accent); z-index: 2; }
        .boss-avatar { width: 176px; height: 176px; position: relative; animation: bossIdle 1.4s infinite alternate ease-in-out; z-index: 2; }
        @keyframes bossIdle { from { transform: translateY(0) scale(1); } to { transform: translateY(-9px) scale(1.025); } }
        .boss-head {
            position: absolute;
            inset: 26px 24px 18px;
            border-radius: 42% 42% 48% 48%;
            background: linear-gradient(145deg, color-mix(in srgb, var(--accent) 55%, #0f172a), #0b1220 70%);
            border: 2px solid color-mix(in srgb, var(--accent) 80%, white);
            box-shadow: inset 0 -16px 28px rgba(0,0,0,.28), 0 0 32px color-mix(in srgb, var(--accent) 45%, transparent);
        }
        .boss-eye { position: absolute; top: 72px; width: 20px; height: 14px; border-radius: 999px; background: #fef3c7; box-shadow: 0 0 16px var(--accent2); z-index: 3; }
        .boss-eye.left { left: 58px; }
        .boss-eye.right { right: 58px; }
        .boss-core { position: absolute; left: 50%; top: 104px; width: 34px; height: 34px; transform: translateX(-50%); border-radius: 50%; background: var(--accent2); box-shadow: 0 0 20px var(--accent2); z-index: 3; }
        .boss-arm {
            position: absolute;
            top: 86px;
            width: 22px;
            height: 72px;
            border-radius: 999px;
            background: color-mix(in srgb, var(--accent) 50%, #0f172a);
            border: 1px solid color-mix(in srgb, var(--accent) 70%, white);
            transform-origin: top center;
            z-index: 1;
        }
        .boss-arm.left { left: 18px; animation: bossArmLeft 1.2s infinite alternate; }
        .boss-arm.right { right: 18px; animation: bossArmRight 1.2s infinite alternate; }
        @keyframes bossArmLeft { from { transform: rotate(22deg); } to { transform: rotate(-8deg); } }
        @keyframes bossArmRight { from { transform: rotate(-22deg); } to { transform: rotate(8deg); } }
        .boss-avatar.casting .boss-core { animation: coreCast .45s both; }
        @keyframes coreCast { 50% { transform: translateX(-50%) scale(1.45); filter: brightness(1.5); } }
        .boss-mark { position: absolute; left: 50%; top: 39px; transform: translateX(-50%); color: #f8fafc; font-weight: 950; font-size: 1.05rem; z-index: 4; text-shadow: 0 0 12px rgba(255,255,255,.45); }
        .boss-halo { position: absolute; left: 50%; top: 12px; width: 124px; height: 32px; transform: translateX(-50%); border: 3px solid color-mix(in srgb, var(--accent) 70%, transparent); border-radius: 50%; box-shadow: 0 0 22px color-mix(in srgb, var(--accent) 38%, transparent); }
        .boss-horn { position: absolute; top: 18px; width: 34px; height: 56px; background: color-mix(in srgb, var(--accent) 64%, #0f172a); clip-path: polygon(50% 0, 100% 100%, 0 100%); z-index: 1; }
        .boss-horn.left { left: 30px; transform: rotate(-22deg); }
        .boss-horn.right { right: 30px; transform: rotate(22deg); }
        .avatar-serpent .boss-head { border-radius: 50% 50% 38% 38%; }
        .avatar-serpent .boss-halo { display: none; }
        .avatar-serpent .boss-core { width: 48px; border-radius: 18px; }
        .avatar-mutant .boss-head { border-radius: 38% 54% 44% 50%; filter: hue-rotate(22deg); }
        .avatar-mutant .boss-halo { border-style: dashed; }
        .avatar-phantom .boss-head { opacity: .88; border-radius: 50% 50% 46% 46%; }
        .avatar-phantom .boss-horn { display: none; }
        .avatar-guardian .boss-horn { display: none; }
        .avatar-guardian .boss-head { border-radius: 32% 32% 48% 48%; }
        /* Polished 2D sprite pass: cleaner silhouettes, less assembled-shape clutter. */
        .cinematic-stage {
            background:
                linear-gradient(180deg, rgba(8, 13, 22, .12), rgba(8, 13, 22, .65) 58%, rgba(2, 6, 23, .95) 59%),
                radial-gradient(circle at 74% 32%, color-mix(in srgb, var(--accent) 26%, transparent), transparent 34%),
                linear-gradient(120deg, rgba(255,255,255,.06), transparent 42%);
            box-shadow: inset 0 0 70px rgba(0,0,0,.45), 0 22px 70px rgba(0,0,0,.28);
        }
        .cinematic-stage::before {
            left: 0;
            right: 0;
            bottom: 0;
            height: 112px;
            background:
                radial-gradient(ellipse at center, rgba(148, 163, 184, .2), transparent 58%),
                repeating-linear-gradient(90deg, rgba(255,255,255,.055) 0 1px, transparent 1px 72px);
            transform: skewY(-2deg);
            opacity: .65;
        }
        .hero-avatar {
            width: 102px;
            height: 132px;
            filter: drop-shadow(0 18px 18px rgba(0,0,0,.42));
        }
        .hero-avatar::before {
            left: 29px;
            top: 2px;
            width: 44px;
            height: 44px;
            background:
                linear-gradient(145deg, #f8fafc, #93c5fd 62%, #1d4ed8);
            border: 2px solid rgba(219, 234, 254, .88);
            box-shadow: inset -8px -10px 0 rgba(37, 99, 235, .2), 0 0 18px rgba(96, 165, 250, .48);
        }
        .hero-avatar::after {
            left: 20px;
            top: 42px;
            width: 62px;
            height: 74px;
            border-radius: 26px 26px 18px 18px;
            background:
                linear-gradient(135deg, rgba(255,255,255,.18), transparent 36%),
                linear-gradient(165deg, #2563eb, #172554 72%);
            border: 2px solid rgba(147, 197, 253, .86);
            box-shadow: inset 0 -16px 0 rgba(15, 23, 42, .32), 0 0 22px rgba(37, 99, 235, .22);
        }
        .hero-face {
            left: 40px;
            top: 19px;
            width: 24px;
            height: 8px;
            border-radius: 999px;
            background: #0f172a;
            box-shadow: 0 0 10px rgba(15, 23, 42, .4);
        }
        .hero-face::after {
            content: "";
            position: absolute;
            left: 5px;
            top: 2px;
            width: 14px;
            height: 3px;
            border-radius: 999px;
            background: #bfdbfe;
            box-shadow: 0 0 8px #bfdbfe;
        }
        .hero-arm.left, .hero-arm.right {
            top: 56px;
            width: 14px;
            height: 46px;
            background: linear-gradient(#bfdbfe, #2563eb);
            border-color: rgba(191, 219, 254, .7);
            z-index: 7;
        }
        .hero-arm.left { left: 8px; }
        .hero-arm.right { right: 7px; }
        .hero-leg.left, .hero-leg.right {
            top: 106px;
            height: 26px;
            width: 18px;
            background: #0f172a;
            border-color: #334155;
        }
        .hero-leg.left { left: 28px; }
        .hero-leg.right { right: 28px; }
        .hero-blade {
            right: -34px;
            top: 62px;
            width: 76px;
            height: 10px;
            background: linear-gradient(90deg, #f8fafc, #fbbf24);
            clip-path: polygon(0 28%, 84% 0, 100% 50%, 84% 100%, 0 72%);
            border-radius: 0;
            transform: rotate(-14deg);
        }
        .monster-card {
            width: 250px;
            height: 250px;
            aspect-ratio: auto;
            border: 0;
            background:
                radial-gradient(circle at 50% 44%, color-mix(in srgb, var(--accent) 32%, transparent), transparent 40%),
                linear-gradient(180deg, rgba(15, 23, 42, .78), rgba(2, 6, 23, .94));
            box-shadow: none;
            overflow: visible;
        }
        .monster-card::before {
            inset: 12px;
            border: 1px solid color-mix(in srgb, var(--accent) 36%, transparent);
            background: radial-gradient(circle, transparent 58%, rgba(255,255,255,.035) 59%);
            opacity: .75;
        }
        .monster-card::after {
            inset: 34px;
            border-color: color-mix(in srgb, var(--accent2) 32%, transparent);
            opacity: .55;
        }
        .boss-avatar {
            width: 210px;
            height: 210px;
            filter: drop-shadow(0 24px 22px rgba(0,0,0,.45));
        }
        .boss-head {
            inset: 34px 30px 24px;
            border-radius: 34px 34px 54px 54px;
            background:
                linear-gradient(145deg, rgba(255,255,255,.16), transparent 32%),
                linear-gradient(165deg, color-mix(in srgb, var(--accent) 68%, #0f172a), #111827 72%);
            border: 2px solid color-mix(in srgb, var(--accent) 72%, white);
            box-shadow: inset 0 -24px 0 rgba(2, 6, 23, .28), 0 0 34px color-mix(in srgb, var(--accent) 34%, transparent);
        }
        .boss-eye {
            top: 88px;
            width: 34px;
            height: 10px;
            border-radius: 999px;
            background: #f8fafc;
            box-shadow: 0 0 16px var(--accent2), inset 0 0 8px var(--accent2);
        }
        .boss-eye.left { left: 58px; }
        .boss-eye.right { right: 58px; }
        .boss-core {
            top: 128px;
            width: 44px;
            height: 44px;
            border: 3px solid rgba(255,255,255,.5);
            background:
                radial-gradient(circle, #fff 0 12%, var(--accent2) 13% 58%, transparent 60%),
                var(--accent2);
        }
        .boss-mark {
            top: 49px;
            font-size: .92rem;
            padding: 4px 8px;
            border-radius: 999px;
            background: rgba(2, 6, 23, .52);
            border: 1px solid rgba(255,255,255,.18);
        }
        .boss-arm {
            display: none;
        }
        .boss-horn {
            top: 12px;
            width: 42px;
            height: 66px;
            background: linear-gradient(180deg, color-mix(in srgb, var(--accent2) 72%, white), color-mix(in srgb, var(--accent) 70%, #0f172a));
            filter: drop-shadow(0 0 14px color-mix(in srgb, var(--accent) 38%, transparent));
        }
        .boss-horn.left { left: 36px; transform: rotate(-18deg); }
        .boss-horn.right { right: 36px; transform: rotate(18deg); }
        .boss-halo {
            top: 12px;
            width: 150px;
            height: 38px;
            border-width: 2px;
            opacity: .85;
        }
        .avatar-serpent .boss-head {
            border-radius: 54px 54px 74px 74px;
            clip-path: polygon(50% 0, 88% 18%, 100% 58%, 76% 100%, 24% 100%, 0 58%, 12% 18%);
        }
        .avatar-serpent .boss-core {
            width: 62px;
            border-radius: 18px;
        }
        .avatar-serpent .boss-horn {
            display: block;
            width: 30px;
            height: 88px;
        }
        .avatar-mutant .boss-head {
            border-radius: 42% 56% 48% 58%;
            background:
                radial-gradient(circle at 70% 28%, rgba(255,255,255,.22), transparent 14%),
                linear-gradient(145deg, rgba(255,255,255,.14), transparent 30%),
                linear-gradient(165deg, color-mix(in srgb, var(--accent) 72%, #064e3b), #052e2b 74%);
        }
        .avatar-mutant .boss-halo {
            border-style: solid;
            transform: translateX(-50%) rotate(-10deg);
        }
        .avatar-phantom .boss-head {
            border-radius: 52% 52% 42% 42%;
            opacity: .92;
            clip-path: polygon(50% 0, 88% 20%, 92% 70%, 72% 100%, 55% 82%, 38% 100%, 12% 70%, 14% 20%);
        }
        .avatar-phantom .boss-eye {
            height: 14px;
            width: 24px;
            background: #e9d5ff;
        }
        .avatar-guardian .boss-head {
            border-radius: 26px 26px 64px 64px;
            clip-path: polygon(18% 0, 82% 0, 100% 28%, 92% 82%, 50% 100%, 8% 82%, 0 28%);
        }
        .avatar-guardian .boss-halo {
            display: block;
        }
        @keyframes idle { from { transform: translateY(0); } to { transform: translateY(-12px); } }
        .shake { animation: shake .24s both; }
        @keyframes shake { 25% { transform: translateX(-8px); } 50% { transform: translateX(8px); } 75% { transform: translateX(-6px); } }
        .question { background: rgba(13, 20, 34, .94); border: 1px solid color-mix(in srgb, var(--accent) 70%, #2563eb); border-radius: 8px; padding: 18px; box-shadow: inset 0 1px 0 rgba(255,255,255,.05); }
        .choices { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 12px; }
        .choice { padding: 16px; background: #1e293b; border: 2px solid #334155; border-radius: 8px; color: white; cursor: pointer; text-align: left; font-weight: 700; transition: transform .18s ease, border-color .18s ease, background .18s ease; position: relative; overflow: hidden; }
        .choice::before { content: attr(data-route); display: block; color: var(--accent2); font-size: .78rem; letter-spacing: .08em; margin-bottom: 6px; }
        .choice:hover { border-color: var(--accent); background: #17324f; transform: translateY(-2px); }
        .choice.route-a { border-color: color-mix(in srgb, var(--accent) 38%, #334155); }
        .choice.route-b { border-color: color-mix(in srgb, var(--accent2) 38%, #334155); }
        .combat-grid { display: grid; grid-template-columns: 1fr 250px; gap: 14px; margin-top: 14px; }
        .skills { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; }
        .skill { padding: 12px; background: #0b1220; border: 1px solid #334155; border-radius: 8px; color: #dbeafe; cursor: pointer; text-align: center; font-weight: 800; min-height: 72px; transition: transform .18s ease, border-color .18s ease; }
        .skill:hover { transform: translateY(-2px); border-color: var(--accent); }
        .skill.active { border-color: var(--accent2); color: #fde68a; background: #29200d; box-shadow: 0 0 22px rgba(251, 191, 36, .18); }
        .skill.locked { color: #64748b; border-color: #263244; cursor: not-allowed; }
        .muted { color: #a8b3c7; }
        .taunt { text-align: center; color: #cbd5e1; font-weight: 800; min-height: 24px; }
        .battle-log { background: rgba(2, 6, 23, .58); border: 1px solid rgba(148, 163, 184, .22); border-radius: 8px; padding: 12px; min-height: 104px; max-height: 136px; overflow: hidden; }
        .battle-log h4 { margin: 0 0 8px; color: #bfdbfe; }
        .battle-log p { margin: 6px 0; color: #cbd5e1; font-size: .88rem; }
        .steps { display: grid; gap: 9px; }
        .step { padding: 11px; border: 1px solid #314158; background: #0b1220; border-radius: 8px; }
        .step.done { border-color: #22c55e; color: #bbf7d0; }
        .step.active { border-color: #60a5fa; color: #bfdbfe; }
        textarea { box-sizing: border-box; width: 100%; min-height: 90px; margin-top: 12px; padding: 12px; background: #0b1220; border: 1px solid #314158; border-radius: 8px; color: white; resize: vertical; }
        button.action { width: 100%; margin-top: 12px; padding: 14px; border: 0; border-radius: 8px; background: #2563eb; color: white; font-weight: 900; cursor: pointer; }
        .hidden { display: none; }
        .result { text-align: center; padding: 30px; }
        .loot { display: inline-block; margin: 14px 0; padding: 14px 18px; border-radius: 8px; background: #271f0e; border: 1px solid #b45309; color: #fde68a; font-weight: 900; }
        .damage-pop { position: fixed; z-index: 20; color: #fca5a5; font-size: 2rem; font-weight: 950; pointer-events: none; animation: flyUp .8s forwards; }
        @keyframes flyUp { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-70px); } }
        .spark { position: fixed; z-index: 19; width: 8px; height: 8px; border-radius: 50%; background: var(--accent2); pointer-events: none; animation: spark .55s forwards; }
        @keyframes spark { to { opacity: 0; transform: translate(var(--x), var(--y)) scale(.2); } }
        @media (max-width: 980px) { .arena, .top, .choices, .skills, .combat-grid { grid-template-columns: 1fr; } .stat.right { text-align: left; } body { padding: 16px; } }
    </style>
</head>
<body class="<?php echo htmlspecialchars($theme_class); ?>">
<div class="arena">
    <aside class="panel">
        <h2>Battle Route</h2>
        <p class="muted"><?php echo htmlspecialchars($task['title']); ?></p>
        <div class="steps">
            <?php foreach ($steps as $step): ?>
                <?php
                $class = $step['status'] === 'Completed' ? 'done' : '';
                if ($active_step && (int)$active_step['id'] === (int)$step['id']) {
                    $class = 'active';
                }
                ?>
                <div class="step <?php echo $class; ?>">
                    <strong><?php echo htmlspecialchars($step['step_title']); ?></strong><br>
                    <small><?php echo htmlspecialchars($step['step_type']); ?> | <?php echo htmlspecialchars($step['status']); ?></small>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted">Enemy trait: <?php echo htmlspecialchars($subject_config['trait']); ?></p>
        <a href="tasks.php" style="color:#7dd3fc; text-decoration:none; font-weight:800;">Back to Quest Board</a>
    </aside>

    <main class="panel battlefield">
        <section id="battle-ui">
            <div class="top">
                <div class="stat">
                    <strong>Hero</strong>
                    <div class="bar"><div id="pBar" class="fill player"></div></div>
                    <small>HP: <span id="pText"><?php echo $player_hp; ?></span>/100</small>
                </div>
                <div class="combo" id="comboText"><?php echo $streak > 1 ? 'COMBO x' . $streak : ''; ?></div>
                <div class="stat right">
                    <strong><?php echo htmlspecialchars($subject_config['monster']); ?></strong>
                    <div class="bar"><div id="mBar" class="fill monster-hp"></div></div>
                    <small>HP: <span id="mText"><?php echo $monster_hp; ?></span>/<?php echo $max_hp; ?></small>
                </div>
            </div>

            <div class="event-banner">
                <?php echo htmlspecialchars($battle_event['name']); ?>: <?php echo htmlspecialchars($battle_event['desc']); ?>
                <div class="meter"><div id="limitMeter" class="meter-fill"></div></div>
                <small>Limit Break charges at combo x3.</small>
            </div>

            <div class="monster-zone">
                <div class="cinematic-stage" id="stage">
                    <span class="hero-shadow"></span>
                    <span class="boss-shadow"></span>
                    <span class="route-label top">Route A: direct strike</span>
                    <span class="route-label bottom">Route B: tactical flank</span>
                    <div class="hero-avatar" id="heroAvatar">
                        <span class="hero-face"></span>
                        <span class="hero-arm left"></span>
                        <span class="hero-arm right"></span>
                        <span class="hero-leg left"></span>
                        <span class="hero-leg right"></span>
                        <span class="hero-blade"></span>
                    </div>
                    <span class="projectile" id="projectile"></span>
                    <div class="boss-slot" id="bossSlot">
                        <div class="monster-card">
                            <div id="monsterIcon" class="boss-avatar <?php echo htmlspecialchars($avatar_class); ?>">
                                <span class="boss-halo"></span>
                                <span class="boss-horn left"></span>
                                <span class="boss-horn right"></span>
                                <span class="boss-arm left"></span>
                                <span class="boss-arm right"></span>
                                <span class="boss-head"></span>
                                <span class="boss-eye left"></span>
                                <span class="boss-eye right"></span>
                                <span class="boss-core"></span>
                                <span class="boss-mark"><?php echo htmlspecialchars($subject_config['icon']); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="taunt" id="tauntText"><?php echo htmlspecialchars($monster_taunt); ?></div>

            <?php if ($active_step && $active_step['step_type'] === 'Reflection'): ?>
                <div class="question">
                    <h3>Final Strike: Reflection</h3>
                    <p class="muted">Write one clear sentence about what you learned or completed. This confirms the task was not just clicked through.</p>
                    <textarea id="reflection" placeholder="Example: I learned how session_start keeps user login data across pages."></textarea>
                    <button class="action" onclick="completeReflection()">Submit Reflection Strike</button>
                    <p id="feedback" class="muted"></p>
                </div>
            <?php else: ?>
                <div class="question">
                    <h3><?php echo $active_step ? htmlspecialchars($active_step['step_title']) : 'Quest Clear'; ?></h3>
                    <p><?php echo htmlspecialchars($quiz['question']); ?></p>
                    <div class="choices">
                        <button class="choice route-a" data-route="PATH A" onclick="answerQuestion('A')">A. <?php echo htmlspecialchars($quiz['choice_a']); ?></button>
                        <button class="choice route-b" data-route="PATH B" onclick="answerQuestion('B')">B. <?php echo htmlspecialchars($quiz['choice_b']); ?></button>
                    </div>
                    <div class="combat-grid">
                        <div class="skills">
                            <button class="skill active" id="skill-quick" onclick="selectSkill('quick')">Quick Strike<br><small>steady damage</small></button>
                            <button class="skill" id="skill-focus" onclick="selectSkill('focus')">Focus Blast<br><small>high risk</small></button>
                            <button class="skill" id="skill-shield" onclick="selectSkill('shield')">Shield Guard<br><small>low penalty</small></button>
                            <button class="skill" id="skill-hint" onclick="showHint()">Hint Scan<br><small>show clue</small></button>
                            <button class="skill <?php echo $streak >= 3 ? '' : 'locked'; ?>" id="skill-limit" onclick="selectSkill('limit')">Limit Break<br><small>combo x3</small></button>
                        </div>
                        <div class="battle-log" id="battleLog">
                            <h4>Battle Log</h4>
                            <p><?php echo htmlspecialchars($battle_event['name']); ?> is active.</p>
                            <p><?php echo htmlspecialchars($subject_config['monster']); ?> is watching your answer.</p>
                        </div>
                    </div>
                    <p id="feedback" class="muted"></p>
                </div>
            <?php endif; ?>
        </section>

        <section id="result" class="result hidden">
            <h1 id="resultTitle"></h1>
            <p id="resultText"></p>
            <div id="lootPreview" class="loot hidden">Loot will be rolled after collection</div>
            <button class="action" onclick="finishBattle()">Continue</button>
        </section>
    </main>
</div>

<script>
let playerHP = <?php echo $player_hp; ?>;
let monsterHP = <?php echo $monster_hp; ?>;
let streak = <?php echo $streak; ?>;
let selectedSkill = "quick";
const maxMonsterHP = <?php echo $max_hp; ?>;
const correctAnswer = "<?php echo htmlspecialchars($quiz['correct_answer'], ENT_QUOTES); ?>";
const explanation = "<?php echo htmlspecialchars($quiz['explanation'], ENT_QUOTES); ?>";
const subject = "<?php echo htmlspecialchars($subject, ENT_QUOTES); ?>";
const pendingStepsOnPage = <?php echo $pending_count; ?>;
const battleEvent = <?php echo json_encode($battle_event); ?>;
const taunts = [
    "That answer left a mark.",
    "Keep the combo alive.",
    "One phase at a time.",
    "Your next choice matters."
];

function selectSkill(skill) {
    if (skill === "limit" && streak < 3) {
        document.getElementById('feedback').textContent = "Limit Break needs combo x3 first.";
        appendLog("Limit Break is not charged yet.");
        return;
    }
    selectedSkill = skill;
    document.querySelectorAll('.skill').forEach(btn => btn.classList.remove('active'));
    const active = document.getElementById('skill-' + skill);
    if (active) active.classList.add('active');
    appendLog(selectedSkillName() + " is ready.");
}

function skillStats() {
    const stats = {
        quick: { damage: 26, penalty: 18 },
        focus: { damage: 44, penalty: 30 },
        shield: { damage: 18, penalty: 6 },
        limit: { damage: 78, penalty: 24 }
    };

    let current = stats[selectedSkill] || stats.quick;
    if (subject === "Python" && selectedSkill !== "shield") current.damage += 6;
    if (subject === "Science" && selectedSkill === "shield") current.damage += 8;
    if (subject === "History" && selectedSkill === "focus") current.penalty += 5;
    return current;
}

function answerQuestion(choice) {
    const feedback = document.getElementById('feedback');
    const monster = document.getElementById('monsterIcon');
    const stats = skillStats();
    let correct = 0;
    animateRoute(choice);

    if (choice === correctAnswer) {
        correct = 1;
        streak++;
        const damage = stats.damage + (streak * 4) + Number(battleEvent.damage_bonus || 0);
        monsterHP -= damage;
        if (Number(battleEvent.heal || 0) > 0) {
            playerHP = Math.min(100, playerHP + Number(battleEvent.heal));
        }
        if (selectedSkill === "limit") {
            streak = 0;
        }
        feedback.textContent = "Correct. " + selectedSkillName() + " dealt " + damage + " damage and cleared a quest phase.";
        document.getElementById('heroAvatar').classList.add('attacking');
        setTimeout(() => document.getElementById('heroAvatar').classList.remove('attacking'), 360);
        monster.classList.add('shake');
        setTimeout(() => monster.classList.remove('shake'), 250);
        document.getElementById('bossSlot').classList.add('hit');
        setTimeout(() => document.getElementById('bossSlot').classList.remove('hit'), 320);
        showDamage("-" + damage, "monster");
        burstSparks("monster");
        screenFlash("correct");
        appendLog(selectedSkillName() + " landed for " + damage + " damage.");
        if (Number(battleEvent.heal || 0) > 0) {
            appendLog("Second Wind restored " + Number(battleEvent.heal) + " HP.");
        }
        rotateTaunt();
    } else {
        streak = 0;
        const penalty = stats.penalty + Number(battleEvent.penalty_bonus || 0);
        playerHP -= penalty;
        feedback.textContent = "Wrong. " + explanation + " Penalty: -" + penalty + " HP.";
        showDamage("-" + penalty, "player");
        monster.classList.add('casting');
        setTimeout(() => monster.classList.remove('casting'), 460);
        setTimeout(() => document.getElementById('heroAvatar').classList.add('retreat'), 180);
        burstSparks("player");
        screenFlash("wrong");
        appendLog("Counter hit. You lost " + penalty + " HP.");
    }

    updateUI();
    continueOrEnd(correct);
}

function animateRoute(choice) {
    const hero = document.getElementById('heroAvatar');
    const projectile = document.getElementById('projectile');
    const stage = document.getElementById('stage');
    hero.classList.remove('route-a', 'route-b', 'retreat');
    projectile.classList.remove('fire-a', 'fire-b');
    stage.classList.remove('camera-hit');
    void hero.offsetWidth;

    if (choice === "A") {
        hero.classList.add('route-a');
        projectile.classList.add('fire-a');
        appendLog("You took Route A: direct strike.");
    } else {
        hero.classList.add('route-b');
        projectile.classList.add('fire-b');
        appendLog("You took Route B: tactical flank.");
    }

    stage.classList.add('camera-hit');
    setTimeout(() => {
        hero.classList.remove('route-a', 'route-b', 'retreat');
        projectile.classList.remove('fire-a', 'fire-b');
        stage.classList.remove('camera-hit');
    }, 900);
}

function selectedSkillName() {
    if (selectedSkill === "focus") return "Focus Blast";
    if (selectedSkill === "shield") return "Shield Guard";
    if (selectedSkill === "limit") return "Limit Break";
    return "Quick Strike";
}

function showHint() {
    document.getElementById('feedback').textContent = "Hint: " + explanation;
    appendLog("Hint Scan revealed a clue.");
}

function completeReflection() {
    const text = document.getElementById('reflection').value.trim();
    const feedback = document.getElementById('feedback');
    if (text.length < 12) {
        feedback.textContent = "Write a little more. One real learning sentence is enough.";
        return;
    }

    streak++;
    monsterHP = Math.max(0, monsterHP - 60);
    feedback.textContent = "Reflection accepted. Final Strike landed.";
    showDamage("-60", "monster");
    burstSparks("monster");
    appendLog("Reflection Strike dealt 60 damage.");
    screenFlash("correct");
    updateUI();
    continueOrEnd(1);
}

function continueOrEnd(correct) {
    if (playerHP <= 0) {
        setTimeout(endBattle, 650);
        return;
    }

    if (monsterHP <= 0 && (!correct || pendingStepsOnPage <= 1)) {
        setTimeout(endBattle, 650);
        return;
    }

    setTimeout(() => {
        window.location.href = "battle_logic.php?p_hp=" + playerHP + "&m_hp=" + monsterHP + "&streak=" + streak + "&correct=" + correct + "&skill=" + encodeURIComponent(selectedSkill);
    }, 1200);
}

function updateUI() {
    document.getElementById('pBar').style.width = Math.max(0, playerHP) + "%";
    document.getElementById('mBar').style.width = Math.max(0, (monsterHP / maxMonsterHP) * 100) + "%";
    document.getElementById('pText').textContent = Math.max(0, playerHP);
    document.getElementById('mText').textContent = Math.max(0, monsterHP);
    document.getElementById('comboText').textContent = streak > 1 ? "COMBO x" + streak : "";
    document.getElementById('limitMeter').style.width = Math.min(100, streak * 34) + "%";
    const limitButton = document.getElementById('skill-limit');
    if (limitButton && streak >= 3) {
        limitButton.classList.remove('locked');
    }
}

function showDamage(text, target) {
    const pop = document.createElement('div');
    pop.className = 'damage-pop';
    pop.textContent = text;
    pop.style.left = target === "monster" ? "68%" : "36%";
    pop.style.top = target === "monster" ? "250px" : "140px";
    document.body.appendChild(pop);
    setTimeout(() => pop.remove(), 850);
}

function burstSparks(target) {
    const baseX = target === "monster" ? window.innerWidth * 0.68 : window.innerWidth * 0.36;
    const baseY = target === "monster" ? 250 : 150;
    for (let i = 0; i < 12; i++) {
        const spark = document.createElement('span');
        spark.className = 'spark';
        spark.style.left = baseX + "px";
        spark.style.top = baseY + "px";
        spark.style.setProperty('--x', (Math.random() * 150 - 75) + "px");
        spark.style.setProperty('--y', (Math.random() * 120 - 90) + "px");
        document.body.appendChild(spark);
        setTimeout(() => spark.remove(), 600);
    }
}

function screenFlash(type) {
    document.body.classList.remove('flash-correct', 'flash-wrong');
    void document.body.offsetWidth;
    document.body.classList.add(type === "correct" ? 'flash-correct' : 'flash-wrong');
}

function appendLog(message) {
    const log = document.getElementById('battleLog');
    if (!log) return;
    const row = document.createElement('p');
    row.textContent = message;
    log.appendChild(row);
    while (log.querySelectorAll('p').length > 4) {
        log.querySelector('p').remove();
    }
}

function rotateTaunt() {
    const taunt = taunts[Math.floor(Math.random() * taunts.length)];
    document.getElementById('tauntText').textContent = taunt;
}

function endBattle() {
    document.getElementById('battle-ui').classList.add('hidden');
    document.getElementById('result').classList.remove('hidden');

    if (monsterHP <= 0) {
        confetti({ particleCount: 180, spread: 85 });
        document.getElementById('resultTitle').textContent = "VICTORY";
        document.getElementById('resultTitle').style.color = "#22c55e";
        document.getElementById('resultText').textContent = "Quest completed. XP, gold, and random loot are ready to collect.";
        document.getElementById('lootPreview').classList.remove('hidden');
    } else {
        document.getElementById('resultTitle').textContent = "DEFEATED";
        document.getElementById('resultTitle').style.color = "#ef4444";
        document.getElementById('resultText').textContent = "The quest stays active. Return stronger and try again.";
    }
}

function finishBattle() {
    window.location.href = "actions/complete_battle.php?win=" + (monsterHP <= 0 ? 1 : 0);
}

if (monsterHP <= 0 || playerHP <= 0) {
    endBattle();
}
</script>
</body>
</html>

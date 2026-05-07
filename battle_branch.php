<?php
session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
// 這裡可以根據資料庫抓取玩家目前的 HP
$player_hp = 100;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Decision Branch | CasaMeltDown</title>
    <style>
        body { font-family: 'Courier New', monospace; background: #0a0a0a; color: #fff; text-align: center; margin: 40px; }
        .battle-screen { max-width: 700px; margin: auto; border: 3px double #3b82f6; padding: 30px; border-radius: 15px; background: #111; }
        .monster-sprite { font-size: 70px; margin-bottom: 20px; }
        .choice-container { display: flex; gap: 20px; justify-content: center; margin-top: 30px; }
        .choice-card { 
            background: #1e293b; border: 2px solid #334155; padding: 20px; width: 45%; 
            border-radius: 10px; cursor: pointer; transition: 0.3s; 
        }
        .choice-card:hover { border-color: #3b82f6; background: #1e3a8a; transform: translateY(-5px); }
        .code-snippet { background: #000; color: #00ff00; padding: 10px; font-size: 0.9em; text-align: left; margin-top: 10px; border-radius: 5px; }
        .hidden { display: none; }
    </style>
</head>
<body>

<div class="battle-screen">
    <div id="stage-1">
        <div class="monster-sprite">👺</div>
        <h2>THE HARDCODE GOBLIN APPEARS!</h2>
        <p>The Goblin is mocking your code! How will you structure your attack function?</p>
        
        <div class="choice-container">
            <div class="choice-card" onclick="goToStage('stage-correct')">
                <h4>Option A: Dynamic</h4>
                <p>Use a <b>Parameter</b> to make the function flexible.</p>
                <div class="code-snippet">def attack(target):</div>
            </div>

            <div class="choice-card" onclick="goToStage('stage-wrong')">
                <h4>Option B: Fixed</h4>
                <p>Just write the name inside the function.</p>
                <div class="code-snippet">def attack(): print("Goblin")</div>
            </div>
        </div>
    </div>

    <div id="stage-correct" class="hidden">
        <div class="monster-sprite">😲</div>
        <h2 style="color: #10b981;">SMART CHOICE!</h2>
        <p>The Goblin is surprised by your flexibility. Now, complete the spell to deal damage:</p>
        <div class="code-snippet" style="text-align:center;">
            print("Damage dealt to " + <input type="text" id="ans_input" placeholder="variable name">)
        </div>
        <br>
        <button onclick="checkFinal()" style="padding:10px 20px; background:#10b981; color:white; border:none; cursor:pointer;">FINAL STRIKE!</button>
    </div>

    <div id="stage-wrong" class="hidden">
        <div class="monster-sprite">🔥</div>
        <h2 style="color: #ef4444;">OH NO! COUNTER-ATTACKED!</h2>
        <p>Because your code was "Fixed", you couldn't hit the Goblin's twin! <br> <b>Penalty: -20 HP</b></p>
        <p>Quick! Add a parameter to your function to fix it:</p>
        <div class="code-snippet" style="text-align:center;">
            def slay_all(<input type="text" id="fix_input" style="width:80px;">):
        </div>
        <br>
        <button onclick="fixAndReturn()" style="padding:10px 20px; background:#f59e0b; color:white; border:none; cursor:pointer;">REPAIR SPELL</button>
    </div>
</div>

<script>
function goToStage(stageId) {
    document.getElementById('stage-1').classList.add('hidden');
    document.getElementById(stageId).classList.remove('hidden');
}

function checkFinal() {
    const val = document.getElementById('ans_input').value;
    if(val === "target") {
        alert("VICTORY! You mastered Parameters!");
        window.location.href = 'tasks.php?complete=1';
    } else {
        alert("Wait, that variable doesn't match your parameter!");
    }
}

function fixAndReturn() {
    const val = document.getElementById('fix_input').value;
    if(val.length > 0) {
        alert("Spell Repaired! You learned that parameters allow reusability.");
        goToStage('stage-correct');
    }
}
</script>

</body>
</html>
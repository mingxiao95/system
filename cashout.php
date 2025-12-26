<?php
// 連接資料庫
$servername = "localhost";
$username = "root";   // XAMPP 預設
$password = "";
$dbname = "test";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("連線失敗: " . $conn->connect_error);
}

$message = "";
$tournament_id = isset($_GET['tournament_id']) ? intval($_GET['tournament_id']) : 0;
if ($tournament_id <= 0) {
    die("無效的賽事 ID");
}

// 取得賽事資訊與獎金池
$tournamentRes = $conn->query("SELECT * FROM tournaments WHERE tournament_id=$tournament_id");
if ($tournamentRes === false) die("SQL 錯誤: " . $conn->error);
$tournament = $tournamentRes->fetch_assoc();
if (!$tournament) die("找不到賽事");
$prize_pool = (float)($tournament['prize_pool'] ?? 0);

// Cashout：更新籌碼並重新分配獎金
if (isset($_POST['cash'])) {
    // 更新各玩家籌碼並清空 prize
    foreach ($_POST['chips'] as $id => $chip_value) {
        $chip_value = (int)$chip_value;
        $id_safe = $conn->real_escape_string($id);
        $ok = $conn->query("UPDATE tournament_players 
                            SET chips=$chip_value, prize=0 
                            WHERE tournament_id=$tournament_id AND player_id='$id_safe'");
        if ($ok === false) die("SQL 錯誤: " . $conn->error);
    }

    // 計算實際總籌碼
    $players = $conn->query("SELECT player_id, chips FROM tournament_players WHERE tournament_id=$tournament_id");
    if ($players === false) die("SQL 錯誤: " . $conn->error);

    $total_chips = 0;
    while ($row = $players->fetch_assoc()) {
        $total_chips += (int)$row['chips'];
    }

    // 審查機制：以獎金池推算期望籌碼
    // 每次買入增加獎金池 3400、增加籌碼 50000
    $expected_buyins = (int)floor($prize_pool / 3400);
    $expected_chips = $expected_buyins * 50000;

    if ($total_chips !== $expected_chips) {
        $diff = $total_chips - $expected_chips;
        if ($diff > 0) {
            $message .= "<div class='alert alert-warning'>⚠️ 籌碼總數偏高，超出 {$diff}</div>";
        } else {
            $message .= "<div class='alert alert-danger'>⚠️ 籌碼總數偏低，少了 " . abs($diff) . "</div>";
        }
    } else {
        $message .= "<div class='alert alert-success'>✅ 籌碼總數與期望值一致</div>";
    }

    // 重新分配獎金（依比例）
    $players2 = $conn->query("SELECT player_id, chips FROM tournament_players WHERE tournament_id=$tournament_id");
    if ($players2 === false) die("SQL 錯誤: " . $conn->error);

    while ($row = $players2->fetch_assoc()) {
        $id = $conn->real_escape_string($row['player_id']);
        $chips = (int)$row['chips'];
        $prize = 0.00;
        if ($total_chips > 0) {
            $prize = round(($chips / $total_chips) * $prize_pool, 2);
        }
        $ok = $conn->query("UPDATE tournament_players 
                            SET prize=$prize 
                            WHERE tournament_id=$tournament_id AND player_id='$id'");
        if ($ok === false) die("SQL 錯誤: " . $conn->error);
    }

    $message .= "<div class='alert alert-info'>ℹ️ Cashout 完成，獎金已依比例重新分配</div>";
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>Cashout - 德州撲克管理系統</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark text-light">

<div class="container mt-5">
    <div class="card shadow-lg">
        <div class="card-header bg-success text-white">
            <h2 class="text-center">💰 Cashout - 賽事 <?= htmlspecialchars($tournament['name']) ?> (ID: <?= $tournament_id ?>)</h2>
            <p class="mb-0 text-center">目前獎金池：<?= number_format($prize_pool, 2) ?></p>
        </div>
        <div class="card-body">

            <!-- 顯示訊息 -->
            <?php if ($message !== "") echo $message; ?>

            <!-- Cashout 表單 -->
            <form method="post">
                <table class="table table-bordered table-dark">
                    <tr>
                        <th>玩家ID</th>
                        <th>籌碼</th>
                        <th>獎金</th>
                    </tr>
                    <?php
                    $playersList = $conn->query("SELECT player_id, chips, prize FROM tournament_players WHERE tournament_id=$tournament_id");
                    if ($playersList === false) {
                        echo "<tr><td colspan='3' class='text-danger'>SQL 錯誤：".$conn->error."</td></tr>";
                    } else {
                        while ($p = $playersList->fetch_assoc()) {
                            $pid = htmlspecialchars($p['player_id']);
                            $chips = (int)$p['chips'];
                            $prize = number_format((float)$p['prize'], 2);
                            echo "<tr>";
                            echo "<td>{$pid}</td>";
                            echo "<td><input type='number' name='chips[{$pid}]' value='{$chips}' class='form-control' min='0' step='1'></td>";
                            echo "<td>{$prize}</td>";
                            echo "</tr>";
                        }
                    }
                    ?>
                </table>
                <div class="d-flex gap-2">
                    <button type="submit" name="cash" class="btn btn-warning">重新分配獎金</button>
                    <a href="index.php" class="btn btn-secondary">返回首頁</a>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>

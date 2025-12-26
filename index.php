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

// 註冊玩家
if (isset($_POST['register'])) {
    // 取得表單資料並安全處理
    $id = $conn->real_escape_string(trim($_POST['player_id']));
    $birthday = $conn->real_escape_string(trim($_POST['birthday']));

    // 計算年齡
    $birthDate = new DateTime($birthday);
    $today = new DateTime();
    $age = $today->diff($birthDate)->y;

    if ($age < 18) {
        $message = "<div class='alert alert-danger'>⚠️ 年齡必須滿 18 歲才能註冊</div>";
    } else {
        // 檢查玩家是否已存在
        $check = $conn->query("SELECT * FROM players WHERE id='$id'");
        if ($check === false) {
            $message = "<div class='alert alert-danger'>❌ 查詢失敗: ".$conn->error."</div>";
        } elseif ($check->num_rows > 0) {
            $message = "<div class='alert alert-warning'>⚠️ 玩家已存在</div>";
        } else {
            // 執行 INSERT
            $sql = "INSERT INTO players (id, birthday, buyins) VALUES ('$id', '$birthday', 0)";
            if ($conn->query($sql) === true) {
                $message = "<div class='alert alert-success'>✅ 玩家 $id 註冊成功</div>";
            } else {
                $message = "<div class='alert alert-danger'>❌ 註冊失敗，SQL錯誤: ".$conn->error."</div>";
            }
        }
    }
}


// 買入 / Rebuy
if (isset($_POST['buyin'])) {
    $id = $_POST['player_id'];
    $tournament_id = $_POST['tournament_id'];

    $check = $conn->query("SELECT * FROM players WHERE id='$id'");
    if ($check->num_rows > 0) {
        $conn->query("UPDATE players SET buyin = buyin + 1 WHERE id='$id'");

        $checkTournament = $conn->query("SELECT * FROM tournament_players WHERE tournament_id='$tournament_id' AND player_id='$id'");
        if ($checkTournament->num_rows == 0) {
            $conn->query("INSERT INTO tournament_players (tournament_id, player_id, chips, prize) VALUES ('$tournament_id', '$id', 50000, 0)");
        } else {
            $conn->query("UPDATE tournament_players SET chips = chips + 50000 WHERE tournament_id='$tournament_id' AND player_id='$id'");
        }

        $conn->query("UPDATE tournaments SET prize_pool = prize_pool + 3400 WHERE tournament_id='$tournament_id'");
        $message = "<div class='alert alert-success'>✅ 玩家 $id 在賽事 $tournament_id 買入成功</div>";
    } else {
        $message = "<div class='alert alert-danger'>⚠️ 找不到玩家 ID</div>";
    }
}

// 創建賽事
if (isset($_POST['create_tournament'])) {
    $name = $_POST['tournament_name'];
    $conn->query("INSERT INTO tournaments (name, prize_pool, created_at) VALUES ('$name', 0, NOW())");
    $tournament_id = $conn->insert_id;
    $message = "<div class='alert alert-success'>✅ 賽事 '$name' 已建立 (ID: $tournament_id)</div>";
}

// 刪除賽事
if (isset($_POST['delete_tournament'])) {
    $tournament_id = $_POST['tournament_id'];
    $conn->query("DELETE FROM tournament_players WHERE tournament_id=$tournament_id");
    $conn->query("DELETE FROM tournaments WHERE tournament_id=$tournament_id");
    $message = "<div class='alert alert-danger'>✅ 賽事 $tournament_id 已刪除</div>";
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>德州撲克管理系統</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark text-light">
<div class="container mt-5">
    <div class="card shadow-lg">
        <div class="card-header bg-primary text-white">
            <h1 class="text-center">🏆 德州撲克 3400 錦標賽管理系統</h1>
        </div>
        <div class="card-body">
            <?php if ($message != "") echo $message; ?>

            <!-- 註冊玩家 -->
            <h2>註冊玩家</h2>
            <form method="post">
                <input type="text" name="player_id" placeholder="玩家ID" class="form-control mb-2" required>
                <input type="date" name="birthday" class="form-control mb-2" required>
                <button type="submit" name="register" class="btn btn-success">註冊</button>
            </form>

            <!-- 買入 / Rebuy -->
            <h2 class="mt-4">買入 / Rebuy</h2>
            <form method="post">
                <input type="text" name="player_id" placeholder="玩家ID" class="form-control mb-2" required>
                <select name="tournament_id" class="form-select mb-2" required>
                    <option value="">選擇賽事</option>
                    <?php
                    $tournaments = $conn->query("SELECT * FROM tournaments ORDER BY created_at DESC");
                    while ($t = $tournaments->fetch_assoc()) {
                        echo "<option value='".$t['tournament_id']."'>".$t['name']." (ID: ".$t['tournament_id'].")</option>";
                    }
                    ?>
                </select>
                <button type="submit" name="buyin" class="btn btn-warning">買入 / Rebuy</button>
            </form>

            <!-- 創建賽事 -->
            <h2 class="mt-4">創建賽事</h2>
            <form method="post">
                <input type="text" name="tournament_name" placeholder="賽事名稱" class="form-control mb-2" required>
                <button type="submit" name="create_tournament" class="btn btn-success">創建</button>
            </form>

            <!-- 賽事列表 -->
            <h2 class="mt-4">賽事列表</h2>
            <table class="table table-bordered table-dark">
                <tr>
                    <th>ID</th><th>名稱</th><th>獎池</th><th>操作</th>
                </tr>
                <?php
                $tournaments = $conn->query("SELECT * FROM tournaments ORDER BY created_at DESC");
                while ($t = $tournaments->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>".$t['tournament_id']."</td>";
                    echo "<td>".$t['name']."</td>";
                    echo "<td>".$t['prize_pool']."</td>";
                    echo "<td>
                        <a href='cashout.php?tournament_id=".$t['tournament_id']."' class='btn btn-primary me-2'>Cashout</a>
                        <form method='post' style='display:inline-block;' onsubmit=\"return confirm('確定刪除?');\">
                            <input type='hidden' name='tournament_id' value='".$t['tournament_id']."'>
                            <button type='submit' name='delete_tournament' class='btn btn-danger'>刪除</button>
                        </form>
                    </td>";
                    echo "</tr>";
                }
                ?>
            </table>
        </div>
    </div>
</div>
</body>
</html>

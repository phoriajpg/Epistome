<?php
session_start();
require_once "../config/db.php"; // adjust path if needed

// normalize role
if (isset($_SESSION["role"])) {
    $_SESSION["role"] = strtolower($_SESSION["role"]);
}

// Only allow admins with no school
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin" || !empty($_SESSION["school_id"])) {
    header("Location: login.php");
    exit();
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $school_name = trim($_POST["school_name"] ?? "");
    $school_code = trim($_POST["school_code"] ?? "");

    if (!empty($school_name) && !empty($school_code)) {
        $stmt = $pdo->prepare("INSERT INTO schools (name, code) VALUES (?, ?)");
        if ($stmt->execute([$school_name, $school_code])) {
            $school_id = $pdo->lastInsertId();

            $update = $pdo->prepare("UPDATE users SET school_id = ? WHERE id = ?");
            $update->execute([$school_id, $_SESSION["user_id"]]);

            $_SESSION["school_id"] = $school_id;

            header("Location: pages/public/dashboard.php");
            exit();
        } else {
            $error = "Failed to create school.";
        }
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create School - Epistome</title>
<style>
  * { margin:0; padding:0; box-sizing:border-box; font-family:'Courier New', monospace; }
  body {
    background:#DCC9A9;
    min-height:100vh; display:flex; justify-content:center; align-items:center;
    padding:20px; background-image:radial-gradient(#B83A2D22 1px, transparent 1px);
    background-size:20px 20px; color:#2c2c2c;
  }
  .container {
    display:flex; max-width:950px; width:100%;
    background:#fff; border-radius:8px; overflow:hidden;
    box-shadow:0 10px 30px rgba(0,0,0,0.15);
    border:2px solid #4E6851;
  }
  .left-panel {
    flex:1; background:#4E6851; color:#fff; padding:40px;
    display:flex; flex-direction:column; justify-content:center;
    position:relative; overflow:hidden;
  }
  .left-panel::before {
    content:""; position:absolute; top:0; left:0; right:0; bottom:0;
    background:linear-gradient(45deg, #4E6851 0%, #3a5042 100%); opacity:.9; z-index:1;
  }
  .left-content { position:relative; z-index:2; }
  .left-panel h1 { font-size:32px; margin-bottom:20px; font-weight:700; text-transform:uppercase; }
  .left-panel p { font-size:18px; line-height:1.8; margin-bottom:15px; }
  .feature-text { margin-top:40px; padding:15px; background:rgba(255,255,255,0.1);
    border-left:3px solid #B83A2D; font-size:15px; line-height:1.6; }
  .vintage-stamp {
    position:absolute; bottom:20px; right:20px;
    background:#B83A2D; color:#fff; padding:8px 15px; border-radius:3px;
    font-size:14px; transform:rotate(-5deg);
    box-shadow:3px 3px 0 rgba(0,0,0,0.2); z-index:2;
  }
  .right-panel { flex:1.3; padding:40px; background:#fff; display:flex; flex-direction:column; justify-content:center; }
  .right-panel h2 { font-size:28px; margin-bottom:30px; text-align:center; color:#4E6851; font-weight:700; text-transform:uppercase; letter-spacing:1px; }
  .right-panel h2::after { content:""; display:block; width:60px; height:3px; background:#B83A2D; margin:10px auto; }
  .form-group { margin-bottom:20px; }
  .form-group label { display:block; margin-bottom:8px; font-weight:600; color:#4E6851; font-size:16px; }
  .form-group input {
    width:100%; padding:14px; border:2px solid #DCC9A9; border-radius:4px; font-size:16px;
    background:#f9f7f2; color:#2c2c2c; transition:all .3s;
  }
  .form-group input:focus {
    outline:none; border-color:#4E6851; box-shadow:0 0 0 3px rgba(78,104,81,0.2);
  }
  button[type="submit"] {
    width:100%; padding:16px; background:#B83A2D; color:#fff; border:none;
    border-radius:4px; font-size:18px; font-weight:700; cursor:pointer;
    transition:background .3s; text-transform:uppercase; letter-spacing:1px;
  }
  button[type="submit"]:hover { background:#9b3025; }
  .message {
    margin-top:20px; padding:12px; border-radius:4px; text-align:center; font-weight:600;
  }
  .message.error { background:#ffebee; color:#c62828; border:1px solid #ef9a9a; }
  .message.success { background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7; }
  @media(max-width:768px){
    .container{ flex-direction:column; }
    .left-panel,.right-panel{ padding:30px; }
    .left-panel{ order:2; }
    .right-panel{ order:1; }
    .vintage-stamp{ position:relative; margin-top:20px; right:auto; bottom:auto; transform:none; display:inline-block; }
  }
</style>
</head>
<body>
  <div class="container">
    <div class="left-panel">
      <div class="left-content">
        <h1>Create Your School</h1>
        <p>Set up your school profile to start managing your dashboard.</p>
        <div class="feature-text">
          Fill in the details below to create a new school.
        </div>
      </div>
    </div>
    <div class="right-panel">
      <h2>Create School</h2>
      <form method="POST">
        <div class="form-group">
          <label for="school_name">School Name</label>
          <input type="text" name="school_name" id="school_name" required>
        </div>
        <div class="form-group">
          <label for="school_code">School Code</label>
          <input type="text" name="school_code" id="school_code" required>
        </div>
        <button type="submit">Create</button>
      </form>
      <?php if ($error): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>

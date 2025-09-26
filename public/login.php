<?php
session_start();
require_once "../config/db.php";

$message = "";
$username = "";
$password = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = trim($_POST["password"] ?? "");

    if (!empty($username) && !empty($password)) {
        // Check if input is an email
        $isEmail = filter_var($username, FILTER_VALIDATE_EMAIL);

        if ($isEmail) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$username]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$username]);
        }

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $message = "No account found with " . ($isEmail ? "email" : "username") . ": " . htmlspecialchars($username);
        } elseif (!empty($user["password_hash"])) {
            $db_password = $user["password_hash"];

            if (password_verify($password, $db_password)) {
                // ✅ Check account status before login
                if ($user["status"] === "pending") {
                    $message = "⏳ Your account is still pending approval. Please wait until an admin approves it.";
                } elseif ($user["status"] === "rejected") {
                    $message = "❌ Your account has been rejected. Please contact the school or system admin.";
                } else {
                    // Approved → allow login
                    loginUser($user);
                    exit();
                }
            } else {
                // ❌ Wrong password
                $message = "Invalid password.";
            }
        } else {
            $message = "No password set for this account.";
        }
    } else {
        $message = "Please fill in all fields.";
    }
}

function loginUser($user) {
    $_SESSION["user_id"]     = $user["user_id"];
    $_SESSION["username"]    = $user["username"];
    $_SESSION["role"]        = strtolower($user["role"]); 
    $_SESSION["school_id"]   = $user["school_id"];
    $_SESSION["member_type"] = strtolower($user["member_type"]);

    // Normalize role naming
    $role = strtolower($user["role"]);
    if ($role === "admin") {
        $role = "librarian";
        $_SESSION["role"] = "librarian";
    }

    $memberType = strtolower($user["member_type"]);

    if ($role === "superadmin") {
        header("Location: /Epistome/pages/superadmin/dashboard.php");
        exit();
    } elseif ($role === "librarian") {
        header("Location: /Epistome/pages/librarian/dashboard.php");
        exit();
    } elseif ($role === "member") {
        if ($memberType === "student") {
            header("Location: /Epistome/pages/student/dashboard.php");
            exit();
        } elseif ($memberType === "teacher") {
            header("Location: /Epistome/pages/teacher/dashboard.php");
            exit();
        } else {
            echo "❌ Unknown member type: " . htmlspecialchars($memberType);
            session_destroy();
            exit();
        }
    } else {
        echo "❌ Unknown role: " . htmlspecialchars($role);
        session_destroy();
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Epistome</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
      position: relative;
    }
    .back-button {
      position: absolute;
      top: 20px;
      left: 20px;
      background: #4E6851;
      color: #fff;
      width: 40px;
      height: 40px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
      z-index: 10;
      transition: all 0.3s ease;
      box-shadow: 0 2px 5px rgba(0,0,0,0.2);
    }
    .back-button:hover {
      background: #3a5042;
      transform: translateX(-3px);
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
    .signup-link { text-align:center; margin-top:20px; color:#4E6851; font-size:16px; }
    .signup-link a { color:#B83A2D; font-weight:700; text-decoration: none; border-bottom: 1px dashed #B83A2D; }
    .signup-link a:hover { border-bottom: 1px solid #B83A2D; }
    .login-hint {
      text-align: center;
      margin-top: 10px;
      font-size: 14px;
      color: #4E6851;
    }
    @media(max-width:768px){
      .container{ flex-direction:column; }
      .left-panel,.right-panel{ padding:30px; }
      .left-panel{ order:2; }
      .right-panel{ order:1; }
      .vintage-stamp{ position:relative; margin-top:20px; right:auto; bottom:auto; transform:none; display:inline-block; }
      .back-button {
        top: 15px;
        left: 15px;
        width: 35px;
        height: 35px;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <a href="/Epistome/index.html" class="back-button">
      <i class="fas fa-arrow-left"></i>
    </a>
    
    <div class="left-panel">
      <div class="left-content">
        <h1>Welcome Back</h1>
        <p>Log in to access your personalized dashboard and resources.</p>
        <div class="feature-text">
          Use your username or email address with your password to continue.
        </div>
      </div>
      <div class="vintage-stamp">EPISTOME</div>
    </div>
    <div class="right-panel">
      <h2>Login</h2>
        <form method="post">
          <div class="form-group">
            <label for="username">Username or Email</label>
            <input type="text" name="username" id="username" required value="<?php echo htmlspecialchars($username); ?>" 
                   placeholder="Enter your username or email address">
          </div>
          <div class="form-group">
            <label for="password">Password</label>
            <input type="password" name="password" id="password" required placeholder="Enter your password">
          </div>
          <button type="submit">Login</button>
        </form>

        <div class="login-hint">
          You can login with either your username or email address.
        </div>

      <?php if (!empty($message)): ?>
        <div class="message error">
          <?php echo $message; ?>
        </div>
      <?php endif; ?>

      <div class="signup-link">
        Don't have an account? <a href="signup.php">Sign up</a>
      </div>
    </div>
  </div>
</body>
</html>
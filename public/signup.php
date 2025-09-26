<?php
session_start();
// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'epistome_library');
define('DB_USER', 'root');
define('DB_PASS', '');

// Try to establish database connection
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Initialize variables
$full_name = $username = $email = $dob = $role = $school_name = $school_code = "";
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data and sanitize
    $full_name   = trim($_POST['full_name'] ?? "");
    $username    = trim($_POST['username'] ?? "");
    $email       = trim($_POST['email'] ?? "");
    $password    = $_POST['password'] ?? "";
    $role        = $_POST['role'] ?? "";
    $school_name = trim($_POST['school_name'] ?? "");
    $school_code = trim($_POST['school_code'] ?? "");
    
    // For students/teachers, get school code from the select field
    if (($role === "student" || $role === "teacher") && isset($_POST['student_school_code'])) {
        $school_code = trim($_POST['student_school_code'] ?? "");
    }

    // Validate required fields
    $errors = [];
    
    if (empty($full_name)) {
        $errors[] = "Full name is required.";
    }
    
    if (empty($username)) {
        $errors[] = "Username is required.";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format.";
    }
    
    if (empty($password)) {
        $errors[] = "Password is required.";
    } elseif (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters long.";
    }
    
    if (empty($role)) {
        $errors[] = "Role is required.";
    }
    
    // Role-specific validation
    if ($role === "librarian") {
        if (empty($school_name)) {
            $errors[] = "School name is required for librarians.";
        }
        
        if (empty($school_code)) {
            $errors[] = "School code is required for librarians.";
        }
    } elseif ($role === "student" || $role === "teacher") {
        if (empty($school_code)) {
            $errors[] = "School code is required for students and teachers.";
        }
    }

    // If no validation errors, proceed with database operations
    if (empty($errors)) {
        // Check if username already exists
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->rowCount() > 0) {
            $errors[] = "Username already exists.";
        } else {
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->rowCount() > 0) {
                $errors[] = "Email already exists.";
            } else {
                // Handle school logic based on role
                $school_id = null;
                $member_type = null;
                
                if ($role === "librarian") {
                    // Check if school code already exists
                    $stmt = $pdo->prepare("SELECT school_id FROM schools WHERE school_code = ?");
                    $stmt->execute([$school_code]);
                    if ($stmt->rowCount() > 0) {
                        $errors[] = "School code already exists. Please choose a different one.";
                    } else {
                        // Insert new school
                        $stmt = $pdo->prepare("INSERT INTO schools (school_name, school_code, status) VALUES (?, ?, 'pending')");
                        if ($stmt->execute([$school_name, $school_code])) {
                            $school_id = $pdo->lastInsertId();
                            // Librarians don't have a member_type since it's only for students/teachers
                            $member_type = null;
                        } else {
                            $errorInfo = $stmt->errorInfo();
                            $errors[] = "Failed to create school: " . $errorInfo[2];
                        }
                    }
                } elseif ($role === "student" || $role === "teacher") {
                    // Check if school exists
                    $stmt = $pdo->prepare("SELECT school_id FROM schools WHERE school_code = ? AND status = 'approved'");
                    $stmt->execute([$school_code]);
                    if ($stmt->rowCount() > 0) {
                        $school = $stmt->fetch(PDO::FETCH_ASSOC);
                        $school_id = $school['school_id'];
                        $member_type = $role; // Set member_type to the role (student or teacher)
                    } else {
                        $errors[] = "Invalid school code or school not approved yet.";
                    }
                }
                
                if ($role === "librarian") {
                    $role = "admin";
                    $status = "pending"; // librarians must be approved
                } elseif ($role === "student" || $role === "teacher") {
                    $status = "active";
                    $role = "member";
                } else {
                    $status = "active"; // default
                    $role = "member";
                }

                // If no errors and we have a school_id (or role doesn't require school)
                if (empty($errors) && ($school_id || $role === "admin")) {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insert user into database - FIXED: Handle member_type correctly for ENUM field
                    if ($role === "librarian" || $role === "administrator") {
                        // For librarians and administrators, don't set member_type (it's NULL)
                        $stmt = $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role, school_id, status, created_at) 
                                               VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                        $stmt->execute([$full_name, $username, $email, $hashed_password, $role, $school_id, $status]);
                    } else {
                        // For students and teachers, set member_type
                        $stmt = $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role, member_type, school_id, status, created_at) 
                                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                        $stmt->execute([$full_name, $username, $email, $hashed_password, $role, $member_type, $school_id, $status]);
                    }
                    
                    if ($stmt->rowCount() > 0) {
                        $message = "✅ Registration successful!" . 
                                  (($role === "librarian") ? " Please wait for administrator approval." : " You can now login.");
                        // Clear form fields
                        $full_name = $username = $email = $role = $school_name = $school_code = "";
                    } else {
                        $errorInfo = $stmt->errorInfo();
                        $errors[] = "Registration failed: " . $errorInfo[2];
                    }
                }
            }
        }
    }
    
    // If there are errors, format them for display
    if (!empty($errors)) {
        $message = "❌ " . implode(" ", $errors);
    }
}

// Fetch roles for dropdown
$roles = ['student', 'teacher', 'librarian'];

// Fetch approved schools for dropdown
$approved_schools = [];
try {
    $stmt = $pdo->query("SELECT school_id, school_name, school_code FROM schools WHERE status = 'approved' ORDER BY school_name");
    $approved_schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // If schools table doesn't exist yet, we'll handle it gracefully
    $approved_schools = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign Up - Epistome</title>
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
      display:flex; max-width:1000px; width:100%;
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
    .right-panel { 
      flex:1.3; padding:40px; background:#fff; 
      display:flex; flex-direction:column; justify-content:center; 
      max-height: 100vh; overflow-y: auto;
      position: relative;
    }
    .right-panel h2 { 
      font-size:28px; margin-bottom:30px; text-align:center; 
      color:#4E6851; font-weight:700; text-transform:uppercase; 
      letter-spacing:1px; 
    }
    .right-panel h2::after { 
      content:""; display:block; width:60px; height:3px; 
      background:#B83A2D; margin:10px auto; 
    }
    .form-group { margin-bottom:20px; }
    .form-group label { 
      display:block; margin-bottom:8px; font-weight:600; 
      color:#4E6851; font-size:16px; 
    }
    .form-group input, .form-group select {
      width:100%; padding:14px; border:2px solid #DCC9A9; border-radius:4px; 
      font-size:16px; background:#f9f7f2; color:#2c2c2c; transition:all .3s;
    }
    .form-group input:focus, .form-group select:focus {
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
    .login-link { 
      text-align:center; margin-top:20px; color:#4E6851; font-size:16px; 
    }
    .login-link a { 
      color:#B83A2D; font-weight:700; text-decoration:none; 
      border-bottom:1px dashed #B83A2D; 
    }
    .login-link a:hover { border-bottom:1px solid #B83A2D; }
    .school-field {
      display: none;
    }
    .password-strength {
      margin-top: 5px;
      font-size: 14px;
      color: #4E6851;
    }
    .role-hint {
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
      .vintage-stamp{ 
        position:relative; margin-top:20px; right:auto; bottom:auto; 
        transform:none; display:inline-block; 
      }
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
        <h1>Join Epistome</h1>
        <p>Create your account to access our digital library resources.</p>
        <div class="feature-text">
          Select your role (Student, Teacher, or Librarian) and provide the required information to get started.
        </div>
      </div>
      <div class="vintage-stamp">EST. 2023</div>
    </div>
    <div class="right-panel">
      <h2>Sign Up</h2>
      <form method="post" id="signupForm">
        <div class="form-group">
          <label for="full_name">Full Name</label>
          <input type="text" name="full_name" id="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required>
        </div>
        
        <div class="form-group">
          <label for="username">Username</label>
          <input type="text" name="username" id="username" value="<?php echo htmlspecialchars($username); ?>" required>
        </div>
        
        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" name="email" id="email" value="<?php echo htmlspecialchars($email); ?>" required>
        </div>
        
        <div class="form-group">
          <label for="role">Role</label>
          <select name="role" id="role" required onchange="toggleSchoolField()">
            <option value="">-- Select Role --</option>
            <?php foreach ($roles as $r): ?>
              <option value="<?php echo $r; ?>" <?php echo ($role == $r) ? 'selected' : ''; ?>>
                <?php echo ucfirst($r); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- School Name Field (for Librarians) -->
        <div class="form-group school-field" id="school-name-field">
          <label for="school_name">School Name</label>
          <input type="text" name="school_name" id="school_name" 
                 value="<?php echo htmlspecialchars($school_name); ?>" 
                 placeholder="Enter your school name">
        </div>

        <!-- School Code Field (for Librarians) -->
        <div class="form-group school-field" id="librarian-school-code-field">
          <label for="school_code">School Code</label>
          <input type="text" name="school_code" id="school_code" 
                 value="<?php echo htmlspecialchars($school_code); ?>" 
                 placeholder="Enter a unique school code">
        </div>

        <!-- School Code Field (for Students/Teachers) -->
        <div class="form-group school-field" id="student-school-code-field">
          <label for="student_school_code">School Code</label>
          <select name="student_school_code" id="student_school_code">
            <option value="">-- Select School --</option>
            <?php foreach ($approved_schools as $school): ?>
              <option value="<?php echo $school['school_code']; ?>" <?php echo ($school_code == $school['school_code']) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($school['school_name']); ?> (<?php echo $school['school_code']; ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div class="password-strength">Select your approved school</div>
        </div>
        
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" name="password" id="password" required>
          <div class="password-strength" id="password-strength">Must be at least 8 characters</div>
        </div>
        
        <button type="submit">Create Account</button>
      </form>

      <?php if ($message): ?>
        <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
          <?php echo $message; ?>
        </div>
      <?php endif; ?>

      <div class="login-link">
        Already have an account? <a href="login.php">Log in</a>
      </div>
    </div>
  </div>

  <script>
    function toggleSchoolField() {
      const role = document.getElementById('role').value;
      const schoolNameField = document.getElementById('school-name-field');
      const librarianSchoolCodeField = document.getElementById('librarian-school-code-field');
      const studentSchoolCodeField = document.getElementById('student-school-code-field');
      
      // Hide all fields first
      schoolNameField.style.display = 'none';
      librarianSchoolCodeField.style.display = 'none';
      studentSchoolCodeField.style.display = 'none';
      
      // Show appropriate fields based on role
      if (role === 'librarian') {
        schoolNameField.style.display = 'block';
        librarianSchoolCodeField.style.display = 'block';
        document.getElementById('school_name').setAttribute('required', 'required');
        document.getElementById('school_code').setAttribute('required', 'required');
        document.getElementById('student_school_code').removeAttribute('required');
      } else if (role === 'student' || role === 'teacher') {
        studentSchoolCodeField.style.display = 'block';
        document.getElementById('student_school_code').setAttribute('required', 'required');
        document.getElementById('school_name').removeAttribute('required');
        document.getElementById('school_code').removeAttribute('required');
      } else {
        document.getElementById('school_name').removeAttribute('required');
        document.getElementById('school_code').removeAttribute('required');
        document.getElementById('student_school_code').removeAttribute('required');
      }
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
      toggleSchoolField();
      
      // Password strength indicator
      const passwordInput = document.getElementById('password');
      const strengthText = document.getElementById('password-strength');
      
      passwordInput.addEventListener('input', function() {
        const password = passwordInput.value;
        let strength = '';
        let color = '#4E6851';
        
        if (password.length === 0) {
          strength = 'Must be at least 8 characters';
        } else if (password.length < 8) {
          strength = 'Too short';
          color = '#B83A2D';
        } else if (password.length < 12) {
          strength = 'Fair';
          color = '#E67E22';
        } else {
          strength = 'Strong';
          color = '#2E7D32';
        }
        
        strengthText.textContent = strength;
        strengthText.style.color = color;
      });
    });
  </script>
</body>
</html>
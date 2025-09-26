<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== "member" || $_SESSION['member_type'] !== "student") {
    header("Location: ../../login.php");
    exit();
}

// Fetch student info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id, created_at FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get school info
$school = null;
if (!empty($student['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name, school_code FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$student['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get reading statistics
$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_borrowed,
        SUM(CASE WHEN return_date IS NULL THEN 1 ELSE 0 END) as currently_borrowed,
        SUM(CASE WHEN return_date IS NOT NULL THEN 1 ELSE 0 END) as books_read,
        SUM(CASE WHEN due_date < CURDATE() AND return_date IS NULL THEN 1 ELSE 0 END) as overdue_books
    FROM borrow_records 
    WHERE user_id = ?
");
$statsStmt->execute([$_SESSION['user_id']]);
$stats = $statsStmt->fetch();

// Get favorite category
$favCategoryStmt = $pdo->prepare("
    SELECT b.category, COUNT(*) as count 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = ? 
    GROUP BY b.category 
    ORDER BY count DESC 
    LIMIT 1
");
$favCategoryStmt->execute([$_SESSION['user_id']]);
$favCategory = $favCategoryStmt->fetch();

// Handle profile update
$updateMessage = '';
$updateError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $fullName = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    
    // Basic validation
    if (empty($fullName)) {
        $updateError = "Full name is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $updateError = "Valid email is required";
    } else {
        // Check if email is already taken by another user
        $emailCheckStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $emailCheckStmt->execute([$email, $_SESSION['user_id']]);
        
        if ($emailCheckStmt->rowCount() > 0) {
            $updateError = "Email is already taken by another user";
        } else {
            // Update profile
            $updateStmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE user_id = ?");
            if ($updateStmt->execute([$fullName, $email, $_SESSION['user_id']])) {
                $updateMessage = "Profile updated successfully!";
                // Refresh student data
                $stmt->execute([$_SESSION['user_id']]);
                $student = $stmt->fetch();
            } else {
                $updateError = "Failed to update profile. Please try again.";
            }
        }
    }
}

// Handle password change
$passwordMessage = '';
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];
    
    // Basic validation
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $passwordError = "All password fields are required";
    } elseif ($newPassword !== $confirmPassword) {
        $passwordError = "New passwords do not match";
    } elseif (strlen($newPassword) < 6) {
        $passwordError = "New password must be at least 6 characters long";
    } else {
        // Verify current password
        $passwordStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
        $passwordStmt->execute([$_SESSION['user_id']]);
        $user = $passwordStmt->fetch();
        
        if (password_verify($currentPassword, $user['password'])) {
            // Update password
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            $updatePasswordStmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            
            if ($updatePasswordStmt->execute([$hashedPassword, $_SESSION['user_id']])) {
                $passwordMessage = "Password changed successfully!";
            } else {
                $passwordError = "Failed to change password. Please try again.";
            }
        } else {
            $passwordError = "Current password is incorrect";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile - Epistome</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Special+Elite&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Roboto', sans-serif;
  }
  
  body {
    display: flex;
    min-height: 100vh;
    background: #f5f2e9;
    color: #2c3e50;
    line-height: 1.6;
  }
  
  /* Vertical Header */
  .vertical-header {
    width: 240px;
    background: #4E6851;
    padding: 25px 20px;
    display: flex;
    flex-direction: column;
    border-right: 3px solid #B83A2D;
    min-height: 100vh;
    position: fixed;
    height: 100%;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1);
  }
  
  .logo-section {
    text-align: center;
    margin-bottom: 35px;
    padding-bottom: 25px;
    border-bottom: 2px solid rgba(220, 201, 169, 0.3);
  }
  
  .logo {
    font-family: 'Special Elite', cursive;
    font-size: 28px;
    color: #DCC9A9;
    margin-bottom: 8px;
    letter-spacing: 1px;
  }
  
  .tagline {
    color: #DCC9A9;
    font-size: 13px;
    opacity: 0.8;
  }
  
  .user-profile {
    display: flex;
    flex-direction: column;
    align-items: center;
    margin-bottom: 35px;
    text-align: center;
  }
  
  .profile-img {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #B83A2D;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-weight: bold;
    font-size: 28px;
    border: 2px solid #DCC9A9;
    margin-bottom: 15px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
  }
  
  .user-name-display {
    color: #DCC9A9;
    font-size: 18px;
    font-weight: 600;
    margin-bottom: 5px;
  }
  
  .user-role {
    color: #DCC9A9;
    font-size: 13px;
    opacity: 0.9;
    background: rgba(184, 58, 45, 0.3);
    padding: 4px 10px;
    border-radius: 15px;
    margin-top: 5px;
  }
  
  .action-grid {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 35px;
  }
  
  .action-btn {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 14px;
    background: transparent;
    border-radius: 8px;
    text-decoration: none;
    color: #DCC9A9;
    transition: all 0.3s ease;
    border: 1px solid transparent;
  }
  
  .action-btn:hover, .action-btn.active {
    background: #B83A2D;
    border: 1px solid #DCC9A9;
    transform: translateX(5px);
  }
  
  .action-icon {
    width: 35px;
    height: 35px;
    border-radius: 8px;
    background: #DCC9A9;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    color: #4E6851;
    transition: all 0.3s ease;
  }
  
  .action-btn:hover .action-icon, .action-btn.active .action-icon {
    background: #DCC9A9;
    color: #B83A2D;
    transform: scale(1.1);
  }
  
  .action-text {
    font-weight: 500;
    font-size: 15px;
  }
  
  .logout-section {
    margin-top: auto;
    padding-top: 25px;
    border-top: 2px solid rgba(220, 201, 169, 0.3);
  }
  
  .logout-btn {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 14px;
    background: #B83A2D;
    border-radius: 8px;
    text-decoration: none;
    color: #DCC9A9;
    transition: all 0.3s ease;
    border: 1px solid #DCC9A9;
  }
  
  .logout-btn:hover {
    background: #a33225;
    transform: translateX(5px);
  }
  
  /* Main Content */
  .main-content {
    flex: 1;
    padding: 30px;
    margin-left: 240px;
    background: #f5f2e9;
  }
  
  /* Page Title */
  .page-title {
    font-family: 'Special Elite', cursive;
    font-size: 28px;
    color: #4E6851;
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px solid #B83A2D;
  }
  
  /* Messages */
  .message {
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 500;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
  }
  
  .message.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
  }
  
  .message.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
  }
  
  /* Content Sections */
  .content-section {
    background: #f8f6f0;
    border-radius: 12px;
    padding: 25px;
    border: 2px solid #4E6851;
    margin-bottom: 25px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .section-title {
    font-size: 20px;
    font-weight: 700;
    margin-bottom: 20px;
    color: #4E6851;
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: 'Special Elite', cursive;
    padding-bottom: 12px;
    border-bottom: 2px solid #B83A2D;
  }
  
  /* Profile Header */
  .profile-header {
    display: flex;
    align-items: center;
    gap: 25px;
    margin-bottom: 30px;
  }
  
  .profile-avatar {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 48px;
    font-weight: bold;
    border: 3px solid #B83A2D;
    flex-shrink: 0;
  }
  
  .profile-info h2 {
    font-family: 'Special Elite', cursive;
    font-size: 28px;
    color: #4E6851;
    margin-bottom: 8px;
  }
  
  .profile-info p {
    color: #4E6851;
    margin-bottom: 5px;
    display: flex;
    align-items: center;
    gap: 8px;
  }
  
  /* Stats Grid */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
  }
  
  .stat-card {
    background: white;
    padding: 20px;
    border-radius: 12px;
    text-align: center;
    border: 2px solid #4E6851;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
  }
  
  .stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 20px;
    margin: 0 auto 15px;
  }
  
  .stat-value {
    font-size: 32px;
    font-weight: 800;
    color: #4E6851;
    font-family: 'Special Elite', cursive;
    margin-bottom: 5px;
  }
  
  .stat-label {
    color: #4E6851;
    font-size: 14px;
    font-weight: 500;
  }
  
  /* Form Styles */
  .form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
  }
  
  .form-group {
    margin-bottom: 20px;
  }
  
  .form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #4E6851;
  }
  
  .form-group input {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #4E6851;
    border-radius: 8px;
    font-size: 15px;
    transition: border-color 0.3s ease;
  }
  
  .form-group input:focus {
    outline: none;
    border-color: #B83A2D;
  }
  
  .btn {
    padding: 12px 25px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
  }
  
  .btn-primary {
    background: #4E6851;
    color: white;
  }
  
  .btn-primary:hover {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  .btn-secondary {
    background: #B83A2D;
    color: white;
  }
  
  .btn-secondary:hover {
    background: #9b3025;
    transform: translateY(-2px);
  }
  
  /* Info Grid */
  .info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
  }
  
  .info-item {
    background: white;
    padding: 15px;
    border-radius: 8px;
    border: 1px solid #e1e4e8;
  }
  
  .info-item strong {
    display: block;
    color: #4E6851;
    margin-bottom: 5px;
    font-size: 14px;
  }
  
  /* Fade-in animation */
  .fade-in {
    animation: fadeIn 0.6s ease forwards;
    opacity: 0;
  }
  
  @keyframes fadeIn {
    from {
      opacity: 0;
      transform: translateY(20px);
    }
    to {
      opacity: 1;
      transform: translateY(0);
    }
  }
  
  /* Responsive Design */
  @media (max-width: 1024px) {
    .vertical-header {
      width: 220px;
    }
    
    .main-content {
      margin-left: 220px;
      padding: 25px;
    }
    
    .form-grid {
      grid-template-columns: 1fr;
    }
  }
  
  @media (max-width: 768px) {
    body {
      flex-direction: column;
    }
    
    .vertical-header {
      width: 100%;
      position: relative;
      min-height: auto;
      border-right: none;
      border-bottom: 3px solid #B83A2D;
      height: auto;
    }
    
    .main-content {
      margin-left: 0;
      padding: 20px;
    }
    
    .profile-header {
      flex-direction: column;
      text-align: center;
    }
    
    .stats-grid {
      grid-template-columns: 1fr 1fr;
    }
  }
  
  @media (max-width: 600px) {
    .stats-grid {
      grid-template-columns: 1fr;
    }
    
    .main-content {
      padding: 15px;
    }
    
    .info-grid {
      grid-template-columns: 1fr;
    }
  }
</style>
</head>
<body>
  <!-- Vertical Header with Quick Actions -->
  <div class="vertical-header">
    <div class="logo-section">
      <div class="logo">EPISTOME</div>
      <div class="tagline">Digital Library</div>
    </div>
    
    <div class="user-profile">
      <div class="profile-img">
        <?= strtoupper(substr($student['full_name'], 0, 1)) ?>
      </div>
      <div class="user-name-display"><?= htmlspecialchars($student['full_name']) ?></div>
      <div class="user-role">Student</div>
      <?php if ($school): ?>
        <div class="user-role"><?= htmlspecialchars($school['school_name']) ?></div>
      <?php endif; ?>
    </div>
    
    <div class="action-grid">
      <a href="dashboard.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-home"></i>
        </div>
        <span class="action-text">Dashboard</span>
      </a>
      
      <a href="browse.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-search"></i>
        </div>
        <span class="action-text">Browse Catalog</span>
      </a>
      
      <a href="my_books.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-book-open"></i>
        </div>
        <span class="action-text">My Books</span>
      </a>
      
      <a href="profile.php" class="action-btn active">
        <div class="action-icon">
          <i class="fas fa-user-edit"></i>
        </div>
        <span class="action-text">Profile</span>
      </a>
      
      <a href="history.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-history"></i>
        </div>
        <span class="action-text">History</span>
      </a>
    </div>
    
    <div class="logout-section">
      <a href="../../logout.php" class="logout-btn">
        <div class="action-icon">
          <i class="fas fa-sign-out-alt"></i>
        </div>
        <span class="action-text">Logout</span>
      </a>
    </div>
  </div>
  
  <!-- Main Content -->
  <div class="main-content">
    <h1 class="page-title">My Profile</h1>
    
    <?php if ($updateMessage): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i>
        <span><?= $updateMessage ?></span>
      </div>
    <?php endif; ?>
    
    <?php if ($updateError): ?>
      <div class="message error">
        <i class="fas fa-exclamation-circle"></i>
        <span><?= $updateError ?></span>
      </div>
    <?php endif; ?>
    
    <?php if ($passwordMessage): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i>
        <span><?= $passwordMessage ?></span>
      </div>
    <?php endif; ?>
    
    <?php if ($passwordError): ?>
      <div class="message error">
        <i class="fas fa-exclamation-circle"></i>
        <span><?= $passwordError ?></span>
      </div>
    <?php endif; ?>
    
    <!-- Profile Header -->
    <div class="content-section">
      <div class="profile-header">
        <div class="profile-avatar">
          <?= strtoupper(substr($student['full_name'], 0, 1)) ?>
        </div>
        <div class="profile-info">
          <h2><?= htmlspecialchars($student['full_name']) ?></h2>
          <p><i class="fas fa-user"></i> <?= htmlspecialchars($student['username']) ?></p>
          <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($student['email']) ?></p>
          <p><i class="fas fa-calendar"></i> Member since: <?= date('F j, Y', strtotime($student['created_at'])) ?></p>
        </div>
      </div>
      
      <!-- Reading Statistics -->
      <div class="section-title">
        <i class="fas fa-chart-bar"></i>
        <span>Reading Statistics</span>
      </div>
      
      <div class="stats-grid">        
        <div class="stat-card fade-in">
          <div class="stat-icon">
            <i class="fas fa-book-open"></i>
          </div>
          <div class="stat-value"><?= $stats['books_read'] ?? 0 ?></div>
          <div class="stat-label">Books Read</div>
        </div>
        
        <div class="stat-card fade-in">
          <div class="stat-icon">
            <i class="fas fa-clock"></i>
          </div>
          <div class="stat-value"><?= $stats['currently_borrowed'] ?? 0 ?></div>
          <div class="stat-label">Currently Borrowed</div>
        </div>
        
        <div class="stat-card fade-in">
          <div class="stat-icon">
            <i class="fas fa-exclamation-triangle"></i>
          </div>
          <div class="stat-value"><?= $stats['overdue_books'] ?? 0 ?></div>
          <div class="stat-label">Overdue Books</div>
        </div>
      </div>
      
      <!-- Additional Info -->
      <div class="info-grid">        
        <div class="info-item">
          <strong>School</strong>
          <?= $school ? htmlspecialchars($school['school_name']) : 'Not assigned' ?>
        </div>
        
        <div class="info-item">
          <strong>School Code</strong>
          <?= $school ? htmlspecialchars($school['school_code']) : 'N/A' ?>
        </div>
        
        <div class="info-item">
          <strong>Account Type</strong>
          Student
        </div>
      </div>
    </div>
    
    <!-- Update Profile Form -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-user-edit"></i>
        <span>Update Profile Information</span>
      </div>
      
      <form method="POST" action="profile.php">
        <div class="form-grid">
          <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($student['full_name']) ?>" required>
          </div>
          
          <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($student['email']) ?>" required>
          </div>
        </div>
        
        <button type="submit" name="update_profile" class="btn btn-primary">
          <i class="fas fa-save"></i> Update Profile
        </button>
      </form>
    </div>
    
    <!-- Change Password Form -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-lock"></i>
        <span>Change Password</span>
      </div>
      
      <form method="POST" action="profile.php">
        <div class="form-grid">
          <div class="form-group">
            <label for="current_password">Current Password</label>
            <input type="password" id="current_password" name="current_password" required>
          </div>
          
          <div class="form-group">
            <label for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password" required>
          </div>
          
          <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" required>
          </div>
        </div>
        
        <button type="submit" name="change_password" class="btn btn-secondary">
          <i class="fas fa-key"></i> Change Password
        </button>
      </form>
    </div>
  </div>

  <script>
    // Add subtle animations to elements
    document.addEventListener('DOMContentLoaded', function() {
      const statCards = document.querySelectorAll('.stat-card');
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
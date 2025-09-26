<?php
session_start();
require_once "../../config/db.php";

// Protect page
if (
    !isset($_SESSION['user_id']) || 
    $_SESSION['role'] !== "member" || 
    $_SESSION['member_type'] !== "teacher"
) {
    header("Location: ../../login.php");
    exit();
}

// Fetch teacher info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

// Check if teacher has a school assigned
if (empty($teacher['school_id'])) {
    die("Error: No school assigned to your account. Please contact administrator.");
}

// Get school info
$schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
$schoolStmt->execute([$teacher['school_id']]);
$school = $schoolStmt->fetch();

if (!$school) {
    die("Error: School information not found.");
}

// Get statistics - Filtered by teacher's school
// Total books count for teacher's school
$booksStmt = $pdo->prepare("SELECT COUNT(*) as count FROM books WHERE school_id = ?");
$booksStmt->execute([$teacher['school_id']]);
$booksCount = $booksStmt->fetch()['count'];

// Student count for teacher's school
$studentsStmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'member' AND member_type = 'student' AND school_id = ?");
$studentsStmt->execute([$teacher['school_id']]);
$studentsCount = $studentsStmt->fetch()['count'];

// Active borrows count for teacher's school - Simplified query
$borrowsStmt = $pdo->prepare("
    SELECT COUNT(*) as count 
    FROM borrow_records br 
    JOIN users u ON br.user_id = u.user_id 
    WHERE br.return_date IS NULL AND u.school_id = ?
");
$borrowsStmt->execute([$teacher['school_id']]);
$activeBorrows = $borrowsStmt->fetch()['count'];

// Overdue books count for teacher's school - Simplified query
$overdueStmt = $pdo->prepare("
    SELECT COUNT(*) as count 
    FROM borrow_records br 
    JOIN users u ON br.user_id = u.user_id 
    WHERE br.return_date IS NULL AND br.due_date < CURDATE() AND u.school_id = ?
");
$overdueStmt->execute([$teacher['school_id']]);
$overdueCount = $overdueStmt->fetch()['count'];

// Get recently added books for teacher's school
$recentBooksStmt = $pdo->prepare("
    SELECT b.* 
    FROM books b 
    WHERE b.school_id = ? 
    ORDER BY b.created_at DESC 
    LIMIT 5
");
$recentBooksStmt->execute([$teacher['school_id']]);
$recentBooks = $recentBooksStmt->fetchAll();

// Get recent student activity for teacher's school - Improved query
$recentActivityStmt = $pdo->prepare("
    SELECT br.*, b.title, b.author, u.username, u.full_name 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    JOIN users u ON br.user_id = u.user_id 
    WHERE u.school_id = ? AND b.school_id = ?
    ORDER BY br.borrow_date DESC 
    LIMIT 5
");
$recentActivityStmt->execute([$teacher['school_id'], $teacher['school_id']]);
$recentActivity = $recentActivityStmt->fetchAll();

// Function to convert datetime to time ago format
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Teacher Dashboard - Epistome</title>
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
  
  .user-school {
    color: #DCC9A9;
    font-size: 12px;
    opacity: 0.9;
    background: rgba(78, 104, 81, 0.3);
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
  
  /* Dashboard Header */
  .dashboard-header {
    background: #4E6851;
    border-radius: 12px;
    padding: 20px 25px;
    color: #DCC9A9;
    margin-bottom: 30px;
    border-bottom: 3px solid #B83A2D;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  }
  
  .dashboard-header h1 {
    font-family: 'Special Elite', cursive;
    font-size: 28px;
    margin-bottom: 5px;
  }
  
  .dashboard-header p {
    opacity: 0.9;
    font-size: 14px;
  }
  
  .dashboard-header .time-display {
    color: #DCC9A9;
    font-size: 15px;
    display: flex;
    align-items: center;
    gap: 8px;
  }
  
  /* Stats Grid */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
  }
  
  .stat-card {
    background: #f8f6f0;
    padding: 25px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    gap: 20px;
    border: 2px solid #4E6851;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
  }
  
  .stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    background: #4E6851;
    color: #DCC9A9;
    flex-shrink: 0;
  }
  
  .overdue-books .stat-icon {
    background: #B83A2D;
  }
  
  .stat-info h3 {
    font-size: 32px;
    font-weight: 800;
    margin-bottom: 5px;
    color: #4E6851;
    font-family: 'Special Elite', cursive;
  }
  
  .stat-info p {
    color: #4E6851;
    font-size: 14px;
    font-weight: 500;
    opacity: 0.9;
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
  
  /* Quick Actions */
  .quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin: 20px 0;
  }
  
  .action-card {
    background: #f8f6f0;
    padding: 25px;
    border-radius: 12px;
    text-align: center;
    border: 2px solid #4E6851;
    transition: all 0.3s ease;
    text-decoration: none;
    color: #4E6851;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .action-card:hover {
    background: #4E6851;
    color: #DCC9A9;
    transform: translateY(-8px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.15);
  }
  
  .action-card i {
    font-size: 32px;
    margin-bottom: 15px;
    display: block;
  }
  
  .action-card h3 {
    font-size: 18px;
    font-weight: 600;
  }
  
  /* Activity Lists */
  .activity-list {
    list-style: none;
  }
  
  .activity-item {
    padding: 15px 0;
    border-bottom: 1px solid #e1e4e8;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: background-color 0.2s ease;
  }
  
  .activity-item:hover {
    background-color: rgba(78, 104, 81, 0.05);
  }
  
  .activity-item:last-child {
    border-bottom: none;
  }
  
  .activity-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 16px;
    flex-shrink: 0;
  }
  
  .activity-details {
    flex: 1;
  }
  
  .activity-title {
    font-weight: 500;
    color: #4E6851;
    margin-bottom: 4px;
  }
  
  .activity-info {
    font-size: 14px;
    color: #4E6851;
    opacity: 0.8;
  }
  
  .activity-time {
    text-align: right;
    font-size: 13px;
    color: #4E6851;
    opacity: 0.8;
    flex-shrink: 0;
  }
  
  /* Buttons */
  .btn {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    text-decoration: none;
  }
  
  .btn-primary {
    background: #4E6851;
    color: white;
  }
  
  .btn-primary:hover {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  .btn-center {
    display: block;
    text-align: center;
    margin-top: 20px;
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
    
    .quick-actions {
      grid-template-columns: repeat(2, 1fr);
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
    
    .stats-grid {
      grid-template-columns: 1fr 1fr;
    }
    
    .dashboard-header {
      flex-direction: column;
      text-align: center;
      gap: 15px;
    }
    
    .quick-actions {
      grid-template-columns: 1fr;
    }
  }
  
  @media (max-width: 600px) {
    .stats-grid {
      grid-template-columns: 1fr;
    }
    
    .main-content {
      padding: 15px;
    }
    
    .activity-item {
      flex-direction: column;
      text-align: center;
      gap: 10px;
    }
    
    .activity-time {
      text-align: center;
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
        <?= strtoupper(substr($teacher['full_name'], 0, 1)) ?>
      </div>
      <div class="user-name-display"><?= htmlspecialchars($teacher['full_name']) ?></div>
      <div class="user-role">Teacher</div>
      <?php if ($school): ?>
        <div class="user-role"><?= htmlspecialchars($school['school_name']) ?></div>
      <?php endif; ?>
    </div>
    
    <div class="action-grid">
      <a href="dashboard.php" class="action-btn active">
        <div class="action-icon">
          <i class="fas fa-home"></i>
        </div>
        <span class="action-text">Dashboard</span>
      </a>
      
      <a href="manage_books.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-book"></i>
        </div>
        <span class="action-text">Manage Books</span>
      </a>
      
      <a href="students.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-users"></i>
        </div>
        <span class="action-text">Students</span>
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
    <!-- Header -->
    <div class="dashboard-header">
      <div>
        <h1>Welcome, <?= htmlspecialchars($teacher['full_name']) ?>!</h1>
        <p>Teacher Dashboard - <?= htmlspecialchars($school['school_name']) ?> - <?= date('l, F j, Y') ?></p>
      </div>
      <div class="time-display">
        <i class="fas fa-clock"></i> <?= date('h:i A') ?>
      </div>
    </div>
    
    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?= $booksCount ?></h3>
          <p>Total Books</p>
        </div>
      </div>
      
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-users"></i>
        </div>
        <div class="stat-info">
          <h3><?= $studentsCount ?></h3>
          <p>Students</p>
        </div>
      </div>
      
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-exchange-alt"></i>
        </div>
        <div class="stat-info">
          <h3><?= $activeBorrows ?></h3>
          <p>Active Borrows</p>
        </div>
      </div>
      
      <div class="stat-card overdue-books">
        <div class="stat-icon">
          <i class="fas fa-exclamation-triangle"></i>
        </div>
        <div class="stat-info">
          <h3><?= $overdueCount ?></h3>
          <p>Overdue Books</p>
        </div>
      </div>
    </div>
    
    <!-- Recently Added Books -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-book"></i>
        <span>Recently Added Books (<?= htmlspecialchars($school['school_name']) ?>)</span>
      </div>
      
      <ul class="activity-list">
        <?php if (count($recentBooks) > 0): ?>
          <?php foreach ($recentBooks as $book): ?>
            <li class="activity-item fade-in">
              <div class="activity-icon">
                <i class="fas fa-book"></i>
              </div>
              <div class="activity-details">
                <div class="activity-title">New Book Added</div>
                <div class="activity-info">"<?= htmlspecialchars($book['title']) ?>" by <?= htmlspecialchars($book['author']) ?></div>
              </div>
              <div class="activity-time">
                <?= time_elapsed_string($book['created_at']) ?>
              </div>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="activity-item">
            <div class="activity-details">
              <div class="activity-info">No books added yet to <?= htmlspecialchars($school['school_name']) ?></div>
            </div>
          </li>
        <?php endif; ?>
      </ul>
      
      <a href="manage_books.php" class="btn btn-primary btn-center">
        <i class="fas fa-book"></i> View All Books
      </a>
    </div>
    
    <!-- Recent Student Activity -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-user-graduate"></i>
        <span>Recent Student Activity (<?= htmlspecialchars($school['school_name']) ?>)</span>
      </div>
      
      <ul class="activity-list">
        <?php if (count($recentActivity) > 0): ?>
          <?php foreach ($recentActivity as $activity): 
            $action = $activity['return_date'] ? 'returned' : 'borrowed';
            $icon = $activity['return_date'] ? 'fa-undo' : 'fa-exchange-alt';
          ?>
            <li class="activity-item fade-in">
              <div class="activity-icon">
                <i class="fas <?= $icon ?>"></i>
              </div>
              <div class="activity-details">
                <div class="activity-title">Book <?= $action ?></div>
                <div class="activity-info"><?= htmlspecialchars($activity['full_name']) ?> <?= $action ?> "<?= htmlspecialchars($activity['title']) ?>"</div>
              </div>
              <div class="activity-time">
                <?= time_elapsed_string($activity['borrow_date']) ?>
              </div>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="activity-item">
            <div class="activity-details">
              <div class="activity-info">No recent student activity in <?= htmlspecialchars($school['school_name']) ?></div>
            </div>
          </li>
        <?php endif; ?>
      </ul>
      
      <a href="borrow.php" class="btn btn-primary btn-center">
        <i class="fas fa-exchange-alt"></i> View All Borrow Records
      </a>
    </div>
  </div>

  <script>
    // Simple clock update
    function updateClock() {
      const now = new Date();
      const timeElem = document.querySelector('.time-display');
      timeElem.innerHTML = '<i class="fas fa-clock"></i> ' + now.toLocaleTimeString('en-US', {hour: '2-digit', minute:'2-digit'});
    }
    
    setInterval(updateClock, 60000);
    
    // Add subtle animations to elements
    document.addEventListener('DOMContentLoaded', function() {
      const statCards = document.querySelectorAll('.stat-card');
      const activityItems = document.querySelectorAll('.activity-item');
      
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
      
      activityItems.forEach((item, index) => {
        item.style.animationDelay = `${index * 0.1}s`;
        if (!item.classList.contains('fade-in')) {
          item.classList.add('fade-in');
        }
      });
    });
  </script>
</body>
</html>
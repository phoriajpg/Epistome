<?php
session_start();
require_once "../../config/db.php"; // adjust path if needed

// Protect page
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit();
}

// Fetch admin info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, role, school_id FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

if (!$admin || ($admin['role'] !== 'admin' && $admin['role'] !== 'librarian')) {
    die("❌ Admin not found.");
}

// Get school info
$school = null;
if (!empty($admin['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT * FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$admin['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get recent books
$recentBooksStmt = $pdo->prepare("
    SELECT * 
    FROM books 
    WHERE school_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$recentBooksStmt->execute([$admin['school_id']]);
$recentBooks = $recentBooksStmt->fetchAll();

// Get pending approvals (librarians and schools)
$pendingLibrariansStmt = $pdo->query("SELECT COUNT(*) AS count FROM users WHERE role='librarian' AND status='pending'");
$pendingLibrarians = $pendingLibrariansStmt->fetch()['count'] ?? 0;

$pendingSchoolsStmt = $pdo->query("SELECT COUNT(*) AS count FROM schools WHERE status='pending'");
$pendingSchools = $pendingSchoolsStmt->fetch()['count'] ?? 0;

// Get recent activity (last 7 days)
$recentActivityStmt = $pdo->prepare("
    SELECT 'Book Added' AS activity_type, b.title AS description, b.created_at
    FROM books b
    WHERE b.school_id = ?
    
    UNION ALL
    
    SELECT 'User Registered' AS activity_type, u.full_name AS description, u.created_at
    FROM users u
    WHERE u.school_id = ?
    
    ORDER BY created_at DESC
    LIMIT 5
");
$recentActivityStmt->execute([$admin['school_id'], $admin['school_id']]);
$recentActivity = $recentActivityStmt->fetchAll(PDO::FETCH_ASSOC);

// Get borrowed books stats
$borrowedBooksStmt = $pdo->query("
    SELECT COUNT(*) as count 
    FROM books 
    WHERE available_copies < total_copies
");
$borrowedBooks = $borrowedBooksStmt->fetch()['count'] ?? 0;

// Get available books stats
$availableBooksStmt = $pdo->query("
    SELECT COUNT(*) as count 
    FROM books 
    WHERE available_copies > 0
");
$availableBooks = $availableBooksStmt->fetch()['count'] ?? 0;

// Books count
$booksCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM books 
    WHERE school_id = ?
");
$booksCountStmt->execute([$admin['school_id']]);
$booksCount = $booksCountStmt->fetchColumn();

// Teachers count
$teachersCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM users 
    WHERE school_id = ? 
      AND role = 'member' 
      AND member_type = 'teacher'
");
$teachersCountStmt->execute([$admin['school_id']]);
$teachersCount = $teachersCountStmt->fetchColumn();

// Students count
$studentsCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM users 
    WHERE school_id = ? 
      AND role = 'member' 
      AND member_type = 'student'
");
$studentsCountStmt->execute([$admin['school_id']]);
$studentsCount = $studentsCountStmt->fetchColumn();

// Librarians count
$librariansCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM users 
    WHERE school_id = ? 
      AND role = 'librarian'
");
$librariansCountStmt->execute([$admin['school_id']]);
$librariansCount = $librariansCountStmt->fetchColumn();

// Pending approvals count
$pendingStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM users 
    WHERE school_id = ? 
      AND status = 'pending'
");
$pendingStmt->execute([$admin['school_id']]);
$pendingCount = $pendingStmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - Epistome</title>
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

.user-name {
  color: #4E6851;
  font-weight: 600;
  font-size: 16px;
  margin-bottom: 2px;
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
  
  /* Pending Alerts */
  .pending-alert {
    background: #fff3cd;
    color: #856404;
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
    border-left: 4px solid #ffc107;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
  }
  
  .pending-alert a {
    color: #4E6851;
    font-weight: 600;
    text-decoration: none;
    transition: color 0.3s ease;
  }
  
  .pending-alert a:hover {
    color: #B83A2D;
    text-decoration: underline;
  }
  
  /* Statistics Grid */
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
  
  /* Two Column Layout */
  .grid-2col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
  }
  
  /* Recent Lists */
  .recent-list {
    list-style: none;
  }
  
  .recent-list li {
    padding: 15px 0;
    border-bottom: 1px solid #e1e4e8;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: background-color 0.2s ease;
  }
  
  .recent-list li:hover {
    background-color: rgba(78, 104, 81, 0.05);
  }
  
  .recent-list li:last-child {
    border-bottom: none;
  }
  
  .book-cover {
    width: 45px;
    height: 55px;
    background: #4E6851;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 14px;
    flex-shrink: 0;
  }
  
  .activity-icon {
    width: 35px;
    height: 35px;
    border-radius: 50%;
    background: #4E6851;
    color: #DCC9A9;
    display: flex;
    align-items: center;
    justify-content: center;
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
  
  .activity-time {
    font-size: 13px;
    color: #666;
  }
  
  /* School Information */
  .school-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 15px;
  }
  
  .info-item {
    padding: 12px;
    background: white;
    border-radius: 8px;
    border: 1px solid #e1e4e8;
  }
  
  .info-item strong {
    display: block;
    color: #4E6851;
    font-size: 13px;
    margin-bottom: 5px;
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
    .grid-2col {
      grid-template-columns: 1fr;
    }
    
    .vertical-header {
      width: 220px;
    }
    
    .main-content {
      margin-left: 220px;
      padding: 25px;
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
  }
  
  @media (max-width: 600px) {
    .stats-grid {
      grid-template-columns: 1fr;
    }
    
    .main-content {
      padding: 15px;
    }
    
    .stat-card {
      flex-direction: column;
      text-align: center;
      gap: 15px;
    }
    
    .recent-list li {
      flex-direction: column;
      text-align: center;
      gap: 10px;
    }
    
    .school-info {
      grid-template-columns: 1fr;
    }
  }
</style>
</head>
<body>
  <div class="vertical-header">
    <div class="logo-section">
      <div class="logo">EPISTOME</div>
      <div class="tagline">Digital Library</div>
    </div>

    <div class="user-profile">
      <div class="profile-img">
        <?= isset($admin['full_name']) ? strtoupper(substr($admin['full_name'], 0, 1)) : 'U' ?>
      </div>
      <div class="user-name-display"><?= isset($admin['full_name']) ? htmlspecialchars($admin['full_name']) : 'Unknown User' ?></div>
      <div class="user-role"><?= isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : 'Unknown' ?></div>
      <?php if (isset($school) && $school): ?>
        <div class="user-role"><?= htmlspecialchars($school['school_name']) ?></div>
      <?php endif; ?>
    </div>

    <div class="action-grid">
      <a href="dashboard.php" class="action-btn active">
        <div class="action-icon"><i class="fas fa-home"></i></div>
        <span class="action-text">Dashboard</span>
      </a>
      <a href="users.php" class="action-btn">
        <div class="action-icon"><i class="fas fa-users"></i></div>
        <span class="action-text">Users</span>
      </a>
      <a href="all_books.php" class="action-btn">
        <div class="action-icon"><i class="fas fa-book"></i></div>
        <span class="action-text">Books</span>
      </a>
      <a href="borrowings.php" class="action-btn">
        <div class="action-icon"><i class="fas fa-exchange-alt"></i></div>
        <span class="action-text">Borrowings</span>
      </a>
    </div>
    <div class="logout-section">
      <a href="../../logout.php" class="logout-btn">
        <div class="action-icon"><i class="fas fa-sign-out-alt"></i></div>
        <span class="action-text">Logout</span>
      </a>
    </div>
  </div>

  <div class="main-content">
    <div class="dashboard-header">
      <div>
        <h1>Welcome, <?= htmlspecialchars($admin['full_name']) ?>!</h1>
        <p>Your administrator dashboard - <?= date('l, F j, Y') ?></p>
      </div>
      <div class="time-display">
        <i class="fas fa-clock"></i> <?= date('h:i A') ?>
      </div>
    </div>

    <?php if($school): ?>
    <div class="content-section">
      <div class="section-title"><i class="fas fa-school"></i> School Information</div>
      <div class="school-info">
        <div class="info-item">
          <strong>Name</strong>
          <?= htmlspecialchars($school['school_name']) ?>
        </div>
        <div class="info-item">
          <strong>Code</strong>
          <?= htmlspecialchars($school['school_code'] ?? '-') ?>
        </div>
        <div class="info-item">
          <strong>Status</strong>
          <span style="color: <?= $school['status'] == 'approved' ? '#2e7d32' : '#f57c00' ?>;">
            <?= ucfirst($school['status']) ?>
          </span>
        </div>
        <div class="info-item">
          <strong>Registered</strong>
          <?= date('F j, Y', strtotime($school['created_at'])) ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Pending Approvals Alert -->
    <?php if ($pendingLibrarians > 0 || $pendingSchools > 0): ?>
    <div class="pending-alert">
      <i class="fas fa-exclamation-circle"></i>
      <div>
        <strong>Pending Approvals:</strong>
        <?php if ($pendingLibrarians > 0): ?>
          <a href="manage_users.php?filter=pending"><?= $pendingLibrarians ?> librarian(s)</a>
        <?php endif; ?>
        <?php if ($pendingSchools > 0): ?>
          <?php if ($pendingLibrarians > 0): ?> | <?php endif; ?>
          <a href="manage_schools.php?filter=pending"><?= $pendingSchools ?> school(s)</a>
        <?php endif; ?>
        need approval.
      </div>
    </div>
    <?php endif; ?>

    <!-- Two Column Layout -->
    <div class="grid-2col">
      <!-- Recent Books -->
      <div class="content-section">
        <div class="section-title"><i class="fas fa-book"></i> Recently Added Books</div>
        <?php if (!empty($recentBooks)): ?>
          <ul class="recent-list">
            <?php foreach ($recentBooks as $book): ?>
              <li>
                <div class="book-cover">
                  <i class="fas fa-book"></i>
                </div>
                <div class="activity-details">
                  <div class="activity-title"><?= htmlspecialchars($book['title']) ?></div>
                  <div class="activity-time">by <?= htmlspecialchars($book['author']) ?> • <?= date('M j, Y', strtotime($book['created_at'])) ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p style="text-align: center; color: #666; padding: 20px;">No books added yet.</p>
        <?php endif; ?>
      </div>

      <!-- Recent Activity -->
      <div class="content-section">
        <div class="section-title"><i class="fas fa-history"></i> Recent Activity</div>
        <?php if (!empty($recentActivity)): ?>
          <ul class="recent-list">
            <?php foreach ($recentActivity as $activity): ?>
              <li>
                <div class="activity-icon">
                  <i class="fas fa-<?= strpos(strtolower($activity['activity_type']), 'book') !== false ? 'book' : 'user' ?>"></i>
                </div>
                <div class="activity-details">
                  <div class="activity-title"><?= htmlspecialchars($activity['activity_type']) ?>: <?= htmlspecialchars($activity['description']) ?></div>
                  <div class="activity-time"><?= date('M j, Y g:i A', strtotime($activity['created_at'])) ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p style="text-align: center; color: #666; padding: 20px;">No recent activity.</p>
        <?php endif; ?>
      </div>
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
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
<?php
session_start();
require_once "../../config/db.php";

// Protect page
if (
    !isset($_SESSION['user_id']) || 
    $_SESSION['role'] !== "member" || 
    $_SESSION['member_type'] !== "student"
) {
    header("Location: ../../login.php");
    exit();
}

// Fetch student info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Get school info
$school = null;
if (!empty($student['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$student['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get borrowed books count
$borrowedStmt = $pdo->prepare("SELECT COUNT(*) as count FROM borrow_records WHERE user_id = ? AND return_date IS NULL");
$borrowedStmt->execute([$_SESSION['user_id']]);
$borrowedCount = $borrowedStmt->fetch()['count'];

// Get overdue books count
$overdueStmt = $pdo->prepare("SELECT COUNT(*) as count FROM borrow_records WHERE user_id = ? AND return_date IS NULL AND due_date < CURDATE()");
$overdueStmt->execute([$_SESSION['user_id']]);
$overdueCount = $overdueStmt->fetch()['count'];

// Get recently borrowed books
$recentStmt = $pdo->prepare("SELECT b.title, b.author, br.borrow_date, br.due_date 
                             FROM borrow_records br 
                             JOIN books b ON br.book_id = b.book_id 
                             WHERE br.user_id = ? 
                             ORDER BY br.borrow_date DESC 
                             LIMIT 5");
$recentStmt->execute([$_SESSION['user_id']]);
$recentBooks = $recentStmt->fetchAll();

// Get reading challenges progress
$challengeStmt = $pdo->prepare("SELECT COUNT(*) as books_read FROM borrow_records WHERE user_id = ? AND return_date IS NOT NULL AND MONTH(borrow_date) = MONTH(CURDATE())");
$challengeStmt->execute([$_SESSION['user_id']]);
$booksThisMonth = $challengeStmt->fetch()['books_read'];

// Get recommended books (based on most borrowed books in school)
$recommendedStmt = $pdo->prepare("
    SELECT b.title, b.author, b.category, COUNT(br.book_id) as borrow_count
    FROM books b
    LEFT JOIN borrow_records br ON b.book_id = br.book_id
    WHERE b.school_id = ?
    GROUP BY b.book_id
    ORDER BY borrow_count DESC
    LIMIT 5
");
$recommendedStmt->execute([$student['school_id']]);
$recommendedBooks = $recommendedStmt->fetchAll();

// Get reading statistics
$totalBooksReadStmt = $pdo->prepare("SELECT COUNT(*) as count FROM borrow_records WHERE user_id = ? AND return_date IS NOT NULL");
$totalBooksReadStmt->execute([$_SESSION['user_id']]);
$totalBooksRead = $totalBooksReadStmt->fetch()['count'];

// Calculate reading level based on books read
$readingLevel = "Beginner";
if ($totalBooksRead >= 20) $readingLevel = "Expert Reader";
elseif ($totalBooksRead >= 10) $readingLevel = "Advanced Reader";
elseif ($totalBooksRead >= 5) $readingLevel = "Intermediate Reader";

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
$favoriteCategory = $favCategory ? $favCategory['category'] : "Not enough data";

// Get current date and time for display
$currentDate = date('l, F j, Y');
$currentTime = date('h:i A');

// Calculate days until next challenge (end of month)
$daysInMonth = date('t');
$currentDay = date('j');
$daysLeftInMonth = $daysInMonth - $currentDay;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Dashboard - Epistome</title>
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
  
  .overdue-books .stat-icon {
    background: #B83A2D;
  }
  
  .reading-level .stat-icon {
    background: #2c3e50;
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
  
  /* Challenge Section */
  .challenge-container {
    background: #4E6851;
    border-radius: 8px;
    padding: 20px;
    color: #DCC9A9;
    margin-bottom: 15px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  }
  
  .challenge-title {
    font-weight: 600;
    margin-bottom: 15px;
    display: flex;
    align-items: center;
    gap: 8px;
  }
  
  .progress-bar {
    height: 20px;
    background: #DCC9A9;
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 10px;
  }
  
  .progress-fill {
    height: 100%;
    background: #B83A2D;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 12px;
    font-weight: 600;
    transition: width 0.5s ease;
  }
  
  .challenge-info {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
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
  
  .due-date {
    text-align: right;
    flex-shrink: 0;
  }
  
  .due-date .label {
    font-size: 11px;
    color: #4E6851;
    opacity: 0.8;
  }
  
  .due-date .date {
    font-size: 13px;
    font-weight: 600;
  }
  
  /* Reading Statistics */
  .reading-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 15px;
  }
  
  .stat-item {
    padding: 15px;
    background: #4E6851;
    color: #DCC9A9;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
  }
  
  .stat-item strong {
    display: block;
    font-size: 24px;
    margin-bottom: 5px;
  }
  
  .stat-item span {
    font-size: 14px;
    opacity: 0.9;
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
    
    .reading-stats {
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
      <a href="dashboard.php" class="action-btn active">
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
      
      <a href="profile.php" class="action-btn">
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
    <!-- Header -->
    <div class="dashboard-header">
      <div>
        <h1>Welcome, <?= htmlspecialchars($student['full_name']) ?>!</h1>
        <p>Your personal library dashboard</p>
      </div>
      <div class="time-display">
        <i class="fas fa-clock"></i> <?= $currentTime ?>
      </div>
    </div>

    <!-- Reading Statistics -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-chart-pie"></i>
        <span>Your Reading Statistics</span>
      </div>
      
      <div class="reading-stats">
        <div class="stat-item">
          <strong><?= $totalBooksRead ?></strong>
          <span>Total Books Read</span>
        </div>
        
        <div class="stat-item">
          <strong><?= $booksThisMonth ?></strong>
          <span>Books This Month</span>
        </div>
      </div>
    </div>
    
    <!-- Two Column Layout -->
    <div class="grid-2col">
      <!-- Currently Borrowed Books -->
      <div class="content-section">
        <div class="section-title">
          <i class="fas fa-history"></i>
          <span>Currently Borrowed Books</span>
        </div>
        
        <ul class="recent-list">
          <?php if (count($recentBooks) > 0): ?>
            <?php foreach ($recentBooks as $book): 
              $isOverdue = strtotime($book['due_date']) < time();
            ?>
              <li>
                <div class="book-cover">
                  <i class="fas fa-book"></i>
                </div>
                <div class="activity-details">
                  <div class="activity-title"><?= htmlspecialchars($book['title']) ?></div>
                  <div class="activity-time">by <?= htmlspecialchars($book['author']) ?></div>
                </div>
                <div class="due-date">
                  <div class="label">Due Date</div>
                  <div class="date" style="color: <?= $isOverdue ? '#B83A2D' : '#4E6851' ?>;">
                    <?= date('M j, Y', strtotime($book['due_date'])) ?>
                    <?= $isOverdue ? ' (Overdue)' : '' ?>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          <?php else: ?>
            <li>
              <div class="book-cover">
                <i class="fas fa-book"></i>
              </div>
              <div class="activity-details">
                <div class="activity-title">No books borrowed yet</div>
                <div class="activity-time">Start exploring our library collection</div>
              </div>
            </li>
          <?php endif; ?>
        </ul>
      </div>
      
      <!-- Recommended Books -->
      <div class="content-section">
        <div class="section-title">
          <i class="fas fa-fire"></i>
          <span>Recommended For You</span>
        </div>
        
        <ul class="recent-list">
          <?php if (count($recommendedBooks) > 0): ?>
            <?php foreach ($recommendedBooks as $book): ?>
              <li>
                <div class="book-cover">
                  <i class="fas fa-book"></i>
                </div>
                <div class="activity-details">
                  <div class="activity-title"><?= htmlspecialchars($book['title']) ?></div>
                  <div class="activity-time">by <?= htmlspecialchars($book['author']) ?> • <?= htmlspecialchars($book['category']) ?></div>
                </div>
                <div class="due-date">
                  <div class="label">Popular</div>
                </div>
              </li>
            <?php endforeach; ?>
          <?php else: ?>
            <li>
              <div class="book-cover">
                <i class="fas fa-book"></i>
              </div>
              <div class="activity-details">
                <div class="activity-title">No recommendations yet</div>
                <div class="activity-time">Check back later for suggestions</div>
              </div>
            </li>
          <?php endif; ?>
        </ul>
      </div>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card books-borrowed">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?= $borrowedCount ?></h3>
          <p>Books Borrowed</p>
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
      
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-heart"></i>
        </div>
        <div class="stat-info">
          <h3><?= $totalBooksRead ?></h3>
          <p>Total Books Read</p>
        </div>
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
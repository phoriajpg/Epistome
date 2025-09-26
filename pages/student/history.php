<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== "member" || $_SESSION['member_type'] !== "student") {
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

// Get filter parameters
$filter = $_GET['filter'] ?? 'all';
$sort = $_GET['sort'] ?? 'return_date_desc';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15; // Records per page
$offset = ($page - 1) * $limit;

// Build query for borrowing history
$query = "
    SELECT br.*, b.title, b.author, b.isbn, b.category, b.image_path 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = :user_id
";

$params = [':user_id' => $_SESSION['user_id']];

// Add filter condition
if ($filter === 'returned') {
    $query .= " AND br.return_date IS NOT NULL";
} elseif ($filter === 'current') {
    $query .= " AND br.return_date IS NULL";
}

// Add sorting
switch ($sort) {
    case 'borrow_date_asc':
        $query .= " ORDER BY br.borrow_date ASC";
        break;
    case 'borrow_date_desc':
        $query .= " ORDER BY br.borrow_date DESC";
        break;
    case 'due_date_asc':
        $query .= " ORDER BY br.due_date ASC";
        break;
    case 'due_date_desc':
        $query .= " ORDER BY br.due_date DESC";
        break;
    case 'return_date_asc':
        $query .= " ORDER BY br.return_date ASC";
        break;
    case 'return_date_desc':
    default:
        $query .= " ORDER BY br.return_date DESC";
        break;
}

// Get total count for pagination
$countQuery = "SELECT COUNT(*) as total FROM ($query) as count_table";
$countStmt = $pdo->prepare($countQuery);
foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$totalRecords = $countStmt->fetch()['total'];
$totalPages = ceil($totalRecords / $limit);

// Add pagination to query
$query .= " LIMIT :limit OFFSET :offset";
$params[':limit'] = $limit;
$params[':offset'] = $offset;

// Fetch borrowing history
$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    if ($key === ':limit' || $key === ':offset') {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($key, $value);
    }
}
$stmt->execute();
$borrowingHistory = $stmt->fetchAll();

// Calculate stats
$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_borrowed,
        SUM(CASE WHEN return_date IS NULL THEN 1 ELSE 0 END) as currently_borrowed,
        SUM(CASE WHEN return_date IS NOT NULL THEN 1 ELSE 0 END) as books_read,
        SUM(CASE WHEN due_date < CURDATE() AND return_date IS NULL THEN 1 ELSE 0 END) as overdue_books,
        AVG(DATEDIFF(COALESCE(return_date, CURDATE()), borrow_date)) as avg_borrow_days
    FROM borrow_records 
    WHERE user_id = ?
");
$statsStmt->execute([$_SESSION['user_id']]);
$stats = $statsStmt->fetch();

// Get most borrowed categories
$categoriesStmt = $pdo->prepare("
    SELECT b.category, COUNT(*) as count 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = ? 
    GROUP BY b.category 
    ORDER BY count DESC 
    LIMIT 5
");
$categoriesStmt->execute([$_SESSION['user_id']]);
$topCategories = $categoriesStmt->fetchAll();

// Get most borrowed authors
$authorsStmt = $pdo->prepare("
    SELECT b.author, COUNT(*) as count 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = ? 
    GROUP BY b.author 
    ORDER BY count DESC 
    LIMIT 5
");
$authorsStmt->execute([$_SESSION['user_id']]);
$topAuthors = $authorsStmt->fetchAll();

// Calculate reading timeline
$timelineStmt = $pdo->prepare("
    SELECT 
        YEAR(borrow_date) as year,
        MONTH(borrow_date) as month,
        COUNT(*) as count
    FROM borrow_records 
    WHERE user_id = ? 
    GROUP BY YEAR(borrow_date), MONTH(borrow_date)
    ORDER BY year DESC, month DESC
    LIMIT 12
");
$timelineStmt->execute([$_SESSION['user_id']]);
$timelineData = $timelineStmt->fetchAll();

// Prepare timeline for display
$timeline = [];
foreach ($timelineData as $data) {
    $monthName = date('F', mktime(0, 0, 0, $data['month'], 1));
    $timeline[] = [
        'label' => $monthName . ' ' . $data['year'],
        'count' => $data['count']
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Borrowing History - Epistome</title>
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
  
  /* Filters */
  .filters-container {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 20px;
    align-items: center;
  }
  
  .filter-group {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  
  .filter-group label {
    font-weight: 600;
    color: #4E6851;
    font-size: 14px;
  }
  
  .filter-group select {
    padding: 8px 12px;
    border: 2px solid #4E6851;
    border-radius: 6px;
    background: white;
    font-size: 14px;
  }
  
  .btn {
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
  }
  
  .btn-primary {
    background: #4E6851;
    color: white;
  }
  
  .btn-primary:hover {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  /* History Table */
  .history-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
  }
  
  .history-table th,
  .history-table td {
    padding: 15px;
    text-align: left;
    border-bottom: 1px solid #e1e4e8;
  }
  
  .history-table th {
    background: #4E6851;
    color: #DCC9A9;
    font-weight: 600;
    position: sticky;
    top: 0;
  }
  
  .history-table tr:hover {
    background-color: rgba(78, 104, 81, 0.05);
  }
  
  .book-info {
    display: flex;
    align-items: center;
    gap: 15px;
  }
  
  .book-cover {
    width: 50px;
    height: 70px;
    background: #4E6851;
    border-radius: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-size: 12px;
    text-align: center;
    flex-shrink: 0;
  }
  
  .book-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 4px;
  }
  
  .book-details {
    flex: 1;
  }
  
  .book-title {
    font-weight: 600;
    color: #4E6851;
    margin-bottom: 4px;
  }
  
  .book-author {
    font-size: 14px;
    color: #4E6851;
    opacity: 0.8;
  }
  
  .status-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
  }
  
  .status-returned {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  .status-current {
    background: #e3f2fd;
    color: #1565c0;
  }
  
  .status-overdue {
    background: #ffebee;
    color: #c62828;
  }
  
  /* Pagination */
  .pagination {
    display: flex;
    justify-content: center;
    gap: 8px;
    margin-top: 25px;
  }
  
  .pagination a, .pagination span {
    padding: 8px 14px;
    border: 2px solid #4E6851;
    border-radius: 6px;
    text-decoration: none;
    color: #4E6851;
    font-weight: 600;
    transition: all 0.3s ease;
  }
  
  .pagination a:hover {
    background: #4E6851;
    color: white;
    transform: translateY(-2px);
  }
  
  .pagination .current {
    background: #4E6851;
    color: white;
  }
  
  /* Insights Section */
  .insights-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
  }
  
  .insight-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    border: 1px solid #e1e4e8;
  }
  
  .insight-card h3 {
    color: #4E6851;
    margin-bottom: 15px;
    font-size: 16px;
    font-weight: 600;
  }
  
  .insight-list {
    list-style: none;
  }
  
  .insight-list li {
    padding: 10px 0;
    border-bottom: 1px solid #e1e4e8;
    display: flex;
    justify-content: space-between;
  }
  
  .insight-list li:last-child {
    border-bottom: none;
  }
  
  .timeline-bar {
    height: 20px;
    background: #e1e4e8;
    border-radius: 10px;
    margin-top: 5px;
    overflow: hidden;
  }
  
  .timeline-fill {
    height: 100%;
    background: #4E6851;
    border-radius: 10px;
    transition: width 0.5s ease;
  }
  
  /* Empty State */
  .empty-state {
    text-align: center;
    padding: 60px 30px;
    color: #4E6851;
    background: white;
    border-radius: 12px;
    border: 2px dashed #4E6851;
    margin: 20px 0;
  }
  
  .empty-state i {
    font-size: 56px;
    margin-bottom: 20px;
    color: #4E6851;
    opacity: 0.7;
  }
  
  .empty-state p {
    font-size: 20px;
    margin-bottom: 25px;
    font-weight: 500;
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
    
    .insights-grid {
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
    
    .stats-grid {
      grid-template-columns: 1fr 1fr;
    }
    
    .history-table {
      display: block;
      overflow-x: auto;
    }
    
    .filters-container {
      flex-direction: column;
      align-items: flex-start;
    }
  }
  
  @media (max-width: 600px) {
    .stats-grid {
      grid-template-columns: 1fr;
    }
    
    .main-content {
      padding: 15px;
    }
    
    .book-info {
      flex-direction: column;
      align-items: flex-start;
      gap: 8px;
    }
    
    .book-cover {
      align-self: center;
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
      
      <a href="profile.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-user-edit"></i>
        </div>
        <span class="action-text">Profile</span>
      </a>
      
      <a href="history.php" class="action-btn active">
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
    <h1 class="page-title">Borrowing History</h1>
    
    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card fade-in">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['total_borrowed'] ?? 0 ?></h3>
          <p>Total Books Borrowed</p>
        </div>
      </div>
      
      <div class="stat-card fade-in">
        <div class="stat-icon">
          <i class="fas fa-book-open"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['books_read'] ?? 0 ?></h3>
          <p>Books Read</p>
        </div>
      </div>
      
      <div class="stat-card fade-in">
        <div class="stat-icon">
          <i class="fas fa-clock"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['currently_borrowed'] ?? 0 ?></h3>
          <p>Currently Borrowed</p>
        </div>
      </div>
      
      <div class="stat-card fade-in">
        <div class="stat-icon">
          <i class="fas fa-calendar"></i>
        </div>
        <div class="stat-info">
          <h3><?= round($stats['avg_borrow_days'] ?? 0) ?></h3>
          <p>Avg. Borrow Days</p>
        </div>
      </div>
    </div>
    
    <!-- Borrowing History -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-history"></i>
        <span>Borrowing Records</span>
      </div>
      
      <!-- Filters -->
      <form method="GET" action="history.php">
        <div class="filters-container">
          <div class="filter-group">
            <label for="filter">Filter:</label>
            <select id="filter" name="filter">
              <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Records</option>
              <option value="returned" <?= $filter === 'returned' ? 'selected' : '' ?>>Returned Books</option>
              <option value="current" <?= $filter === 'current' ? 'selected' : '' ?>>Currently Borrowed</option>
            </select>
          </div>
          
          <div class="filter-group">
            <label for="sort">Sort By:</label>
            <select id="sort" name="sort">
              <option value="borrow_date_desc" <?= $sort === 'borrow_date_desc' ? 'selected' : '' ?>>Borrow Date (Newest)</option>
              <option value="borrow_date_asc" <?= $sort === 'borrow_date_asc' ? 'selected' : '' ?>>Borrow Date (Oldest)</option>
              <option value="due_date_asc" <?= $sort === 'due_date_asc' ? 'selected' : '' ?>>Due Date (Soonest)</option>
              <option value="due_date_desc" <?= $sort === 'due_date_desc' ? 'selected' : '' ?>>Due Date (Farthest)</option>
              <option value="return_date_desc" <?= $sort === 'return_date_desc' ? 'selected' : '' ?>>Return Date (Newest)</option>
              <option value="return_date_asc" <?= $sort === 'return_date_asc' ? 'selected' : '' ?>>Return Date (Oldest)</option>
            </select>
          </div>
          
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-filter"></i> Apply Filters
          </button>
        </div>
      </form>
      
      <!-- History Table -->
      <?php if (count($borrowingHistory) > 0): ?>
        <div class="table-responsive">
          <table class="history-table">
            <thead>
              <tr>
                <th>Book</th>
                <th>Borrow Date</th>
                <th>Due Date</th>
                <th>Return Date</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($borrowingHistory as $record): 
                $hasImage = !empty($record['image_path']) && file_exists($record['image_path']);
                $today = new DateTime();
                $dueDate = new DateTime($record['due_date']);
                $isOverdue = $dueDate < $today && $record['return_date'] === null;
                
                if ($record['return_date'] !== null) {
                  $statusClass = 'status-returned';
                  $statusText = 'Returned';
                } elseif ($isOverdue) {
                  $statusClass = 'status-overdue';
                  $statusText = 'Overdue';
                } else {
                  $statusClass = 'status-current';
                  $statusText = 'Borrowed';
                }
              ?>
                <tr class="fade-in">
                  <td>
                    <div class="book-info">
                      <div class="book-cover">
                        <?php if ($hasImage): ?>
                          <img src="<?= htmlspecialchars($record['image_path']) ?>" alt="<?= htmlspecialchars($record['title']) ?>">
                        <?php else: ?>
                          <i class="fas fa-book"></i>
                        <?php endif; ?>
                      </div>
                      <div class="book-details">
                        <div class="book-title"><?= htmlspecialchars($record['title']) ?></div>
                        <div class="book-author">by <?= htmlspecialchars($record['author']) ?></div>
                        <?php if ($record['category']): ?>
                          <div class="book-category"><?= htmlspecialchars($record['category']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td><?= date('M j, Y', strtotime($record['borrow_date'])) ?></td>
                  <td><?= date('M j, Y', strtotime($record['due_date'])) ?></td>
                  <td>
                    <?= $record['return_date'] ? date('M j, Y', strtotime($record['return_date'])) : '--' ?>
                  </td>
                  <td>
                    <span class="status-badge <?= $statusClass ?>"><?= $statusText ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
          <div class="pagination">
            <?php if ($page > 1): ?>
              <a href="history.php?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                <i class="fas fa-chevron-left"></i> Prev
              </a>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
              <?php if ($i == $page): ?>
                <span class="current"><?= $i ?></span>
              <?php else: ?>
                <a href="history.php?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
              <?php endif; ?>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
              <a href="history.php?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                Next <i class="fas fa-chevron-right"></i>
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-history"></i>
          <p>No borrowing history found.</p>
          <p>Your borrowing records will appear here once you start borrowing books.</p>
        </div>
      <?php endif; ?>
    </div>
    
    <!-- Reading Insights -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-chart-pie"></i>
        <span>Reading Insights</span>
      </div>
      
      <div class="insights-grid">
        <!-- Top Categories -->
        <div class="insight-card">
          <h3>Top Categories</h3>
          <?php if (count($topCategories) > 0): ?>
            <ul class="insight-list">
              <?php foreach ($topCategories as $category): ?>
                <li>
                  <span><?= htmlspecialchars($category['category']) ?></span>
                  <span><?= $category['count'] ?> book<?= $category['count'] != 1 ? 's' : '' ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p>No category data available yet.</p>
          <?php endif; ?>
        </div>
        
        <!-- Top Authors -->
        <div class="insight-card">
          <h3>Top Authors</h3>
          <?php if (count($topAuthors) > 0): ?>
            <ul class="insight-list">
              <?php foreach ($topAuthors as $author): ?>
                <li>
                  <span><?= htmlspecialchars($author['author']) ?></span>
                  <span><?= $author['count'] ?> book<?= $author['count'] != 1 ? 's' : '' ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p>No author data available yet.</p>
          <?php endif; ?>
        </div>
        
        <!-- Reading Timeline -->
        <div class="insight-card" style="grid-column: 1 / -1;">
          <h3>Reading Timeline (Last 12 Months)</h3>
          <?php if (count($timeline) > 0): 
            $maxCount = max(array_column($timeline, 'count'));
          ?>
            <ul class="insight-list">
              <?php foreach ($timeline as $period): 
                $width = $maxCount > 0 ? ($period['count'] / $maxCount) * 100 : 0;
              ?>
                <li>
                  <div>
                    <strong><?= $period['label'] ?></strong>
                    <span><?= $period['count'] ?> book<?= $period['count'] != 1 ? 's' : '' ?></span>
                  </div>
                  <div class="timeline-bar">
                    <div class="timeline-fill" style="width: <?= $width ?>%"></div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p>No timeline data available yet.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Add subtle animations to elements
    document.addEventListener('DOMContentLoaded', function() {
      const statCards = document.querySelectorAll('.stat-card');
      const tableRows = document.querySelectorAll('.history-table tbody tr');
      
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
      
      tableRows.forEach((row, index) => {
        row.style.animationDelay = `${index * 0.05}s`;
        row.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
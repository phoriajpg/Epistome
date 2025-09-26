<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for librarians or admins
if (!isset($_SESSION['user_id']) || 
   ($_SESSION['role'] !== "admin" && $_SESSION['role'] !== "librarian")) {
    header("Location: /Epistome/public/login.php");
    exit();
}

// Fetch librarian info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$librarian = $stmt->fetch();

// Get school info
$school = null;
if (!empty($librarian['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$librarian['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get filter parameters
$statusFilter = $_GET['status'] ?? '';
$schoolFilter = $_GET['school'] ?? '';
$search = $_GET['search'] ?? '';

// Build query to get all borrowings across all schools
$query = "
    SELECT 
        br.*, 
        b.title, 
        b.author, 
        b.isbn, 
        b.category,
        u.full_name as user_name,
        u.user_id as user_id,
        s.school_name,
        DATEDIFF(CURDATE(), br.due_date) as days_overdue,
        CASE 
            WHEN br.return_date IS NOT NULL THEN 'returned'
            WHEN br.due_date < CURDATE() THEN 'overdue'
            ELSE 'active'
        END as status
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id
    JOIN users u ON br.user_id = u.user_id
    LEFT JOIN schools s ON b.school_id = s.school_id
    WHERE 1=1
";

$params = [];

// Apply filters
if (!empty($statusFilter) && $statusFilter !== 'all') {
    if ($statusFilter === 'active') {
        $query .= " AND br.return_date IS NULL AND br.due_date >= CURDATE()";
    } elseif ($statusFilter === 'overdue') {
        $query .= " AND br.return_date IS NULL AND br.due_date < CURDATE()";
    } elseif ($statusFilter === 'returned') {
        $query .= " AND br.return_date IS NOT NULL";
    }
}

if (!empty($schoolFilter)) {
    $query .= " AND b.school_id = ?";
    $params[] = $schoolFilter;
}

if (!empty($search)) {
    $query .= " AND (b.title LIKE ? OR u.full_name LIKE ? OR b.isbn LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Complete query with ordering
$query .= " ORDER BY br.borrow_date DESC, br.due_date ASC";

// Get borrowings
$borrowingsStmt = $pdo->prepare($query);
$borrowingsStmt->execute($params);
$borrowings = $borrowingsStmt->fetchAll();

// Get all schools for filter dropdown
$schoolsStmt = $pdo->query("SELECT school_id, school_name FROM schools ORDER BY school_name");
$schools = $schoolsStmt->fetchAll();

// Count borrowings by status
$activeCount = 0;
$overdueCount = 0;
$returnedCount = 0;

foreach ($borrowings as $borrowing) {
    if ($borrowing['status'] === 'active') {
        $activeCount++;
    } elseif ($borrowing['status'] === 'overdue') {
        $overdueCount++;
    } elseif ($borrowing['status'] === 'returned') {
        $returnedCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Borrowings - Librarian View - Epistome</title>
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
    z-index: 1000;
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
  
  .overdue .stat-icon {
    background: #B83A2D;
  }
  
  .returned .stat-icon {
    background: #2e7d32;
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
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 25px;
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
  
  /* Filter Section */
  .filter-form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
    padding: 20px;
    background: #f0ede4;
    border-radius: 8px;
    border: 1px solid #4E6851;
  }
  
  .form-group {
    display: flex;
    flex-direction: column;
  }
  
  .form-label {
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
    color: #4E6851;
  }
  
  .form-input, .form-select {
    padding: 12px;
    border: 2px solid #4E6851;
    border-radius: 6px;
    background: white;
    color: #4E6851;
    font-size: 14px;
    transition: border-color 0.3s ease;
  }
  
  .form-input:focus, .form-select:focus {
    outline: none;
    border-color: #B83A2D;
    box-shadow: 0 0 0 3px rgba(184, 58, 45, 0.1);
  }
  
  .filter-buttons {
    display: flex;
    gap: 12px;
    align-items: flex-end;
  }
  
  .btn {
    padding: 12px 20px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
  }
  
  .btn-primary {
    background: #4E6851;
    color: white;
  }
  
  .btn-primary:hover {
    background: #3a4f3d;
    transform: translateY(-2px);
  }
  
  .btn-secondary {
    background: #B83A2D;
    color: white;
  }
  
  .btn-secondary:hover {
    background: #9a3025;
    transform: translateY(-2px);
  }
  
  /* Borrowings Table */
  .borrowings-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    background: #f8f6f0;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #4E6851;
    margin-bottom: 30px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .borrowings-table th,
  .borrowings-table td {
    padding: 16px;
    text-align: left;
    border-bottom: 1px solid #e1e4e8;
  }
  
  .borrowings-table th {
    background: #4E6851;
    color: #DCC9A9;
    font-weight: 600;
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  
  .borrowings-table tr:nth-child(even) {
    background: #f0ede4;
  }
  
  .borrowings-table tr:hover {
    background: #e8e4d9;
  }
  
  .borrowings-table tr:last-child td {
    border-bottom: none;
  }
  
  /* Status Badges */
  .status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  
  .status-active {
    background: #e3f2fd;
    color: #1565c0;
  }
  
  .status-overdue {
    background: #ffebee;
    color: #c62828;
  }
  
  .status-returned {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  /* Table Container */
  .table-container {
    overflow-x: auto;
    border-radius: 12px;
  }
  
  /* Empty State */
  .empty-state {
    text-align: center;
    padding: 60px 40px;
    color: #4E6851;
    background: #f8f6f0;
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
    font-size: 18px;
    margin-bottom: 25px;
    color: #4E6851;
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
    
    .filter-form {
      grid-template-columns: 1fr;
    }
    
    .borrowings-table {
      display: block;
      overflow-x: auto;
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
    
    .filter-buttons {
      flex-direction: column;
    }
    
    .btn {
      width: 100%;
      justify-content: center;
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
        <?= strtoupper(substr($librarian['full_name'], 0, 1)) ?>
      </div>
      <div class="user-name-display"><?= htmlspecialchars($librarian['full_name']) ?></div>
      <div class="user-role">Librarian</div>
      <?php if ($school): ?>
        <div class="user-role"><?= htmlspecialchars($school['school_name']) ?></div>
      <?php endif; ?>
    </div>
    
    <div class="action-grid">
      <a href="dashboard.php" class="action-btn">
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
      <a href="borrowings.php" class="action-btn active">
        <div class="action-icon"><i class="fas fa-exchange-alt"></i></div>
        <span class="action-text">Borrowings</span>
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
    <div class="dashboard-header">
      <div>
        <h1>All Borrowings - Cross-School View</h1>
        <p>Manage and track borrowings across all schools</p>
      </div>
      <div class="time-display">
        <i class="fas fa-clock"></i> <?= date('h:i A') ?>
      </div>
    </div>
    
    <!-- Combined Filter and Borrowings Section -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-exchange-alt"></i>
        Borrowing Records
      </div>
      
      <!-- Filter Section -->
      <form method="GET" class="filter-form">
        <div class="form-group">
          <label class="form-label" for="search">Search</label>
          <input 
            type="text" 
            id="search" 
            name="search" 
            class="form-input" 
            placeholder="Book title, user name, or ISBN..."
            value="<?= htmlspecialchars($search) ?>"
          >
        </div>
        
        <div class="form-group">
          <label class="form-label" for="status">Status</label>
          <select id="status" name="status" class="form-select">
            <option value="all" <?= $statusFilter === 'all' || $statusFilter === '' ? 'selected' : '' ?>>All Statuses</option>
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="overdue" <?= $statusFilter === 'overdue' ? 'selected' : '' ?>>Overdue</option>
            <option value="returned" <?= $statusFilter === 'returned' ? 'selected' : '' ?>>Returned</option>
          </select>
        </div>
        
        <div class="form-group">
          <label class="form-label" for="school">School</label>
          <select id="school" name="school" class="form-select">
            <option value="">All Schools</option>
            <?php foreach ($schools as $s): ?>
              <option value="<?= $s['school_id'] ?>" <?= $schoolFilter == $s['school_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($s['school_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="filter-buttons">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-search"></i> Apply Filters
          </button>
          <a href="borrowings.php" class="btn btn-secondary">
            <i class="fas fa-times"></i> Clear Filters
          </a>
        </div>
      </form>
      
      <!-- Borrowings Table -->
      <?php if (count($borrowings) > 0): ?>
        <div class="table-container">
          <table class="borrowings-table">
            <thead>
              <tr>
                <th>Book Title</th>
                <th>Borrower</th>
                <th>School</th>
                <th>Borrow Date</th>
                <th>Due Date</th>
                <th>Return Date</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($borrowings as $borrowing): ?>
                <tr class="fade-in">
                  <td><?= htmlspecialchars($borrowing['title']) ?></td>
                  <td><?= htmlspecialchars($borrowing['user_name']) ?></td>
                  <td><?= htmlspecialchars($borrowing['school_name']) ?></td>
                  <td><?= date('M j, Y', strtotime($borrowing['borrow_date'])) ?></td>
                  <td><?= date('M j, Y', strtotime($borrowing['due_date'])) ?></td>
                  <td>
                    <?php if ($borrowing['return_date']): ?>
                      <?= date('M j, Y', strtotime($borrowing['return_date'])) ?>
                    <?php else: ?>
                      <em>Not returned</em>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($borrowing['status'] === 'active'): ?>
                      <span class="status-badge status-active">
                        <i class="fas fa-clock"></i> Active
                      </span>
                    <?php elseif ($borrowing['status'] === 'overdue'): ?>
                      <span class="status-badge status-overdue">
                        <i class="fas fa-exclamation-triangle"></i> 
                        Overdue (<?= $borrowing['days_overdue'] ?> day<?= $borrowing['days_overdue'] != 1 ? 's' : '' ?>)
                      </span>
                    <?php else: ?>
                      <span class="status-badge status-returned">
                        <i class="fas fa-check-circle"></i> Returned
                      </span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-exchange-alt"></i>
          <p>No borrowings found matching your criteria.</p>
          <?php if (!empty($search) || !empty($statusFilter) || !empty($schoolFilter)): ?>
            <p>Try adjusting your search filters.</p>
            <a href="borrowings.php" class="btn btn-primary">
              <i class="fas fa-times"></i> Clear All Filters
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

        
    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-exchange-alt"></i>
        </div>
        <div class="stat-info">
          <h3><?= count($borrowings) ?></h3>
          <p>Total Borrowings</p>
        </div>
      </div>
      
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-clock"></i>
        </div>
        <div class="stat-info">
          <h3><?= $activeCount ?></h3>
          <p>Active</p>
        </div>
      </div>
      
      <div class="stat-card overdue">
        <div class="stat-icon">
          <i class="fas fa-exclamation-triangle"></i>
        </div>
        <div class="stat-info">
          <h3><?= $overdueCount ?></h3>
          <p>Overdue</p>
        </div>
      </div>
      
      <div class="stat-card returned">
        <div class="stat-icon">
          <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-info">
          <h3><?= $returnedCount ?></h3>
          <p>Returned</p>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Add some interactive features
    document.addEventListener('DOMContentLoaded', function() {
      // Add animation to table rows
      const tableRows = document.querySelectorAll('.borrowings-table tbody tr');
      tableRows.forEach((row, index) => {
        row.style.animationDelay = `${index * 0.05}s`;
      });

      // Add hover effects to filter buttons
      const filterButtons = document.querySelectorAll('.filter-buttons .btn');
      filterButtons.forEach(btn => {
        btn.addEventListener('mouseenter', () => {
          btn.style.transform = 'translateY(-2px)';
        });
        btn.addEventListener('mouseleave', () => {
          btn.style.transform = 'translateY(0)';
        });
      });
      
      // Simple clock update
      function updateClock() {
        const now = new Date();
        const timeElem = document.querySelector('.time-display');
        timeElem.innerHTML = '<i class="fas fa-clock"></i> ' + now.toLocaleTimeString('en-US', {hour: '2-digit', minute:'2-digit'});
      }
      
      setInterval(updateClock, 60000);
      
      // Add subtle animations to elements
      const statCards = document.querySelectorAll('.stat-card');
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
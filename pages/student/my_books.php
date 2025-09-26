<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== "member" || $_SESSION['member_type'] !== "student") {
    header("Location: ../../login.php");
    exit();
}

// Handle book return
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['return_book'])) {
    $borrowId = $_POST['borrow_id'];
    
    // Verify the book belongs to the current user
    $verifyStmt = $pdo->prepare("SELECT * FROM borrow_records WHERE borrow_id = ? AND user_id = ? AND return_date IS NULL");
    $verifyStmt->execute([$borrowId, $_SESSION['user_id']]);
    
    if ($verifyStmt->rowCount() > 0) {
        // Update the return date
        $returnStmt = $pdo->prepare("UPDATE borrow_records SET return_date = NOW() WHERE borrow_id = ?");
        $returnStmt->execute([$borrowId]);
        
        // Update book availability
        $bookIdStmt = $pdo->prepare("SELECT book_id FROM borrow_records WHERE borrow_id = ?");
        $bookIdStmt->execute([$borrowId]);
        $bookId = $bookIdStmt->fetchColumn();
        
        $updateBookStmt = $pdo->prepare("UPDATE books SET available_copies = available_copies + 1 WHERE book_id = ?");
        $updateBookStmt->execute([$bookId]);
        
        // Redirect to refresh the page
        header("Location: my_books.php?returned=1");
        exit();
    }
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

// Get currently borrowed books
$currentBorrowsStmt = $pdo->prepare("
    SELECT br.*, b.title, b.author, b.isbn, b.category, b.image_path, b.book_id 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = ? AND br.return_date IS NULL 
    ORDER BY br.due_date ASC
");
$currentBorrowsStmt->execute([$_SESSION['user_id']]);
$currentBorrows = $currentBorrowsStmt->fetchAll();

// Get borrowing history (returned books)
$historyStmt = $pdo->prepare("
    SELECT br.*, b.title, b.author, b.isbn, b.category, b.image_path 
    FROM borrow_records br 
    JOIN books b ON br.book_id = b.book_id 
    WHERE br.user_id = ? AND br.return_date IS NOT NULL 
    ORDER BY br.return_date DESC 
    LIMIT 20
");
$historyStmt->execute([$_SESSION['user_id']]);
$borrowingHistory = $historyStmt->fetchAll();

// Calculate stats
$totalBorrowed = count($currentBorrows) + count($borrowingHistory);
$overdueCount = 0;
$dueSoonCount = 0;

foreach ($currentBorrows as $borrow) {
    $dueDate = new DateTime($borrow['due_date']);
    $today = new DateTime();
    
    if ($dueDate < $today) {
        $overdueCount++;
        $daysOverdue = $today->diff($dueDate)->days;
    } elseif ($dueDate->diff($today)->days <= 3) {
        $dueSoonCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Books - Epistome</title>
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
  
  /* Success Message */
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
  
  .overdue .stat-icon {
    background: #B83A2D;
  }
  
  .due-soon .stat-icon {
    background: #e67e22;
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
  
  /* Books Grid */
  .books-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 25px;
  }
  
  .book-card {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #4E6851;
    transition: all 0.3s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .book-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.15);
  }
  
  .book-cover {
    height: 200px;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    position: relative;
    overflow: hidden;
  }
  
  .book-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  
  .book-cover-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 20px;
  }
  
  .book-cover-placeholder i {
    font-size: 42px;
    margin-bottom: 15px;
    color: #DCC9A9;
  }
  
  .book-cover-placeholder div {
    font-size: 14px;
    color: #DCC9A9;
  }
  
  .book-details {
    padding: 20px;
  }
  
  .book-title {
    font-weight: 700;
    font-size: 18px;
    margin-bottom: 10px;
    color: #4E6851;
    line-height: 1.3;
  }
  
  .book-author {
    color: #4E6851;
    font-size: 15px;
    margin-bottom: 15px;
    opacity: 0.9;
  }
  
  .borrow-info {
    border-top: 1px solid #e1e4e8;
    padding-top: 15px;
    margin-top: 10px;
  }
  
  .info-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 10px;
    font-size: 14px;
  }
  
  .info-label {
    color: #4E6851;
    font-weight: 600;
  }
  
  .info-value {
    color: #4E6851;
  }
  
  .status-badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
  }
  
  .status-normal {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  .status-warning {
    background: #fff3e0;
    color: #ef6c00;
  }
  
  .status-danger {
    background: #ffebee;
    color: #c62828;
  }
  
  .status-neutral {
    background: #e3f2fd;
    color: #1565c0;
  }
  
  /* Return Button */
  .return-btn {
    display: block;
    width: 100%;
    padding: 12px;
    background: #4E6851;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    margin-top: 15px;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
  }
  
  .return-btn:hover {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  /* Confirmation Modal */
  .modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.7);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
    padding: 20px;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease;
  }
  
  .modal-overlay.active {
    opacity: 1;
    visibility: visible;
  }
  
  .modal {
    background: white;
    border-radius: 12px;
    max-width: 500px;
    width: 100%;
    box-shadow: 0 15px 40px rgba(0, 0, 0, 0.3);
    position: relative;
  }
  
  .modal-close {
    position: absolute;
    top: 20px;
    right: 20px;
    background: #B83A2D;
    color: white;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 10;
    transition: all 0.3s ease;
  }
  
  .modal-close:hover {
    background: #9b3025;
    transform: scale(1.1);
  }
  
  .modal-header {
    padding: 25px;
    background: #4E6851;
    color: white;
    position: relative;
    border-radius: 12px 12px 0 0;
  }
  
  .modal-title {
    font-size: 24px;
    margin-bottom: 8px;
    font-family: 'Special Elite', cursive;
  }
  
  .modal-body {
    padding: 25px;
  }
  
  .modal-buttons {
    display: flex;
    justify-content: flex-end;
    gap: 15px;
    margin-top: 20px;
  }
  
  .modal-btn {
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    gap: 8px;
  }
  
  .modal-confirm {
    background: #4E6851;
    color: white;
  }
  
  .modal-confirm:hover {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  .modal-cancel {
    background: #B83A2D;
    color: white;
  }
  
  .modal-cancel:hover {
    background: #9b3025;
    transform: translateY(-2px);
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
    grid-column: 1 / -1;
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
  
  .btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    background: #4E6851;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 600;
    transition: all 0.3s ease;
  }
  
  .btn:hover {
    background: #3a5042;
    transform: translateY(-2px);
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
    
    .books-grid {
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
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
    
    .books-grid {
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
    
    .modal-buttons {
      flex-direction: column;
    }
    
    .modal-btn {
      width: 100%;
      justify-content: center;
    }
  }
</style>
</head>
<body>
  <!-- Return Confirmation Modal -->
  <div class="modal-overlay" id="returnModal">
    <div class="modal">
      <div class="modal-close" onclick="closeModal()">
        <i class="fas fa-times"></i>
      </div>
      
      <div class="modal-header">
        <h3 class="modal-title">Confirm Return</h3>
      </div>
      
      <div class="modal-body">
        <p>Are you sure you want to return this book?</p>
        <form id="returnForm" method="POST" action="my_books.php">
          <input type="hidden" name="borrow_id" id="borrowIdInput">
          <input type="hidden" name="return_book" value="1">
          <div class="modal-buttons">
            <button type="button" class="modal-btn modal-cancel" onclick="closeModal()">
              <i class="fas fa-times"></i> Cancel
            </button>
            <button type="submit" class="modal-btn modal-confirm">
              <i class="fas fa-check"></i> Confirm Return
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Vertical Header with Quick Actions -->
  <div class="vertical-header">
    <div class="logo-section">
      <div class="logo">EPISTOME</div>
      <div class="tagline">Digital Library</div>
    </div>
    
    <div class="user-profile">
      <div class="profile-img">
        <?= isset($student['full_name']) ? strtoupper(substr($student['full_name'], 0, 1)) : 'U' ?>
      </div>
      <div class="user-name-display"><?= isset($student['full_name']) ? htmlspecialchars($student['full_name']) : 'Unknown User' ?></div>
      <div class="user-role">Student</div>
      <?php if ($school && isset($school['school_name'])): ?>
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
      
      <a href="my_books.php" class="action-btn active">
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
    <h1 class="page-title">My Books</h1>
    
    <?php if (isset($_GET['returned']) && $_GET['returned'] == 1): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i>
        <span>Book returned successfully!</span>
      </div>
    <?php endif; ?>
    
    <!-- Currently Borrowed Books -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-bookmark"></i>
        <span>Currently Borrowed Books (<?= count($currentBorrows) ?>)</span>
      </div>
      
      <div class="books-grid">
        <?php if (count($currentBorrows) > 0): ?>
          <?php foreach ($currentBorrows as $borrow): 
            $hasImage = !empty($borrow['image_path']) && file_exists($borrow['image_path']);
            $dueDate = new DateTime($borrow['due_date']);
            $today = new DateTime();
            $diff = $today->diff($dueDate);
            $daysLeft = $diff->days;
            
            // Determine status
            if ($dueDate < $today) {
              $daysOverdue = $today->diff($dueDate)->days;
              $statusClass = 'status-danger';
              $statusText = 'Overdue by ' . $daysOverdue . ' day' . ($daysOverdue != 1 ? 's' : '');
            } elseif ($daysLeft <= 3) {
              $statusClass = 'status-warning';
              $statusText = 'Due in ' . $daysLeft . ' day' . ($daysLeft != 1 ? 's' : '');
            } else {
              $statusClass = 'status-normal';
              $statusText = 'Due in ' . $daysLeft . ' day' . ($daysLeft != 1 ? 's' : '');
            }
          ?>
            <div class="book-card fade-in">
              <div class="book-cover">
                <?php if ($hasImage): ?>
                  <img src="<?= htmlspecialchars($borrow['image_path']) ?>" alt="<?= htmlspecialchars($borrow['title']) ?>">
                <?php else: ?>
                  <div class="book-cover-placeholder">
                    <i class="fas fa-book"></i>
                    <div><?= isset($borrow['category']) ? htmlspecialchars($borrow['category']) : 'Uncategorized' ?></div>
                  </div>
                <?php endif; ?>
              </div>
              
              <div class="book-details">
                <h3 class="book-title"><?= htmlspecialchars($borrow['title']) ?></h3>
                <p class="book-author">by <?= htmlspecialchars($borrow['author']) ?></p>
                
                <div class="borrow-info">
                  <div class="info-row">
                    <span class="info-label">Borrowed Date:</span>
                    <span class="info-value"><?= date('M j, Y', strtotime($borrow['borrow_date'])) ?></span>
                  </div>
                  
                  <div class="info-row">
                    <span class="info-label">Due Date:</span>
                    <span class="info-value"><?= date('M j, Y', strtotime($borrow['due_date'])) ?></span>
                  </div>
                  
                  <div class="info-row">
                    <span class="info-label">Status:</span>
                    <span class="status-badge <?= $statusClass ?>"><?= $statusText ?></span>
                  </div>
                  
                  <button class="return-btn" data-borrow-id="<?= $borrow['borrow_id'] ?>">
                    <i class="fas fa-undo"></i> Return Book
                  </button>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <i class="fas fa-book-open"></i>
            <p>You don't have any borrowed books at the moment.</p>
            <a href="browse.php" class="btn">
              Browse Library
            </a>
          </div>
        <?php endif; ?>
      </div>
    </div>
    
    <!-- Borrowing History -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-history"></i>
        <span>Borrowing History (<?= count($borrowingHistory) ?>)</span>
      </div>
      
      <div class="books-grid">
        <?php if (count($borrowingHistory) > 0): ?>
          <?php foreach ($borrowingHistory as $history): 
            $hasImage = !empty($history['image_path']) && file_exists($history['image_path']);
            $borrowDate = new DateTime($history['borrow_date']);
            $returnDate = new DateTime($history['return_date']);
            $daysBorrowed = $borrowDate->diff($returnDate)->days;
          ?>
            <div class="book-card fade-in">
              <div class="book-cover">
                <?php if ($hasImage): ?>
                  <img src="<?= htmlspecialchars($history['image_path']) ?>" alt="<?= htmlspecialchars($history['title']) ?>">
                <?php else: ?>
                  <div class="book-cover-placeholder">
                    <i class="fas fa-book"></i>
                    <div><?= isset($history['category']) ? htmlspecialchars($history['category']) : 'Uncategorized' ?></div>
                  </div>
                <?php endif; ?>
              </div>
              
              <div class="book-details">
                <h3 class="book-title"><?= htmlspecialchars($history['title']) ?></h3>
                <p class="book-author">by <?= htmlspecialchars($history['author']) ?></p>
                
                <div class="borrow-info">
                  <div class="info-row">
                    <span class="info-label">Borrowed Date:</span>
                    <span class="info-value"><?= date('M j, Y', strtotime($history['borrow_date'])) ?></span>
                  </div>
                  
                  <div class="info-row">
                    <span class="info-label">Returned Date:</span>
                    <span class="info-value"><?= date('M j, Y', strtotime($history['return_date'])) ?></span>
                  </div>
                  
                  <div class="info-row">
                    <span class="info-label">Duration:</span>
                    <span class="info-value"><?= $daysBorrowed ?> day<?= $daysBorrowed != 1 ? 's' : '' ?></span>
                  </div>
                  
                  <div class="info-row">
                    <span class="info-label">Status:</span>
                    <span class="status-badge status-neutral">Returned</span>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <i class="fas fa-history"></i>
            <p>Your borrowing history will appear here.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>

        <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?= count($currentBorrows) ?></h3>
          <p>Currently Borrowed</p>
        </div>
      </div>
      
      <div class="stat-card overdue">
        <div class="stat-icon">
          <i class="fas fa-exclamation-triangle"></i>
        </div>
        <div class="stat-info">
          <h3><?= $overdueCount ?></h3>
          <p>Overdue Books</p>
        </div>
      </div>
      
      <div class="stat-card due-soon">
        <div class="stat-icon">
          <i class="fas fa-clock"></i>
        </div>
        <div class="stat-info">
          <h3><?= $dueSoonCount ?></h3>
          <p>Due Soon</p>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Function to open return modal
    function openReturnModal(borrowId) {
      document.getElementById('borrowIdInput').value = borrowId;
      document.getElementById('returnModal').classList.add('active');
    }
    
    // Function to close modal
    function closeModal() {
      document.getElementById('returnModal').classList.remove('active');
    }
    
    // Add event listeners to all return buttons
    document.addEventListener('DOMContentLoaded', function() {
      const returnButtons = document.querySelectorAll('.return-btn');
      returnButtons.forEach(button => {
        button.addEventListener('click', function() {
          const borrowId = this.getAttribute('data-borrow-id');
          openReturnModal(borrowId);
        });
      });
      
      // Close modal when clicking outside
      document.getElementById('returnModal').addEventListener('click', function(e) {
        if (e.target === this) {
          closeModal();
        }
      });
      
      // Close modal with Escape key
      document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
          closeModal();
        }
      });
      
      // Add subtle animations to elements
      const bookCards = document.querySelectorAll('.book-card');
      bookCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
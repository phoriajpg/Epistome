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

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$availability = $_GET['availability'] ?? '';
$sort = $_GET['sort'] ?? 'title_asc';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 12; // Books per page
$offset = ($page - 1) * $limit;

// Build query for books
$query = "SELECT b.*, 
          (SELECT COUNT(*) FROM borrow_records br WHERE br.book_id = b.book_id AND br.return_date IS NULL) as borrowed_count
          FROM books b 
          WHERE b.school_id = :school_id";

$params = [':school_id' => $student['school_id']];

// Add search condition
if (!empty($search)) {
    $query .= " AND (b.title LIKE :search OR b.author LIKE :search OR b.isbn LIKE :search)";
    $params[':search'] = "%$search%";
}

// Add category filter
if (!empty($category) && $category !== 'all') {
    $query .= " AND b.category = :category";
    $params[':category'] = $category;
}

// Add availability filter
if ($availability === 'available') {
    $query .= " AND b.available_copies > 0";
} elseif ($availability === 'unavailable') {
    $query .= " AND b.available_copies <= 0";
}

// Add sorting
switch ($sort) {
    case 'title_asc':
        $query .= " ORDER BY b.title ASC";
        break;
    case 'title_desc':
        $query .= " ORDER BY b.title DESC";
        break;
    case 'author_asc':
        $query .= " ORDER BY b.author ASC";
        break;
    case 'author_desc':
        $query .= " ORDER BY b.author DESC";
        break;
    case 'newest':
        $query .= " ORDER BY b.created_at DESC";
        break;
    case 'oldest':
        $query .= " ORDER BY b.created_at ASC";
        break;
    default:
        $query .= " ORDER by b.title ASC";
}

// Get total count for pagination
$countQuery = "SELECT COUNT(*) as total FROM ($query) as count_table";
$countStmt = $pdo->prepare($countQuery);
foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$totalBooks = $countStmt->fetch()['total'];
$totalPages = ceil($totalBooks / $limit);

// Add pagination to query
$query .= " LIMIT :limit OFFSET :offset";
$params[':limit'] = $limit;
$params[':offset'] = $offset;

// Fetch books
$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    if ($key === ':limit' || $key === ':offset') {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($key, $value);
    }
}
$stmt->execute();
$books = $stmt->fetchAll();

// Get all categories for filter dropdown
$categoryStmt = $pdo->prepare("SELECT DISTINCT category FROM books WHERE school_id = ? AND category IS NOT NULL AND category != '' ORDER BY category");
$categoryStmt->execute([$student['school_id']]);
$categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);

// Check if student has already borrowed a book
function isBookBorrowed($pdo, $bookId, $userId) {
    $borrowedStmt = $pdo->prepare("SELECT COUNT(*) FROM borrow_records WHERE book_id = ? AND user_id = ? AND return_date IS NULL");
    $borrowedStmt->execute([$bookId, $userId]);
    return $borrowedStmt->fetchColumn() > 0;
}

// Handle book borrowing
if (isset($_POST['borrow_book']) && isset($_POST['book_id'])) {
    $bookId = $_POST['book_id'];
    
    // Check if book is available
    $availabilityStmt = $pdo->prepare("SELECT available_copies FROM books WHERE book_id = ?");
    $availabilityStmt->execute([$bookId]);
    $availableCopies = $availabilityStmt->fetchColumn();
    
    if ($availableCopies > 0 && !isBookBorrowed($pdo, $bookId, $_SESSION['user_id'])) {
        // Calculate due date (2 weeks from now)
        $borrowDate = date('Y-m-d');
        $dueDate = date('Y-m-d', strtotime('+14 days'));
        
        // Insert borrow record
        $borrowStmt = $pdo->prepare("INSERT INTO borrow_records (book_id, user_id, borrow_date, due_date) VALUES (?, ?, ?, ?)");
        $borrowStmt->execute([$bookId, $_SESSION['user_id'], $borrowDate, $dueDate]);
        
        // Update available copies
        $updateStmt = $pdo->prepare("UPDATE books SET available_copies = available_copies - 1 WHERE book_id = ?");
        $updateStmt->execute([$bookId]);
        
        $successMessage = "Book borrowed successfully! Due date: $dueDate";
        
        // Refresh page to update availability
        header("Location: browse.php?" . http_build_query($_GET));
        exit();
    } else {
        $errorMessage = "Cannot borrow this book. It may be unavailable or you may have already borrowed it.";
    }
}

// Get book details for modal if requested
$bookDetails = null;
if (isset($_GET['book_id'])) {
    $bookId = $_GET['book_id'];
    $bookStmt = $pdo->prepare("SELECT * FROM books WHERE book_id = ?");
    $bookStmt->execute([$bookId]);
    $bookDetails = $bookStmt->fetch();
    
    // Check if this book is borrowed by the current user
    if ($bookDetails) {
        $bookDetails['is_borrowed'] = isBookBorrowed($pdo, $bookId, $_SESSION['user_id']);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Browse Catalog - Epistome</title>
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
  
  /* Filters Section */
  .filters-section {
    background: #f8f6f0;
    padding: 25px;
    border-radius: 12px;
    border: 2px solid #4E6851;
    margin-bottom: 30px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
  }
  
  .filter-group {
    display: flex;
    flex-direction: column;
  }
  
  .filter-group label {
    font-weight: 600;
    margin-bottom: 10px;
    color: #4E6851;
    font-size: 14px;
  }
  
  .filter-group select, .filter-group input {
    padding: 12px 15px;
    border: 2px solid #4E6851;
    border-radius: 8px;
    background: white;
    font-size: 14px;
    transition: border-color 0.3s ease;
  }
  
  .filter-group select:focus, .filter-group input:focus {
    outline: none;
    border-color: #B83A2D;
  }
  
  .filter-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 20px;
  }
  
  .results-count {
    color: #4E6851;
    font-weight: 600;
    font-size: 15px;
  }
  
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
  
  /* Books Grid */
  .books-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 25px;
    margin-bottom: 40px;
  }
  
  .book-card {
    background: #f8f6f0;
    border-radius: 12px;
    overflow: hidden;
    border: 2px solid #4E6851;
    transition: all 0.3s ease;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
  }
  
  .book-card:hover {
    transform: translateY(-8px);
    box-shadow: 0 12px 25px rgba(0,0,0,0.15);
  }
  
  .book-cover {
    height: 300px;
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
    height: 46px;
    overflow: hidden;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
  }
  
  .book-author {
    color: #4E6851;
    font-size: 15px;
    margin-bottom: 15px;
    opacity: 0.9;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  
  .book-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: #4E6851;
    font-size: 14px;
    margin-bottom: 15px;
    flex-wrap: wrap;
    gap: 8px;
  }
  
  .availability {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
  }
  
  .available {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  .unavailable {
    background: #ffebee;
    color: #c62828;
  }
  
  /* Empty State */
  .empty-state {
    text-align: center;
    padding: 60px 30px;
    color: #4E6851;
    background: #f8f6f0;
    border-radius: 12px;
    border: 2px solid #4E6851;
    margin: 30px 0;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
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
  
  /* Pagination */
  .pagination {
    display: flex;
    justify-content: center;
    gap: 12px;
    margin-top: 40px;
  }
  
  .pagination a, .pagination span {
    padding: 10px 18px;
    border: 2px solid #4E6851;
    border-radius: 8px;
    text-decoration: none;
    color: #4E6851;
    font-weight: 600;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 6px;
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
  
  /* Modal Styles */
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
    max-width: 700px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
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
  }
  
  .modal-title {
    font-size: 28px;
    margin-bottom: 8px;
    font-family: 'Special Elite', cursive;
    line-height: 1.3;
  }
  
  .modal-author {
    font-size: 18px;
    opacity: 0.9;
  }
  
  .modal-body {
    padding: 25px;
  }
  
  .modal-book-cover {
    width: 100%;
    height: 350px;
    background: #f0f0f0;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 25px;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
  }
  
  .modal-book-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  
  .modal-book-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 25px;
  }
  
  .modal-info-item {
    margin-bottom: 15px;
  }
  
  .modal-info-label {
    font-weight: 600;
    color: #4E6851;
    margin-bottom: 8px;
    font-size: 14px;
  }
  
  .modal-info-value {
    color: #2c3e50;
    font-size: 16px;
  }
  
  .modal-actions {
    display: flex;
    justify-content: center;
    margin-top: 25px;
  }
  
  .btn-borrow {
    background: #4E6851;
    color: white;
    border: none;
    padding: 15px 30px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.3s ease;
    font-size: 16px;
    display: inline-flex;
    align-items: center;
    gap: 10px;
  }
  
  .btn-borrow:hover:not(:disabled) {
    background: #3a5042;
    transform: translateY(-2px);
  }
  
  .btn-borrow:disabled {
    background: #cccccc;
    cursor: not-allowed;
    transform: none;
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
      grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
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
    
    .filters-grid {
      grid-template-columns: 1fr;
    }
    
    .filter-actions {
      flex-direction: column;
      gap: 20px;
    }
    
    .books-grid {
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    }
    
    .modal-book-info {
      grid-template-columns: 1fr;
    }
  }
  
  @media (max-width: 600px) {
    .main-content {
      padding: 15px;
    }
    
    .books-grid {
      grid-template-columns: 1fr;
    }
    
    .book-cover {
      height: 250px;
    }
    
    .modal {
      margin: 10px;
    }
    
    .pagination {
      flex-wrap: wrap;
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
      
      <a href="browse.php" class="action-btn active">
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
    <h1 class="page-title">Browse Library Catalog</h1>
    
    <!-- Messages -->
    <?php if (isset($successMessage)): ?>
      <div class="message success">
        <i class="fas fa-check-circle"></i> <?= $successMessage ?>
      </div>
    <?php endif; ?>
    
    <?php if (isset($errorMessage)): ?>
      <div class="message error">
        <i class="fas fa-exclamation-circle"></i> <?= $errorMessage ?>
      </div>
    <?php endif; ?>
    
    <!-- Filters Section -->
    <div class="filters-section">
      <form method="GET" action="browse.php">
        <div class="filters-grid">
          <div class="filter-group">
            <label for="search">Search Books</label>
            <input type="text" id="search" name="search" placeholder="Title, author, or ISBN..." value="<?= htmlspecialchars($search) ?>">
          </div>
          
          <div class="filter-group">
            <label for="category">Category</label>
            <select id="category" name="category">
              <option value="all" <?= $category === 'all' || $category === '' ? 'selected' : '' ?>>All Categories</option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>>
                  <?= htmlspecialchars($cat) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          
          <div class="filter-group">
            <label for="availability">Availability</label>
            <select id="availability" name="availability">
              <option value="all" <?= $availability === 'all' || $availability === '' ? 'selected' : '' ?>>All Books</option>
              <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available Only</option>
              <option value="unavailable" <?= $availability === 'unavailable' ? 'selected' : '' ?>>Unavailable Only</option>
            </select>
          </div>
          
          <div class="filter-group">
            <label for="sort">Sort By</label>
            <select id="sort" name="sort">
              <option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>Title (A-Z)</option>
              <option value="title_desc" <?= $sort === 'title_desc' ? 'selected' : '' ?>>Title (Z-A)</option>
              <option value="author_asc" <?= $sort === 'author_asc' ? 'selected' : '' ?>>Author (A-Z)</option>
              <option value="author_desc" <?= $sort === 'author_desc' ? 'selected' : '' ?>>Author (Z-A)</option>
              <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
              <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
            </select>
          </div>
        </div>
        
        <div class="filter-actions">
          <div class="results-count">
            <?= $totalBooks ?> book<?= $totalBooks != 1 ? 's' : '' ?> found
          </div>
          <div>
            <button type="submit" class="btn btn-primary">
              <i class="fas fa-filter"></i> Apply Filters
            </button>
            <a href="browse.php" class="btn btn-secondary">
              <i class="fas fa-times"></i> Clear
            </a>
          </div>
        </div>
      </form>
    </div>
    
    <!-- Books Grid -->
    <?php if (count($books) > 0): ?>
      <div class="books-grid">
        <?php foreach ($books as $book): 
          $isAvailable = $book['available_copies'] > 0;
          $isBorrowed = isBookBorrowed($pdo, $book['book_id'], $_SESSION['user_id']);
          $hasImage = !empty($book['image_path']) && file_exists($book['image_path']);
        ?>
          <div class="book-card fade-in" onclick="openBookModal(<?= $book['book_id'] ?>)">
            <div class="book-cover">
              <?php if ($hasImage): ?>
                <img src="<?= $book['image_path'] ?>" alt="<?= htmlspecialchars($book['title']) ?>">
              <?php else: ?>
                <div class="book-cover-placeholder">
                  <i class="fas fa-book"></i>
                  <div><?= htmlspecialchars($book['category'] ?? 'Uncategorized') ?></div>
                </div>
              <?php endif; ?>
            </div>
            
            <div class="book-details">
              <h3 class="book-title"><?= htmlspecialchars($book['title']) ?></h3>
              <p class="book-author">by <?= htmlspecialchars($book['author']) ?></p>
              
              <div class="book-meta">
                <div>
                  <span class="availability <?= $isAvailable ? 'available' : 'unavailable' ?>">
                    <?= $isAvailable ? 'Available' : 'Checked Out' ?>
                  </span>
                </div>
                <div>
                  <?= $book['available_copies'] ?> of <?= $book['total_copies'] ?> available
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="empty-state">
        <i class="fas fa-book-open"></i>
        <p>No books found matching your criteria.</p>
        <a href="browse.php" class="btn btn-primary">Clear Filters</a>
      </div>
    <?php endif; ?>
    
    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <?php if ($page > 1): ?>
          <a href="browse.php?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
            <i class="fas fa-chevron-left"></i> Prev
          </a>
        <?php endif; ?>
        
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <?php if ($i == $page): ?>
            <span class="current"><?= $i ?></span>
          <?php else: ?>
            <a href="browse.php?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
          <?php endif; ?>
        <?php endfor; ?>
        
        <?php if ($page < $totalPages): ?>
          <a href="browse.php?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
            Next <i class="fas fa-chevron-right"></i>
          </a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
  
  <!-- Book Detail Modal -->
  <div class="modal-overlay" id="bookModal">
    <div class="modal">
      <div class="modal-close" onclick="closeModal()">
        <i class="fas fa-times"></i>
      </div>
      
      <?php if ($bookDetails): ?>
        <div class="modal-header">
          <h2 class="modal-title"><?= htmlspecialchars($bookDetails['title']) ?></h2>
          <p class="modal-author">by <?= htmlspecialchars($bookDetails['author']) ?></p>
        </div>
        
        <div class="modal-body">
          <div class="modal-book-cover">
            <?php if (!empty($bookDetails['image_path']) && file_exists($bookDetails['image_path'])): ?>
              <img src="<?= $bookDetails['image_path'] ?>" alt="<?= htmlspecialchars($bookDetails['title']) ?>">
            <?php else: ?>
              <div class="book-cover-placeholder">
                <i class="fas fa-book" style="font-size: 48px;"></i>
                <div><?= htmlspecialchars($bookDetails['category'] ?? 'Uncategorized') ?></div>
              </div>
            <?php endif; ?>
          </div>
          
          <div class="modal-book-info">
            <div class="modal-info-item">
              <div class="modal-info-label">ISBN</div>
              <div class="modal-info-value"><?= htmlspecialchars($bookDetails['isbn']) ?></div>
            </div>
            
            <div class="modal-info-item">
              <div class="modal-info-label">Category</div>
              <div class="modal-info-value"><?= htmlspecialchars($bookDetails['category'] ?? 'Not specified') ?></div>
            </div>
            
            <div class="modal-info-item">
              <div class="modal-info-label">Total Copies</div>
              <div class="modal-info-value"><?= $bookDetails['total_copies'] ?></div>
            </div>
            
            <div class="modal-info-item">
              <div class="modal-info-label">Available Copies</div>
              <div class="modal-info-value"><?= $bookDetails['available_copies'] ?></div>
            </div>
            
            <div class="modal-info-item">
              <div class="modal-info-label">Status</div>
              <div class="modal-info-value">
                <span class="availability <?= $bookDetails['available_copies'] > 0 ? 'available' : 'unavailable' ?>">
                  <?= $bookDetails['available_copies'] > 0 ? 'Available' : 'Checked Out' ?>
                </span>
              </div>
            </div>
            
            <div class="modal-info-item">
              <div class="modal-info-label">Date Added</div>
              <div class="modal-info-value"><?= date('M j, Y', strtotime($bookDetails['created_at'])) ?></div>
            </div>
          </div>
          
          <div class="modal-actions">
            <form method="POST" action="browse.php?<?= http_build_query($_GET) ?>">
              <input type="hidden" name="book_id" value="<?= $bookDetails['book_id'] ?>">
              <button type="submit" name="borrow_book" class="btn-borrow" 
                <?= $bookDetails['available_copies'] <= 0 || $bookDetails['is_borrowed'] ? 'disabled' : '' ?>>
                <?php if ($bookDetails['is_borrowed']): ?>
                  <i class="fas fa-check"></i> Already Borrowed
                <?php elseif ($bookDetails['available_copies'] > 0): ?>
                  <i class="fas fa-book"></i> Borrow This Book
                <?php else: ?>
                  <i class="fas fa-times"></i> Not Available
                <?php endif; ?>
              </button>
            </form>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <script>
    // Function to open book modal
    function openBookModal(bookId) {
      window.location.href = 'browse.php?<?= http_build_query($_GET) ?>&book_id=' + bookId;
    }
    
    // Function to close modal
    function closeModal() {
      // Remove the book_id parameter from URL
      const url = new URL(window.location.href);
      url.searchParams.delete('book_id');
      window.history.replaceState({}, '', url);
      
      // Hide modal
      document.getElementById('bookModal').classList.remove('active');
    }
    
    // Show modal if book_id is present in URL
    <?php if (isset($_GET['book_id']) && $bookDetails): ?>
      document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('bookModal').classList.add('active');
      });
    <?php endif; ?>
    
    // Close modal when clicking outside
    document.getElementById('bookModal').addEventListener('click', function(e) {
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
    document.addEventListener('DOMContentLoaded', function() {
      const bookCards = document.querySelectorAll('.book-card');
      bookCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
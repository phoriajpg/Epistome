<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for librarians or admins
if (!isset($_SESSION['user_id']) || 
   ($_SESSION['role'] !== "admin" && $_SESSION['role'] !== "librarian")) {
    header("Location: /Epistome/public/login.php");
    exit();
}

// Fetch user info for librarian - INCLUDING school_id
$user = null;
$possible_id_columns = ['id', 'user_id', 'admin_id', 'uid', 'librarian_id'];

foreach ($possible_id_columns as $column) {
    try {
        $stmt = $pdo->prepare("SELECT username, full_name, email, role, school_id FROM users WHERE $column = ?");
        $stmt->execute([$_SESSION['user_id']]);
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch();
            break;
        }
    } catch (PDOException $e) {
        continue;
    }
}

if (!$user) {
    $user = ['full_name' => 'Librarian', 'username' => 'librarian', 'email' => '', 'role' => 'librarian'];
}

// Check if librarian has a school assigned
if (empty($user['school_id'])) {
    die("Error: No school assigned to your account. Please contact administrator.");
}

// Fetch librarian's school information
$librarian_school = null;
if (isset($user['school_id']) && !empty($user['school_id'])) {
    $queries = [
        "SELECT name as school_name FROM schools WHERE school_id = ?",
        "SELECT name as school_name FROM schools WHERE id = ?",
        "SELECT school_name as school_name FROM schools WHERE school_id = ?",
        "SELECT school_name as school_name FROM schools WHERE id = ?"
    ];
    
    foreach ($queries as $query) {
        try {
            $stmt = $pdo->prepare($query);
            $stmt->execute([$user['school_id']]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result && !empty($result['school_name'])) {
                $librarian_school = $result;
                break;
            }
        } catch (PDOException $e) {
            continue;
        }
    }
    
    if (!$librarian_school) {
        die("Error: School information not found for your account.");
    }
} else {
    die("Error: No school assigned to your account.");
}

// Book management logic
$message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['add_book'])) {
        $title = trim($_POST['title']);
        $author = trim($_POST['author']);
        $isbn = trim($_POST['isbn'] ?? '');
        
        if ($title && $author) {
            try {
                // Automatically assign the librarian's school to the book
                $stmt = $pdo->prepare("INSERT INTO books (title, author, isbn, school_id) VALUES (?, ?, ?, ?)");
                $stmt->execute([$title, $author, $isbn, $user['school_id']]);
                $message = "✅ Book added successfully to " . htmlspecialchars($librarian_school['school_name']) . "!";
            } catch (PDOException $e) {
                $message = "❌ Error adding book: " . $e->getMessage();
            }
        } else {
            $message = "❌ Title and author are required.";
        }
    }
    
    if (isset($_POST['remove_book'])) {
        $bookId = intval($_POST['book_id']);
        try {
            // Only allow removal of books from the librarian's school
            $stmt = $pdo->prepare("DELETE FROM books WHERE id = ? AND school_id = ?");
            $stmt->execute([$bookId, $user['school_id']]);
            if ($stmt->rowCount() > 0) {
                $message = "🗑 Book removed successfully!";
            } else {
                $message = "❌ Book not found or you don't have permission to remove it.";
            }
        } catch (PDOException $e) {
            $message = "❌ Error removing book: " . $e->getMessage();
        }
    }
}

// Get books ONLY from the librarian's school
$books = [];
try {
    $join_attempts = [
        "SELECT b.*, s.name as school_name FROM books b LEFT JOIN schools s ON b.school_id = s.school_id WHERE b.school_id = ?",
        "SELECT b.*, s.name as school_name FROM books b LEFT JOIN schools s ON b.school_id = s.id WHERE b.school_id = ?",
        "SELECT b.*, s.school_name as school_name FROM books b LEFT JOIN schools s ON b.school_id = s.school_id WHERE b.school_id = ?",
        "SELECT b.*, s.school_name as school_name FROM books b LEFT JOIN schools s ON b.school_id = s.id WHERE b.school_id = ?"
    ];
    
    foreach ($join_attempts as $query) {
        try {
            $stmt = $pdo->prepare($query);
            $stmt->execute([$user['school_id']]);
            $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($books)) break;
        } catch (PDOException $e) {
            continue;
        }
    }
    
    // If all join attempts failed, try a simple query without join
    if (empty($books)) {
        try {
            $query = "SELECT * FROM books WHERE school_id = ?";
            $stmt = $pdo->prepare($query);
            $stmt->execute([$user['school_id']]);
            $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Add school_name field manually
            foreach ($books as &$book) {
                $book['school_name'] = $librarian_school['school_name'];
            }
        } catch (PDOException $e) {
            $message = "❌ Error fetching books: " . $e->getMessage();
        }
    }
} catch (PDOException $e) {
    $message = "❌ Error fetching books: " . $e->getMessage();
}

// Get book count for the librarian's school
$book_count = count($books);

// Get total books count across all schools (for admin view if needed)
$total_books_count = 0;
if ($user['role'] === 'admin') {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM books");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total_books_count = $result['total'];
    } catch (PDOException $e) {
        // Ignore error for admin stats
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Books - Epistome</title>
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
    
    /* Stats Grid */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 20px;
      margin-bottom: 25px;
    }
    
    .stat-card {
      background: white;
      border-radius: 12px;
      padding: 20px;
      border: 2px solid #4E6851;
      display: flex;
      align-items: center;
      gap: 15px;
      transition: all 0.3s ease;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    
    .stat-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 8px 20px rgba(0,0,0,0.12);
    }
    
    .stat-icon {
      width: 60px;
      height: 60px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      color: #DCC9A9;
    }
    
    .books .stat-icon {
      background: #4E6851;
    }
    
    .schools .stat-icon {
      background: #B83A2D;
    }
    
    .stat-info h3 {
      font-size: 28px;
      font-weight: 700;
      margin-bottom: 5px;
      color: #4E6851;
      font-family: 'Special Elite', cursive;
    }
    
    .stat-info p {
      color: #4E6851;
      font-size: 14px;
      opacity: 0.9;
    }
    
    /* Buttons */
    .btn {
      padding: 10px 20px;
      border-radius: 8px;
      text-decoration: none;
      font-size: 14px;
      font-weight: 500;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      border: none;
      cursor: pointer;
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
    
    .btn-toggle {
      background: #DCC9A9;
      color: #4E6851;
    }
    
    .btn-toggle:hover {
      background: #c9b895;
      transform: translateY(-2px);
    }
    
    /* Table Styles */
    .book-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 20px;
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    
    .book-table th {
      background: #4E6851;
      color: #DCC9A9;
      padding: 15px;
      text-align: left;
      font-weight: 600;
    }
    
    .book-table td {
      padding: 15px;
      border-bottom: 1px solid rgba(78, 104, 81, 0.2);
    }
    
    .book-table tr:nth-child(even) {
      background: #f8f6f0;
    }
    
    .book-table tr:hover {
      background: #f0ede4;
    }
    
    /* Form Styles */
    .form-group {
      margin-bottom: 15px;
    }
    
    .form-label {
      display: block;
      margin-bottom: 5px;
      font-weight: 600;
      color: #4E6851;
    }
    
    .form-input {
      width: 100%;
      padding: 10px 15px;
      border: 2px solid #DCC9A9;
      border-radius: 8px;
      background: white;
      color: #4E6851;
      font-size: 14px;
    }
    
    .form-input:focus {
      outline: none;
      border-color: #4E6851;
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
    
    .empty-state h3 {
      font-size: 20px;
      margin-bottom: 15px;
      font-weight: 500;
      font-family: 'Special Elite', cursive;
    }
    
    /* Toggle Form */
    .toggle-form {
      display: none;
      margin-top: 20px;
      margin-bottom: 25px;
      padding: 20px;
      background: white;
      border-radius: 12px;
      border: 2px solid #4E6851;
    }
    
    .toggle-form.visible {
      display: block;
    }
    
    /* School Badge */
    .school-badge {
      display: inline-block;
      background: #4E6851;
      color: #DCC9A9;
      padding: 8px 15px;
      border-radius: 20px;
      font-size: 14px;
      font-weight: 600;
      margin-bottom: 15px;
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
      
      .stats-grid {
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
        grid-template-columns: 1fr;
      }
      
      .book-table {
        display: block;
        overflow-x: auto;
      }
      
      .form-grid {
        grid-template-columns: 1fr;
      }
    }
    
    @media (max-width: 480px) {
      .main-content {
        padding: 15px;
      }
      
      .book-table th,
      .book-table td {
        padding: 10px;
        font-size: 14px;
      }
      
      .content-section {
        padding: 20px;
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
        <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
      </div>
      <div class="user-name-display"><?= htmlspecialchars($user['full_name']) ?></div>
      <div class="user-role">Librarian</div>
      <?php if ($librarian_school): ?>
        <div class="user-role"><?= htmlspecialchars($librarian_school['school_name']) ?></div>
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
      <a href="all_books.php" class="action-btn active">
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
        <div class="action-icon">
          <i class="fas fa-sign-out-alt"></i>
        </div>
        <span class="action-text">Logout</span>
      </a>
    </div>
  </div>
  
  <!-- Main Content -->
  <div class="main-content">
    <h1 class="page-title">Manage Books - <?= htmlspecialchars($librarian_school['school_name']) ?></h1>
    
    <?php if ($message): ?>
      <div class="message <?php echo strpos($message, '✅') !== false ? 'success' : 'error'; ?>">
        <i class="fas <?php echo strpos($message, '✅') !== false ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
        <span><?php echo $message; ?></span>
      </div>
    <?php endif; ?>
    
    <!-- School Information -->
    <div class="content-section">
      <div class="school-badge">
        <i class="fas fa-school"></i> Managing books for: <?= htmlspecialchars($librarian_school['school_name']) ?>
      </div>
      
      <div class="section-title">
        <i class="fas fa-book"></i>
        <span>Books in Your School</span>
      </div>
      
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <div>
          <button id="toggleFormBtn" class="btn btn-toggle">
            <i class="fas fa-plus"></i> Add New Book to <?= htmlspecialchars($librarian_school['school_name']) ?>
          </button>
        </div>
      </div>
      
      <!-- Books Table -->
      <table class="book-table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Title</th>
            <th>Author</th>
            <th>ISBN</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($books) > 0): ?>
            <?php foreach ($books as $book): ?>
            <tr>
              <td><?php echo $book['id'] ?? $book['book_id'] ?? 'N/A'; ?></td>
              <td><?php echo htmlspecialchars($book['title']); ?></td>
              <td><?php echo htmlspecialchars($book['author']); ?></td>
              <td><?php echo !empty($book['isbn']) ? htmlspecialchars($book['isbn']) : 'N/A'; ?></td>
              <td>
                <form method="post" style="display: inline;">
                  <input type="hidden" name="book_id" value="<?php echo $book['id'] ?? $book['book_id']; ?>">
                  <button type="submit" name="remove_book" class="btn btn-secondary" onclick="return confirm('Are you sure you want to delete this book?')">
                    <i class="fas fa-trash"></i> Remove
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="5" style="text-align: center; padding: 40px;">
                <div class="empty-state">
                  <i class="fas fa-book"></i>
                  <h3>No Books Found</h3>
                  <p>No books have been added to <?= htmlspecialchars($librarian_school['school_name']) ?> yet.</p>
                  <p style="margin-top: 10px; font-size: 14px; opacity: 0.8;">
                    <i class="fas fa-lightbulb"></i> Click the "Add New Book" button above to get started!
                  </p>
                </div>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    
    <!-- Add Book Form (Initially Hidden) -->
    <div id="addBookForm" class="toggle-form">
      <div class="section-title">
        <i class="fas fa-plus-circle"></i>
        <span>Add New Book to <?= htmlspecialchars($librarian_school['school_name']) ?></span>
      </div>
      
      <p style="margin-bottom: 20px; color: #4E6851; font-style: italic;">
        <i class="fas fa-info-circle"></i> This book will be automatically assigned to <?= htmlspecialchars($librarian_school['school_name']) ?>
      </p>
      
      <form method="post">
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;" class="form-grid">
          <div class="form-group">
            <label class="form-label">Title *</label>
            <input type="text" name="title" class="form-input" required>
          </div>
          
          <div class="form-group">
            <label class="form-label">Author *</label>
            <input type="text" name="author" class="form-input" required>
          </div>
          
          <div class="form-group">
            <label class="form-label">ISBN (Optional)</label>
            <input type="text" name="isbn" class="form-input">
          </div>
          
          <div class="form-group">
            <label class="form-label">School (Auto-assigned)</label>
            <input type="text" class="form-input" value="<?= htmlspecialchars($librarian_school['school_name']) ?>" disabled style="background: #f0f0f0;">
            <input type="hidden" name="school_id" value="<?= $user['school_id'] ?>">
          </div>
        </div>
        
        <div style="display: flex; gap: 15px; margin-top: 20px;">
          <button type="submit" name="add_book" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add Book to <?= htmlspecialchars($librarian_school['school_name']) ?>
          </button>
          <button type="button" id="cancelAddBook" class="btn btn-secondary">
            <i class="fas fa-times"></i> Cancel
          </button>
        </div>
      </form>
    </div>
        
    <!-- Book Statistics -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-chart-bar"></i>
        <span>Book Statistics - <?= htmlspecialchars($librarian_school['school_name']) ?></span>
      </div>
      
      <div class="stats-grid">
        <div class="stat-card books">
          <div class="stat-icon">
            <i class="fas fa-book"></i>
          </div>
          <div class="stat-info">
            <h3><?php echo $book_count; ?></h3>
            <p>Total Books in <?= htmlspecialchars($librarian_school['school_name']) ?></p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const toggleFormBtn = document.getElementById('toggleFormBtn');
      const cancelAddBookBtn = document.getElementById('cancelAddBook');
      const addBookForm = document.getElementById('addBookForm');
      
      // Toggle form visibility
      toggleFormBtn.addEventListener('click', function() {
        addBookForm.classList.toggle('visible');
        
        // Update button text and icon
        if (addBookForm.classList.contains('visible')) {
          toggleFormBtn.innerHTML = '<i class="fas fa-eye-slash"></i> Hide Add Book Form';
          toggleFormBtn.classList.add('btn-secondary');
          toggleFormBtn.classList.remove('btn-toggle');
        } else {
          toggleFormBtn.innerHTML = '<i class="fas fa-plus"></i> Add New Book to <?= htmlspecialchars($librarian_school['school_name']) ?>';
          toggleFormBtn.classList.remove('btn-secondary');
          toggleFormBtn.classList.add('btn-toggle');
        }
      });
      
      // Cancel button handler
      cancelAddBookBtn.addEventListener('click', function() {
        addBookForm.classList.remove('visible');
        toggleFormBtn.innerHTML = '<i class="fas fa-plus"></i> Add New Book to <?= htmlspecialchars($librarian_school['school_name']) ?>';
        toggleFormBtn.classList.remove('btn-secondary');
        toggleFormBtn.classList.add('btn-toggle');
      });
      
      // If there was an error with form submission, keep the form visible
      <?php if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_book'])): ?>
        addBookForm.classList.add('visible');
        toggleFormBtn.innerHTML = '<i class="fas fa-eye-slash"></i> Hide Add Book Form';
        toggleFormBtn.classList.add('btn-secondary');
        toggleFormBtn.classList.remove('btn-toggle');
      <?php endif; ?>
    });
  </script>
</body>
</html>
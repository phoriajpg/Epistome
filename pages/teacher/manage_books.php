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
$book_id = $title = $author = $isbn = $category = $total_copies = $available_copies = $school_id = "";
$message = "";
$books = [];

// Check if user is logged in and has librarian role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'member') {
    header("Location: /Epistome/public/login.php");
    exit();
}

// Get the school_id of the logged-in librarian
$school_id = $_SESSION['school_id'];

// Fetch all books for the librarian's school
try {
    $stmt = $pdo->prepare("SELECT * FROM books WHERE school_id = ? ORDER BY created_at DESC");
    $stmt->execute([$school_id]);
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $message = "❌ Error fetching books: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['delete_book'])) {
        // Delete book
        $book_id = (int)($_POST['book_id'] ?? 0);
        
        if ($book_id > 0) {
            try {
                // First, get the image path to delete the file
                $stmt = $pdo->prepare("SELECT image_path FROM books WHERE book_id = ? AND school_id = ?");
                $stmt->execute([$book_id, $school_id]);
                $book = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($book && !empty($book['image_path']) && file_exists($book['image_path'])) {
                    unlink($book['image_path']);
                }
                
                // Then delete the book from the database
                $stmt = $pdo->prepare("DELETE FROM books WHERE book_id = ? AND school_id = ?");
                if ($stmt->execute([$book_id, $school_id])) {
                    $message = "✅ Book deleted successfully!";
                    // Refresh book list
                    $stmt = $pdo->prepare("SELECT * FROM books WHERE school_id = ? ORDER BY created_at DESC");
                    $stmt->execute([$school_id]);
                    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $message = "❌ Failed to delete book.";
                }
            } catch (PDOException $e) {
                $message = "❌ Database error: " . $e->getMessage();
            }
        }
    }
}

// Fetch categories for dropdown
$categories = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT category FROM books WHERE category IS NOT NULL AND category != '' ORDER BY category");
    $categories = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // If no categories exist yet, we'll handle it gracefully
    $categories = [];
}

// Add some default categories if none exist
if (empty($categories)) {
    $categories = ['Fiction', 'Non-Fiction', 'Science', 'Mathematics', 'History', 'Biography', 'Technology', 'Art', 'Literature'];
}

// Fetch user info for sidebar
$userStmt = $pdo->prepare("SELECT full_name, school_id FROM users WHERE user_id = ?");
$userStmt->execute([$_SESSION['user_id']]);
$user = $userStmt->fetch();

// Get school info
$school = null;
if (!empty($user['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$user['school_id']]);
    $school = $schoolStmt->fetch();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Books - Epistome</title>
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
        
        /* Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #4E6851;
            font-size: 14px;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #4E6851;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            transition: border-color 0.3s ease;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #B83A2D;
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
        
        .btn-delete {
            background: #B83A2D;
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 13px;
            transition: all 0.3s ease;
        }
        
        .btn-delete:hover {
            background: #9b3025;
            transform: translateY(-2px);
        }
        
        /* Books Grid */
        .books-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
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
        
        .book-image {
            height: 200px;
            background: #4E6851;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #DCC9A9;
            position: relative;
            overflow: hidden;
        }
        
        .book-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .book-image-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px;
        }
        
        .book-image-placeholder i {
            font-size: 42px;
            margin-bottom: 15px;
            color: #DCC9A9;
        }
        
        .book-image-placeholder div {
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
        
        .book-meta {
            display: flex;
            justify-content: space-between;
            color: #4E6851;
            font-size: 14px;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .book-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 15px;
        }
        
        /* Search and Filter Section */
        .search-section {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .search-input {
            flex: 1;
            min-width: 250px;
            padding: 12px 15px;
            border: 2px solid #4E6851;
            border-radius: 8px;
            font-size: 14px;
            background: white;
        }
        
        .filter-select {
            padding: 12px 15px;
            border: 2px solid #4E6851;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            min-width: 180px;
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
            
            .books-grid {
                grid-template-columns: 1fr;
            }
            
            .search-section {
                flex-direction: column;
            }
            
            .search-input, .filter-select {
                width: 100%;
            }
        }
        
        @media (max-width: 600px) {
            .main-content {
                padding: 15px;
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
                <?= isset($user['full_name']) ? strtoupper(substr($user['full_name'], 0, 1)) : 'U' ?>
            </div>
            <div class="user-name-display"><?= isset($user['full_name']) ? htmlspecialchars($user['full_name']) : 'Unknown User' ?></div>
            <div class="user-role">Teacher</div>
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
            
            <a href="manage_books.php" class="action-btn active">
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
        <h1 class="page-title">View Books</h1>
        
        <?php if ($message): ?>
            <div class="message <?= strpos($message, '❌') !== false ? 'error' : 'success' ?>">
                <i class="fas <?= strpos($message, '❌') !== false ? 'fa-exclamation-circle' : 'fa-check-circle' ?>"></i>
                <span><?= $message ?></span>
            </div>
        <?php endif; ?>
        
        <!-- Books List -->
        <div class="content-section">
            <div class="section-title">
                <i class="fas fa-book"></i>
                <span>Books in Your Library</span>
            </div>
            
            <!-- Search and Filter Section -->
            <div class="search-section">
                <input type="text" class="search-input" id="searchInput" placeholder="Search by title, author, or ISBN...">
                <select class="filter-select" id="categoryFilter">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat ?>"><?= $cat ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <?php if (empty($books)): ?>
                <div class="empty-state">
                    <i class="fas fa-book-open"></i>
                    <p>No books found in your library.</p>
                </div>
            <?php else: ?>
                <div class="books-grid" id="booksContainer">
                    <?php foreach ($books as $book): ?>
                        <div class="book-card fade-in" data-category="<?= htmlspecialchars($book['category']) ?>">
                            <div class="book-image">
                                <?php if (!empty($book['image_path'])): ?>
                                    <img src="<?= $book['image_path'] ?>" alt="<?= htmlspecialchars($book['title']) ?>">
                                <?php else: ?>
                                    <div class="book-image-placeholder">
                                        <i class="fas fa-book"></i>
                                        <div>No image available</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="book-details">
                                <h3 class="book-title"><?= htmlspecialchars($book['title']) ?></h3>
                                <p class="book-author">by <?= htmlspecialchars($book['author']) ?></p>
                                
                                <div class="book-meta">
                                    <span>ISBN: <?= htmlspecialchars($book['isbn']) ?></span>
                                    <span><?= htmlspecialchars($book['category']) ?></span>
                                </div>
                                
                                <div class="book-meta">
                                    <span>Total: <?= $book['total_copies'] ?></span>
                                    <span>Available: <?= $book['available_copies'] ?></span>
                                </div>
                                
                                <div class="book-actions">
                                    <form method="post" onsubmit="return confirm('Are you sure you want to delete this book?');">
                                        <input type="hidden" name="book_id" value="<?= $book['book_id'] ?>">
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Search and filter functionality
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchInput');
            const categoryFilter = document.getElementById('categoryFilter');
            const bookCards = document.querySelectorAll('.book-card');
            
            // Add subtle animations to elements
            bookCards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
                card.classList.add('fade-in');
            });
            
            function filterBooks() {
                const searchTerm = searchInput.value.toLowerCase();
                const selectedCategory = categoryFilter.value;
                
                bookCards.forEach(card => {
                    const title = card.querySelector('.book-title').textContent.toLowerCase();
                    const author = card.querySelector('.book-author').textContent.toLowerCase();
                    const isbn = card.querySelector('.book-meta span:first-child').textContent.toLowerCase();
                    const category = card.dataset.category;
                    
                    const matchesSearch = title.includes(searchTerm) || 
                                         author.includes(searchTerm) || 
                                         isbn.includes(searchTerm);
                    
                    const matchesCategory = selectedCategory === '' || category === selectedCategory;
                    
                    if (matchesSearch && matchesCategory) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                });
            }
            
            searchInput.addEventListener('input', filterBooks);
            categoryFilter.addEventListener('change', filterBooks);
        });
    </script>
</body>
</html>
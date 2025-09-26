<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for teachers
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== "member" || $_SESSION['member_type'] !== "teacher") {
    header("Location: ../../login.php");
    exit();
}

// Fetch teacher info
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

// Get school info
$school = null;
if (!empty($teacher['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$teacher['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? 'all';
$sort = $_GET['sort'] ?? 'name_asc';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15; // Students per page
$offset = ($page - 1) * $limit;

// Build query for students
$query = "SELECT * FROM users WHERE role = 'member' AND member_type = 'student' AND school_id = :school_id";
$params = [':school_id' => $teacher['school_id']];

// Add search condition
if (!empty($search)) {
    $query .= " AND (full_name LIKE :search OR username LIKE :search OR email LIKE :search)";
    $params[':search'] = "%$search%";
}

// Add status filter
if ($status === 'active') {
    $query .= " AND status = 'active'";
} elseif ($status === 'inactive') {
    $query .= " AND status = 'inactive'";
}

// Add sorting
switch ($sort) {
    case 'name_asc':
        $query .= " ORDER BY full_name ASC";
        break;
    case 'name_desc':
        $query .= " ORDER BY full_name DESC";
        break;
    case 'recent':
        $query .= " ORDER BY created_at DESC";
        break;
    case 'oldest':
        $query .= " ORDER BY created_at ASC";
        break;
    default:
        $query .= " ORDER BY full_name ASC";
}

// Get total count for pagination
$countQuery = "SELECT COUNT(*) as total FROM ($query) as count_table";
$countStmt = $pdo->prepare($countQuery);
foreach ($params as $key => $value) {
    $countStmt->bindValue($key, $value);
}
$countStmt->execute();
$totalStudents = $countStmt->fetch()['total'];
$totalPages = ceil($totalStudents / $limit);

// Add pagination to query
$query .= " LIMIT :limit OFFSET :offset";
$params[':limit'] = $limit;
$params[':offset'] = $offset;

// Fetch students
$stmt = $pdo->prepare($query);
foreach ($params as $key => $value) {
    if ($key === ':limit' || $key === ':offset') {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($key, $value);
    }
}
$stmt->execute();
$students = $stmt->fetchAll();

// Get student statistics
$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_students,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_students,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_students,
        AVG((SELECT COUNT(*) FROM borrow_records br WHERE br.user_id = users.user_id)) as avg_books_borrowed
    FROM users 
    WHERE role = 'member' AND member_type = 'student' AND school_id = ?
");
$statsStmt->execute([$teacher['school_id']]);
$stats = $statsStmt->fetch();

// Get top readers
$topReadersStmt = $pdo->prepare("
    SELECT u.user_id, u.full_name, u.username, COUNT(br.borrow_id) as books_borrowed
    FROM users u
    LEFT JOIN borrow_records br ON u.user_id = br.user_id
    WHERE u.role = 'member' AND u.member_type = 'student' AND u.school_id = ?
    GROUP BY u.user_id
    ORDER BY books_borrowed DESC
    LIMIT 5
");
$topReadersStmt->execute([$teacher['school_id']]);
$topReaders = $topReadersStmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Students - Epistome</title>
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
  
  .inactive-students .stat-icon {
    background: #B83A2D;
  }
  
  .avg-books .stat-icon {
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
  
  .filter-group select, .filter-group input {
    padding: 10px 12px;
    border: 2px solid #4E6851;
    border-radius: 8px;
    background: white;
    font-size: 14px;
  }
  
  .btn {
    padding: 10px 16px;
    border: none;
    border-radius: 8px;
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
  
  .btn-secondary {
    background: #B83A2D;
    color: white;
  }
  
  .btn-secondary:hover {
    background: #9b3025;
    transform: translateY(-2px);
  }
  
  /* Students Table */
  .students-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
  }
  
  .students-table th,
  .students-table td {
    padding: 15px;
    text-align: left;
    border-bottom: 1px solid #e1e4e8;
  }
  
  .students-table th {
    background: #4E6851;
    color: #DCC9A9;
    font-weight: 600;
    position: sticky;
    top: 0;
  }
  
  .students-table tr:hover {
    background-color: rgba(78, 104, 81, 0.05);
  }
  
  .student-info {
    display: flex;
    align-items: center;
    gap: 15px;
  }
  
  .student-avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-weight: bold;
    font-size: 18px;
    flex-shrink: 0;
  }
  
  .student-details {
    flex: 1;
  }
  
  .student-name {
    font-weight: 600;
    color: #4E6851;
    margin-bottom: 4px;
  }
  
  .student-username {
    font-size: 14px;
    color: #4E6851;
    opacity: 0.8;
  }
  
  .status-badge {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
  }
  
  .status-active {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  .status-inactive {
    background: #ffebee;
    color: #c62828;
  }
  
  /* Pagination */
  .pagination {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 25px;
  }
  
  .pagination a, .pagination span {
    padding: 10px 16px;
    border: 2px solid #4E6851;
    border-radius: 8px;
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
  
  /* Top Readers */
  .top-readers {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 20px;
  }
  
  .reader-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    border: 1px solid #e1e4e8;
    display: flex;
    align-items: center;
    gap: 15px;
  }
  
  .reader-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: #4E6851;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #DCC9A9;
    font-weight: bold;
    font-size: 20px;
    flex-shrink: 0;
  }
  
  .reader-details {
    flex: 1;
  }
  
  .reader-name {
    font-weight: 600;
    color: #4E6851;
    margin-bottom: 4px;
  }
  
  .reader-books {
    font-size: 14px;
    color: #4E6851;
    opacity: 0.8;
  }
  
  .reader-rank {
    background: #4E6851;
    color: #DCC9A9;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 14px;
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
    
    .top-readers {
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
    
    .filters-container {
      flex-direction: column;
      align-items: flex-start;
    }
    
    .students-table {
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
    
    .student-info {
      flex-direction: column;
      align-items: flex-start;
      gap: 8px;
    }
    
    .student-avatar {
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
        <?= strtoupper(substr($teacher['full_name'], 0, 1)) ?>
      </div>
      <div class="user-name-display"><?= htmlspecialchars($teacher['full_name']) ?></div>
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
      
      <a href="manage_books.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-book"></i>
        </div>
        <span class="action-text">Manage Books</span>
      </a>
      
      <a href="students.php" class="action-btn active">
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
    <h1 class="page-title">Manage Students</h1>

    <!-- Students List -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-user-graduate"></i>
        <span>Student Accounts</span>
      </div>
      
      <!-- Filters -->
      <form method="GET" action="students.php">
        <div class="filters-container">
          <div class="filter-group">
            <label for="search">Search:</label>
            <input type="text" id="search" name="search" placeholder="Name, username, or email" value="<?= htmlspecialchars($search) ?>">
          </div>
          
          <div class="filter-group">
            <label for="status">Status:</label>
            <select id="status" name="status">
              <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Students</option>
              <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active Only</option>
              <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
            </select>
          </div>
          
          <div class="filter-group">
            <label for="sort">Sort By:</label>
            <select id="sort" name="sort">
              <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name (A-Z)</option>
              <option value="name_desc" <?= $sort === 'name_desc' ? 'selected' : '' ?>>Name (Z-A)</option>
              <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Recently Added</option>
              <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest Added</option>
            </select>
          </div>
          
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-filter"></i> Apply Filters
          </button>
          
          <a href="students.php" class="btn btn-secondary">
            <i class="fas fa-times"></i> Clear
          </a>
        </div>
      </form>
      
      <!-- Students Table -->
      <?php if (count($students) > 0): ?>
        <div class="table-responsive">
          <table class="students-table">
            <thead>
              <tr>
                <th>Student</th>
                <th>Email</th>
                <th>Status</th>
                <th>Joined Date</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($students as $student): ?>
                <tr class="fade-in">
                  <td>
                    <div class="student-info">
                      <div class="student-avatar">
                        <?= strtoupper(substr($student['full_name'], 0, 1)) ?>
                      </div>
                      <div class="student-details">
                        <div class="student-name"><?= htmlspecialchars($student['full_name']) ?></div>
                        <div class="student-username">@<?= htmlspecialchars($student['username']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td><?= htmlspecialchars($student['email']) ?></td>
                  <td>
                    <span class="status-badge status-<?= $student['status'] ?>">
                      <?= ucfirst($student['status']) ?>
                    </span>
                  </td>
                  <td><?= date('M j, Y', strtotime($student['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
          <div class="pagination">
            <?php if ($page > 1): ?>
              <a href="students.php?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                <i class="fas fa-chevron-left"></i> Prev
              </a>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
              <?php if ($i == $page): ?>
                <span class="current"><?= $i ?></span>
              <?php else: ?>
                <a href="students.php?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
              <?php endif; ?>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
              <a href="students.php?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                Next <i class="fas fa-chevron-right"></i>
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-user-graduate"></i>
          <p>No students found.</p>
          <p>Try adjusting your search or filters.</p>
        </div>
      <?php endif; ?>
    </div>
    
    <!-- Top Readers -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-trophy"></i>
        <span>Top Readers</span>
      </div>
      
      <?php if (count($topReaders) > 0): ?>
        <div class="top-readers">
          <?php foreach ($topReaders as $index => $reader): ?>
            <div class="reader-card fade-in">
              <div class="reader-avatar">
                <?= strtoupper(substr($reader['full_name'], 0, 1)) ?>
              </div>
              <div class="reader-details">
                <div class="reader-name"><?= htmlspecialchars($reader['full_name']) ?></div>
                <div class="reader-books"><?= $reader['books_borrowed'] ?> books borrowed</div>
              </div>
              <div class="reader-rank">#<?= $index + 1 ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-book-open"></i>
          <p>No reading data available yet.</p>
        </div>
      <?php endif; ?>
    </div>

        <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-users"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['total_students'] ?? 0 ?></h3>
          <p>Total Students</p>
        </div>
      </div>
      
      <div class="stat-card">
        <div class="stat-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['active_students'] ?? 0 ?></h3>
          <p>Active Students</p>
        </div>
      </div>
      
      <div class="stat-card inactive-students">
        <div class="stat-icon">
          <i class="fas fa-user-times"></i>
        </div>
        <div class="stat-info">
          <h3><?= $stats['inactive_students'] ?? 0 ?></h3>
          <p>Inactive Students</p>
        </div>
      </div>
      
      <div class="stat-card avg-books">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?= round($stats['avg_books_borrowed'] ?? 0) ?></h3>
          <p>Avg. Books per Student</p>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Add subtle animations to elements
    document.addEventListener('DOMContentLoaded', function() {
      const statCards = document.querySelectorAll('.stat-card');
      const tableRows = document.querySelectorAll('.students-table tbody tr');
      const readerCards = document.querySelectorAll('.reader-card');
      
      statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
      
      tableRows.forEach((row, index) => {
        row.style.animationDelay = `${index * 0.05}s`;
        row.classList.add('fade-in');
      });
      
      readerCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
        card.classList.add('fade-in');
      });
    });
  </script>
</body>
</html>
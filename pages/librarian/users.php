<?php
session_start();
require_once "../../config/db.php";

// Protect page - only for librarians or admins
if (!isset($_SESSION['user_id']) || 
   ($_SESSION['role'] !== "admin" && $_SESSION['role'] !== "librarian")) {
    header("Location: /Epistome/public/login.php");
    exit();
}

// Fetch librarian info - RENAMED VARIABLE to avoid conflict
$stmt = $pdo->prepare("SELECT user_id, username, full_name, email, school_id, role FROM users WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch(); // Changed from $user to $current_user

// FIX: Check the current_user variable instead of admin
if (!$current_user || ($current_user['role'] !== 'admin' && $current_user['role'] !== 'librarian')) {
    die("❌ Access denied. Admin or librarian role required.");
}

// Get school info
$school = null;
if (!empty($current_user['school_id'])) {
    $schoolStmt = $pdo->prepare("SELECT school_name FROM schools WHERE school_id = ?");
    $schoolStmt->execute([$current_user['school_id']]);
    $school = $schoolStmt->fetch();
}

// Get filter parameters
$roleFilter   = $_GET['role']   ?? '';
$statusFilter = $_GET['status'] ?? '';
$search       = $_GET['search'] ?? '';

// Build base query to get users only from the user's school
$query = "
    SELECT 
        u.*, 
        s.school_name,
        (SELECT COUNT(*) FROM borrow_records br WHERE br.user_id = u.user_id AND br.return_date IS NULL) as active_borrowings,
        (SELECT COUNT(*) FROM borrow_records br WHERE br.user_id = u.user_id) as total_borrowings
    FROM users u 
    LEFT JOIN schools s ON u.school_id = s.school_id
    WHERE u.school_id = :school_id
";

$params = [':school_id' => $current_user['school_id']]; // Updated to use $current_user

// Apply filters
if (!empty($roleFilter) && $roleFilter !== 'all') {
    $query .= " AND u.member_type = :role";
    $params[':role'] = $roleFilter;
}

if (!empty($statusFilter) && $statusFilter !== 'all') {
    if ($statusFilter === 'active') {
        $query .= " AND u.is_active = 1";
    } elseif ($statusFilter === 'inactive') {
        $query .= " AND u.is_active = 0";
    }
}

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE :search OR u.username LIKE :search OR u.email LIKE :search)";
    $params[':search'] = "%$search%";
}

$query .= " ORDER BY u.full_name ASC";

// Get users
$usersStmt = $pdo->prepare($query);
$usersStmt->execute($params);
$users = $usersStmt->fetchAll();

// Count users by role
$studentCount   = 0;
$teacherCount   = 0;
$librarianCount = 0;
$activeCount    = 0;

foreach ($users as $user) {
    if ($user['member_type'] === 'student') {
        $studentCount++;
    } elseif ($user['member_type'] === 'teacher') {
        $teacherCount++;
    } elseif ($user['member_type'] === 'librarian') {
        $librarianCount++;
    }

    if (!empty($user['is_active']) && $user['is_active'] == 1) {
        $activeCount++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>School Users - <?= htmlspecialchars($school['school_name'] ?? 'Unknown School') ?> - Epistome</title>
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
  
  .students .stat-icon {
    background: #2e7d32;
  }
  
  .teachers .stat-icon {
    background: #1565c0;
  }
  
  .librarians .stat-icon {
    background: #7b1fa2;
  }
  
  .active-users .stat-icon {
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
  
  /* Users Table */
  .users-table {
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
  
  .users-table th,
  .users-table td {
    padding: 16px;
    text-align: left;
    border-bottom: 1px solid #e1e4e8;
  }
  
  .users-table th {
    background: #4E6851;
    color: #DCC9A9;
    font-weight: 600;
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  
  .users-table tr:nth-child(even) {
    background: #f0ede4;
  }
  
  .users-table tr:hover {
    background: #e8e4d9;
  }
  
  .users-table tr:last-child td {
    border-bottom: none;
  }
  
  /* User Info Styles */
  .user-info {
    display: flex;
    align-items: center;
    gap: 12px;
  }
  
  .user-details {
    display: flex;
    flex-direction: column;
  }
  
  .user-name {
    color: #4E6851;
    font-weight: 600;
    font-size: 16px;
    margin-bottom: 2px;
  }
  
  /* Role Badges */
  .role-badge {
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
  
  .role-student {
    background: #e8f5e9;
    color: #2e7d32;
  }
  
  .role-teacher {
    background: #e3f2fd;
    color: #1565c0;
  }
  
  .role-librarian {
    background: #f3e5f5;
    color: #7b1fa2;
  }
  
  /* Borrowing Count */
  .borrowing-count {
    font-weight: 700;
    color: #4E6851;
    text-align: center;
    padding: 6px 12px;
    border-radius: 15px;
    background: #f0ede4;
    display: inline-block;
    min-width: 30px;
  }
  
  .borrowing-count.has-borrowings {
    background: #e3f2fd;
    color: #1565c0;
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
    
    .user-info {
      flex-direction: column;
      align-items: flex-start;
      gap: 6px;
    }
    
    .role-badge {
      font-size: 11px;
      padding: 4px 8px;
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
        <?= isset($current_user['full_name']) ? strtoupper(substr($current_user['full_name'], 0, 1)) : 'U' ?>
      </div>
      <div class="user-name-display"><?= isset($current_user['full_name']) ? htmlspecialchars($current_user['full_name']) : 'Unknown User' ?></div>
      <div class="user-role"><?= isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : 'Unknown' ?></div>
      <?php if (isset($school) && $school): ?>
        <div class="user-role"><?= htmlspecialchars($school['school_name']) ?></div>
      <?php endif; ?>
    </div>

    <div class="action-grid">
      <a href="dashboard.php" class="action-btn">
        <div class="action-icon"><i class="fas fa-home"></i></div>
        <span class="action-text">Dashboard</span>
      </a>
      <a href="users.php" class="action-btn active">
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
  
  <!-- Main Content -->
  <div class="main-content">
    <div class="dashboard-header">
      <div>
        <h1>School Users - <?= htmlspecialchars($school['school_name'] ?? 'Unknown School') ?></h1>
        <p>Manage and view all users in your school</p>
      </div>
      <div class="time-display">
        <i class="fas fa-clock"></i> <?= date('h:i A') ?>
      </div>
      </div>
    
    <!-- Combined Filter and User List Section -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-users"></i>
        Manage Users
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
            placeholder="Name, username, or email..."
            value="<?= isset($search) ? htmlspecialchars($search) : '' ?>"
          >
        </div>
        
        <div class="form-group">
          <label class="form-label" for="role">Role</label>
          <select id="role" name="role" class="form-select">
            <option value="all" <?= (isset($roleFilter) && ($roleFilter === 'all' || $roleFilter === '')) ? 'selected' : '' ?>>All Roles</option>
            <option value="student" <?= (isset($roleFilter) && $roleFilter === 'student') ? 'selected' : '' ?>>Student</option>
            <option value="teacher" <?= (isset($roleFilter) && $roleFilter === 'teacher') ? 'selected' : '' ?>>Teacher</option>
            <option value="librarian" <?= (isset($roleFilter) && $roleFilter === 'librarian') ? 'selected' : '' ?>>Librarian</option>
          </select>
        </div>
        
        <div class="form-group">
          <label class="form-label" for="status">Status</label>
          <select id="status" name="status" class="form-select">
            <option value="all" <?= (isset($statusFilter) && ($statusFilter === 'all' || $statusFilter === '')) ? 'selected' : '' ?>>All Statuses</option>
            <option value="active" <?= (isset($statusFilter) && $statusFilter === 'active') ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= (isset($statusFilter) && $statusFilter === 'inactive') ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
        
        <div class="filter-buttons">
          <button type="submit" class="btn btn-primary">
            <i class="fas fa-search"></i> Apply Filters
          </button>
          <a href="users.php" class="btn btn-secondary">
            <i class="fas fa-times"></i> Clear Filters
          </a>
        </div>
      </form>
      
      <!-- Users Table -->
      <?php if (isset($users) && count($users) > 0): ?>
        <div class="table-container">
          <table class="users-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Active Borrowings</th>
                <th>Total Borrowings</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $user): ?>
                <tr class="fade-in">
                  <td>
                    <div class="user-info">
                      <div class="user-details">
                        <div class="user-name"><?= htmlspecialchars($user['full_name']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td><?= htmlspecialchars($user['username']) ?></td>
                  <td><?= htmlspecialchars($user['email']) ?></td>
                  <td>
                    <?php if ($user['member_type'] === 'student'): ?>
                      <span class="role-badge role-student">
                        <i class="fas fa-graduation-cap"></i> Student
                      </span>
                    <?php elseif ($user['member_type'] === 'teacher'): ?>
                      <span class="role-badge role-teacher">
                        <i class="fas fa-chalkboard-teacher"></i> Teacher
                      </span>
                    <?php else: ?>
                      <span class="role-badge role-librarian">
                        <i class="fas fa-book-reader"></i> Librarian
                      </span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="borrowing-count <?= isset($user['active_borrowings']) && $user['active_borrowings'] > 0 ? 'has-borrowings' : '' ?>">
                      <?= isset($user['active_borrowings']) ? $user['active_borrowings'] : 0 ?>
                    </div>
                  </td>
                  <td>
                    <div class="borrowing-count">
                      <?= isset($user['total_borrowings']) ? $user['total_borrowings'] : 0 ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-users"></i>
          <p>No users found in your school.</p>
          <?php if (!empty($search) || !empty($roleFilter) || !empty($statusFilter)): ?>
            <p>Try adjusting your search filters.</p>
            <a href="users.php" class="btn btn-primary">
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
          <i class="fas fa-users"></i>
        </div>
        <div class="stat-info">
          <h3><?= isset($users) ? count($users) : 0 ?></h3>
          <p>Total Users</p>
        </div>
      </div>
      
      <div class="stat-card students">
        <div class="stat-icon">
          <i class="fas fa-graduation-cap"></i>
        </div>
        <div class="stat-info">
          <h3><?= isset($studentCount) ? $studentCount : 0 ?></h3>
          <p>Students</p>
        </div>
      </div>
      
      <div class="stat-card teachers">
        <div class="stat-icon">
          <i class="fas fa-chalkboard-teacher"></i>
        </div>
        <div class="stat-info">
          <h3><?= isset($teacherCount) ? $teacherCount : 0 ?></h3>
          <p>Teachers</p>
        </div>
      </div>
      
      <div class="stat-card active-users">
        <div class="stat-icon">
          <i class="fas fa-user-check"></i>
        </div>
        <div class="stat-info">
          <h3><?= isset($activeCount) ? $activeCount : 0 ?></h3>
          <p>Active Users</p>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Add some interactive features
    document.addEventListener('DOMContentLoaded', function() {
      // Add animation to table rows
      const tableRows = document.querySelectorAll('.users-table tbody tr');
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
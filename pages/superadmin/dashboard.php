<?php
session_start();
require_once "../../config/db.php";

// Protect page
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != "superadmin") {
    header("Location: ../../login.php");
    exit();
}

// Fetch super admin info
$admin = null;
$possible_id_columns = ['id', 'user_id', 'admin_id', 'uid'];

foreach ($possible_id_columns as $column) {
    try {
        $stmt = $pdo->prepare("SELECT username, full_name, email FROM users WHERE $column = ?");
        $stmt->execute([$_SESSION['user_id']]);
        if ($stmt->rowCount() > 0) {
            $admin = $stmt->fetch();
            break;
        }
    } catch (PDOException $e) {
        continue;
    }
}

if (!$admin) {
    $admin = ['full_name' => 'Super Admin', 'username' => 'admin', 'email' => ''];
}

// Get statistics with error handling
function safeQuery($pdo, $query, $default = 0) {
    try {
        $result = $pdo->query($query);
        return $result->fetch()['count'] ?? $default;
    } catch (PDOException $e) {
        return $default;
    }
}

// Check what tables exist
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

// Get counts based on available tables
$total_schools = in_array('schools', $tables) ? safeQuery($pdo, "SELECT COUNT(*) as count FROM schools") : 0;
$total_users = in_array('users', $tables) ? safeQuery($pdo, "SELECT COUNT(*) as count FROM users WHERE role != 'superadmin'") : 0;
$total_books = in_array('books', $tables) ? safeQuery($pdo, "SELECT COUNT(*) as count FROM books") : 0;

// Get active borrows count if table exists
$total_borrowed = in_array('borrow_records', $tables) ? 
    safeQuery($pdo, "SELECT COUNT(*) as count FROM borrow_records WHERE return_date IS NULL") : 0;

// Get pending librarians count
$pending_librarians = in_array('users', $tables) ? 
    safeQuery($pdo, "SELECT COUNT(*) as count FROM users WHERE role = 'admin' AND status = 'pending'") : 0;

// Get recently added schools with database statistics
$recent_schools = [];
if (in_array('schools', $tables)) {
    try {
        // Try different possible column names
        $possible_queries = [
            "SELECT school_id, name, admin_name, created_at FROM schools ORDER BY created_at DESC LIMIT 3",
            "SELECT id as school_id, name, admin, created_at FROM schools ORDER BY created_at DESC LIMIT 3",
            "SELECT school_id, name, created_at FROM schools ORDER BY created_at DESC LIMIT 3"
        ];
        
        foreach ($possible_queries as $query) {
            try {
                $stmt = $pdo->query($query);
                $schools_data = $stmt->fetchAll();
                if (!empty($schools_data)) {
                    // Get database statistics for each school
                    foreach ($schools_data as $school) {
                        $school_id = $school['school_id'] ?? $school['id'] ?? null;
                        
                        if ($school_id) {
                            // Get user count for this school
                            $user_count = safeQuery($pdo, 
                                "SELECT COUNT(*) as count FROM users WHERE school_id = $school_id AND role != 'superadmin'"
                            );
                            
                            // Get book count for this school
                            $book_count = safeQuery($pdo, 
                                "SELECT COUNT(*) as count FROM books WHERE school_id = $school_id"
                            );
                            
                            // Get active borrows for this school
                            $borrow_count = 0;
                            if (in_array('borrow_records', $tables)) {
                                $borrow_count = safeQuery($pdo, 
                                    "SELECT COUNT(*) as count FROM borrow_records br 
                                     JOIN users u ON br.user_id = u.user_id 
                                     WHERE u.school_id = $school_id AND br.return_date IS NULL"
                                );
                            }
                            
                            $recent_schools[] = [
                                'school_id' => $school_id,
                                'name' => $school['name'],
                                'admin_name' => $school['admin_name'] ?? $school['admin'] ?? 'Not assigned',
                                'created_at' => $school['created_at'],
                                'user_count' => $user_count,
                                'book_count' => $book_count,
                                'borrow_count' => $borrow_count
                            ];
                        } else {
                            // Fallback if school_id not found
                            $recent_schools[] = [
                                'school_id' => null,
                                'name' => $school['name'],
                                'admin_name' => $school['admin_name'] ?? $school['admin'] ?? 'Not assigned',
                                'created_at' => $school['created_at'],
                                'user_count' => 0,
                                'book_count' => 0,
                                'borrow_count' => 0
                            ];
                        }
                    }
                    break;
                }
            } catch (PDOException $e) {
                continue;
            }
        }
    } catch (PDOException $e) {
        $recent_schools = [];
    }
}

// Get recent activity
$recent_activity = [];
try {
    // Get recent user registrations
    $stmt = $pdo->query("
        SELECT 'user_registered' as type, username, full_name, created_at 
        FROM users 
        WHERE role != 'superadmin' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $user_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get recent book additions if table exists
    $book_activity = [];
    if (in_array('books', $tables)) {
        $stmt = $pdo->query("
            SELECT 'book_added' as type, title, author, created_at 
            FROM books 
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $book_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Combine and sort activities
    $recent_activity = array_merge($user_activity, $book_activity);
    usort($recent_activity, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    // Limit to 5 most recent activities
    $recent_activity = array_slice($recent_activity, 0, 5);
    
} catch (PDOException $e) {
    $recent_activity = [];
}

// Function to convert datetime to time ago format
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Super Admin Dashboard - Epistome</title>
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
    
    .schools .stat-icon {
      background: #4E6851;
    }
    
    .users .stat-icon {
      background: #B83A2D;
    }
    
    .books .stat-icon {
      background: #4E6851;
    }
    
    .borrowed .stat-icon {
      background: #B83A2D;
    }
    
    .pending .stat-icon {
      background: #E67E22;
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
    
    /* Quick Actions */
    .quick-actions {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: 15px;
      margin: 20px 0;
    }
    
    .action-card {
      background: white;
      border-radius: 12px;
      padding: 20px;
      text-align: center;
      border: 2px solid #4E6851;
      transition: all 0.3s ease;
      text-decoration: none;
      color: #4E6851;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    
    .action-card:hover {
      background: #4E6851;
      color: #DCC9A9;
      transform: translateY(-5px);
      box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    }
    
    .action-card i {
      font-size: 28px;
      margin-bottom: 12px;
      display: block;
    }
    
    .action-card h3 {
      font-size: 16px;
      font-weight: 600;
    }
    
    /* Lists */
    .school-list, .activity-list {
      list-style: none;
    }
    
    .school-item, .activity-item {
      display: flex;
      align-items: center;
      padding: 18px 0;
      border-bottom: 1px solid rgba(78, 104, 81, 0.2);
    }
    
    .school-item:last-child, .activity-item:last-child {
      border-bottom: none;
    }
    
    .school-icon, .activity-icon {
      width: 50px;
      height: 50px;
      border-radius: 10px;
      margin-right: 15px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #DCC9A9;
      font-size: 20px;
      background: #4E6851;
    }
    
    .activity-icon {
      background: #B83A2D;
    }
    
    .school-info h4, .activity-info h4 {
      font-size: 18px;
      margin-bottom: 5px;
      color: #4E6851;
      font-weight: 600;
    }
    
    .school-info p, .activity-info p {
      font-size: 14px;
      color: #4E6851;
      opacity: 0.9;
    }
    
    .school-stats {
      display: flex;
      gap: 15px;
      margin-top: 8px;
      flex-wrap: wrap;
    }
    
    .stat-badge {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      background: rgba(78, 104, 81, 0.1);
      padding: 4px 10px;
      border-radius: 15px;
      font-size: 12px;
      color: #4E6851;
    }
    
    .stat-badge i {
      font-size: 10px;
    }
    
    .school-date, .activity-time {
      margin-left: auto;
      text-align: right;
      min-width: 120px;
    }
    
    .school-date .label, .activity-time {
      font-size: 12px;
      color: #4E6851;
      opacity: 0.8;
    }
    
    .school-date .date {
      font-size: 14px;
      font-weight: 600;
      color: #B83A2D;
    }
    
    /* Database Warning */
    .db-warning {
      background: #fff3cd;
      border: 2px solid #ffeaa7;
      border-radius: 8px;
      padding: 15px 20px;
      margin-bottom: 25px;
      color: #856404;
      box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    }
    
    .db-warning h4 {
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 600;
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
      
      .quick-actions {
        grid-template-columns: repeat(2, 1fr);
      }
      
      .school-item, .activity-item {
        flex-direction: column;
        text-align: center;
        gap: 12px;
        padding: 20px 0;
      }
      
      .school-date, .activity-time {
        margin-left: 0;
        text-align: center;
      }
      
      .school-stats {
        justify-content: center;
      }
    }
    
    @media (max-width: 480px) {
      .main-content {
        padding: 15px;
      }
      
      .quick-actions {
        grid-template-columns: 1fr;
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
      <div class="tagline">Super Admin Portal</div>
    </div>
    
    <div class="user-profile">
      <div class="profile-img">
        <?php echo isset($admin['full_name']) ? strtoupper(substr($admin['full_name'], 0, 1)) : 'A'; ?>
      </div>
      <div class="user-name-display"><?php echo isset($admin['full_name']) ? htmlspecialchars($admin['full_name']) : 'Super Admin'; ?></div>
      <div class="user-role">Super Admin</div>
    </div>
    
    <div class="action-grid">
      <a href="dashboard.php" class="action-btn active">
        <div class="action-icon">
          <i class="fas fa-home"></i>
        </div>
        <span class="action-text">Dashboard</span>
      </a>
      
      <a href="manage_schools.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-school"></i>
        </div>
        <span class="action-text">Manage Schools</span>
      </a>
      
      <a href="manage_librarians.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-user-shield"></i>
        </div>
        <span class="action-text">Manage Librarians</span>
      </a>

      <a href="manage_books.php" class="action-btn">
        <div class="action-icon">
          <i class="fas fa-book"></i>
        </div>
        <span class="action-text">Manage Books</span>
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
    <h1 class="page-title">Super Admin Dashboard</h1>
    
    <!-- Database Warning -->
    <?php if (!in_array('schools', $tables) || !in_array('users', $tables)): ?>
    <div class="db-warning">
      <h4><i class="fas fa-exclamation-triangle"></i> Database Setup Required</h4>
      <p>Some database tables appear to be missing. Please run the installation script to set up the required tables.</p>
    </div>
    <?php endif; ?>
    
    <!-- Stats Grid -->
    <div class="stats-grid">
      <div class="stat-card schools">
        <div class="stat-icon">
          <i class="fas fa-school"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $total_schools; ?></h3>
          <p>Total Schools</p>
        </div>
      </div>
      
      <div class="stat-card users">
        <div class="stat-icon">
          <i class="fas fa-users"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $total_users; ?></h3>
          <p>Total Users</p>
        </div>
      </div>
      
      <div class="stat-card books">
        <div class="stat-icon">
          <i class="fas fa-book"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $total_books; ?></h3>
          <p>Total Books</p>
        </div>
      </div>
      
      <div class="stat-card borrowed">
        <div class="stat-icon">
          <i class="fas fa-exchange-alt"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $total_borrowed; ?></h3>
          <p>Active Borrows</p>
        </div>
      </div>
      
      <div class="stat-card pending">
        <div class="stat-icon">
          <i class="fas fa-clock"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $pending_librarians; ?></h3>
          <p>Pending Librarians</p>
        </div>
      </div>
    </div>
    
    <!-- Recently Added Schools -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-plus-circle"></i>
        <span>Recently Added Schools</span>
      </div>
      
      <ul class="school-list">
        <?php if (!empty($recent_schools)): ?>
          <?php foreach ($recent_schools as $school): ?>
            <li class="school-item">
              <div class="school-icon">
                <i class="fas fa-school"></i>
              </div>
              <div class="school-info">
                <h4><?php echo htmlspecialchars($school['name']); ?></h4>
                <p>Admin: <?php echo htmlspecialchars($school['admin_name']); ?></p>
                <div class="school-stats">
                  <span class="stat-badge">
                    <i class="fas fa-users"></i> <?php echo $school['user_count']; ?> users
                  </span>
                  <span class="stat-badge">
                    <i class="fas fa-book"></i> <?php echo $school['book_count']; ?> books
                  </span>
                  <span class="stat-badge">
                    <i class="fas fa-exchange-alt"></i> <?php echo $school['borrow_count']; ?> active borrows
                  </span>
                </div>
              </div>
              <div class="school-date">
                <div class="label">Added On</div>
                <div class="date"><?php echo date('M j, Y', strtotime($school['created_at'])); ?></div>
              </div>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="school-item">
            <div class="school-icon">
              <i class="fas fa-info-circle"></i>
            </div>
            <div class="school-info">
              <h4>No schools found</h4>
              <p>Add your first school to get started</p>
            </div>
          </li>
        <?php endif; ?>
      </ul>
    </div>
    
    <!-- Recent Activity -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-history"></i>
        <span>Recent Activity</span>
      </div>
      
      <ul class="activity-list">
        <?php if (!empty($recent_activity)): ?>
          <?php foreach ($recent_activity as $activity): ?>
            <li class="activity-item">
              <div class="activity-icon">
                <i class="fas fa-<?php echo $activity['type'] == 'user_registered' ? 'user-plus' : 'book'; ?>"></i>
              </div>
              <div class="activity-info">
                <h4>
                  <?php echo $activity['type'] == 'user_registered' ? 
                      'New User Registered' : 
                      'New Book Added'; 
                  ?>
                </h4>
                <p>
                  <?php echo $activity['type'] == 'user_registered' ? 
                      htmlspecialchars($activity['full_name'] . ' (' . $activity['username'] . ')') : 
                      htmlspecialchars($activity['title'] . ' by ' . $activity['author']); 
                  ?>
                </p>
              </div>
              <div class="activity-time">
                <?php echo time_elapsed_string($activity['created_at']); ?>
              </div>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="activity-item">
            <div class="activity-icon">
              <i class="fas fa-info-circle"></i>
            </div>
            <div class="activity-info">
              <h4>No recent activity</h4>
              <p>Activity will appear here as users interact with the system</p>
            </div>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</body>
</html>
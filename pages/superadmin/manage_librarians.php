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

// Approve librarian
if (isset($_GET['approve_librarian'])) {
    $id = intval($_GET['approve_librarian']);
    $stmt = $pdo->prepare("UPDATE users SET status = 'approved' WHERE user_id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    header("Location: manage_librarians.php");
    exit();
}

// Reject librarian
if (isset($_GET['reject_librarian'])) {
    $id = intval($_GET['reject_librarian']);
    $stmt = $pdo->prepare("UPDATE users SET status = 'rejected' WHERE user_id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    header("Location: manage_librarians.php");
    exit();
}

// Delete librarian
if (isset($_GET['delete_librarian'])) {
    $id = intval($_GET['delete_librarian']);
    $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    header("Location: manage_librarians.php");
    exit();
}

// Fetch ALL librarians (admins in DB)
$stmt = $pdo->prepare("
    SELECT u.user_id, u.full_name, u.username, u.email, u.school_id, u.status, s.school_name
    FROM users u
    LEFT JOIN schools s ON u.school_id = s.school_id
    WHERE u.role = 'admin'
    ORDER BY u.user_id ASC
");
$stmt->execute();
$librarians = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count librarians by status
$pending_count = $approved_count = $rejected_count = 0;

try {
    $countStmt = $pdo->prepare("
        SELECT status, COUNT(*) AS cnt 
        FROM users 
        WHERE role = 'admin'
        GROUP BY status
    ");
    $countStmt->execute();
    $rows = $countStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        $s = strtolower($r['status']);
        $c = (int)$r['cnt'];

        if ($s === 'pending') {
            $pending_count = $c;
        } elseif ($s === 'approved') {
            $approved_count = $c;
        } elseif ($s === 'rejected') {
            $rejected_count = $c;
        }
    }
} catch (PDOException $e) {
    error_log("Error counting librarians: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Librarians - Epistome</title>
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
    
    .pending .stat-icon {
      background: #E67E22;
    }
    
    .approved .stat-icon {
      background: #4E6851;
    }
    
    .rejected .stat-icon {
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
    
    /* Status badges */
    .status-badge {
      padding: 6px 12px;
      border-radius: 15px;
      font-size: 12px;
      font-weight: 600;
      display: inline-block;
    }
    
    .status-pending {
      background: #fff3cd;
      color: #856404;
    }
    
    .status-approved {
      background: #d4edda;
      color: #155724;
    }
    
    .status-rejected {
      background: #f8d7da;
      color: #721c24;
    }
    
    /* Action buttons */
    .btn {
      padding: 8px 16px;
      border-radius: 8px;
      text-decoration: none;
      font-size: 14px;
      font-weight: 500;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      border: none;
      cursor: pointer;
    }
    
    .btn-approve {
      background: #4caf50;
      color: white;
    }
    
    .btn-approve:hover {
      background: #3d8b40;
      transform: translateY(-2px);
    }
    
    .btn-reject {
      background: #f44336;
      color: white;
    }
    
    .btn-reject:hover {
      background: #d32f2f;
      transform: translateY(-2px);
    }
    
    .btn-delete {
      background: #9e9e9e;
      color: white;
    }
    
    .btn-delete:hover {
      background: #757575;
      transform: translateY(-2px);
    }
    
    .btn-back {
      background: #4E6851;
      color: white;
      margin-bottom: 20px;
      padding: 12px 20px;
    }
    
    .btn-back:hover {
      background: #3a5042;
      transform: translateY(-2px);
    }
    
    /* Table Styles */
    .librarian-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 20px;
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    }
    
    .librarian-table th {
      background: #4E6851;
      color: #DCC9A9;
      padding: 15px;
      text-align: left;
      font-weight: 600;
    }
    
    .librarian-table td {
      padding: 15px;
      border-bottom: 1px solid rgba(78, 104, 81, 0.2);
    }
    
    .librarian-table tr:nth-child(even) {
      background: #f8f6f0;
    }
    
    .librarian-table tr:hover {
      background: #f0ede4;
    }
    
    /* Tabs */
    .tabs {
      display: flex;
      margin-bottom: 20px;
      border-bottom: 2px solid #4E6851;
    }
    
    .tab {
      padding: 12px 24px;
      cursor: pointer;
      background: #e8e4d9;
      border: 1px solid #4E6851;
      border-bottom: none;
      margin-right: 5px;
      border-top-left-radius: 8px;
      border-top-right-radius: 8px;
      font-weight: 500;
      transition: all 0.3s ease;
    }
    
    .tab.active {
      background: #4E6851;
      color: #DCC9A9;
    }
    
    .tab:hover:not(.active) {
      background: #DCC9A9;
    }
    
    .tab-content {
      display: none;
    }
    
    .tab-content.active {
      display: block;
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
      
      .librarian-table {
        display: block;
        overflow-x: auto;
      }
      
      .tabs {
        flex-direction: column;
      }
      
      .tab {
        border-radius: 0;
        border: 1px solid #4E6851;
        border-bottom: none;
        margin-right: 0;
      }
      
      .tab:last-child {
        border-bottom: 1px solid #4E6851;
      }
    }
    
    @media (max-width: 480px) {
      .main-content {
        padding: 15px;
      }
      
      .librarian-table th,
      .librarian-table td {
        padding: 10px;
        font-size: 14px;
      }
      
      .btn {
        padding: 6px 12px;
        font-size: 12px;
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
      <a href="dashboard.php" class="action-btn">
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
      
      <a href="manage_librarians.php" class="action-btn active">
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
    <h1 class="page-title">Manage Librarians</h1>
    
    <!-- Statistics Section -->
    <div class="stats-grid">
      <div class="stat-card pending">
        <div class="stat-icon">
          <i class="fas fa-clock"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $pending_count; ?></h3>
          <p>Pending Approval</p>
        </div>
      </div>
      
      <div class="stat-card approved">
        <div class="stat-icon">
          <i class="fas fa-check-circle"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $approved_count; ?></h3>
          <p>Approved Librarians</p>
        </div>
      </div>
      
      <div class="stat-card rejected">
        <div class="stat-icon">
          <i class="fas fa-times-circle"></i>
        </div>
        <div class="stat-info">
          <h3><?php echo $rejected_count; ?></h3>
          <p>Rejected Librarians</p>
        </div>
      </div>
    </div>
    
    <!-- Librarians List Section -->
    <div class="content-section">
      <div class="section-title">
        <i class="fas fa-user-shield"></i>
        <span>Librarians Management</span>
      </div>
      
      <!-- Tabs for different statuses -->
      <div class="tabs">
        <div class="tab active" data-tab="pending">Pending Approval</div>
        <div class="tab" data-tab="approved">Approved Librarians</div>
        <div class="tab" data-tab="rejected">Rejected Librarians</div>
        <div class="tab" data-tab="all">All Librarians</div>
      </div>
      
      <?php if (count($librarians) > 0): ?>
        <!-- Pending Librarians -->
        <div class="tab-content active" id="pending-content">
          <table class="librarian-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>School</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($librarians as $librarian): 
                if ($librarian['status'] == 'pending'): ?>
              <tr>
                <td><?php echo $librarian['user_id']; ?></td>
                <td><?php echo htmlspecialchars($librarian['full_name']); ?></td>
                <td><?php echo htmlspecialchars($librarian['username']); ?></td>
                <td><?php echo htmlspecialchars($librarian['email']); ?></td>
                <td>
                  <?php echo $librarian['school_name'] ? htmlspecialchars($librarian['school_name']) : 'Not assigned'; ?>
                </td>
                <td><span class="status-badge status-pending">Pending</span></td>
                <td>
                  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a class="btn btn-approve" href="?approve_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to approve this librarian?')">
                      <i class="fas fa-check"></i> Approve
                    </a>
                    <a class="btn btn-reject" href="?reject_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to reject this librarian?')">
                      <i class="fas fa-times"></i> Reject
                    </a>
                  </div>
                </td>
              </tr>
              <?php endif; endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Approved Librarians -->
        <div class="tab-content" id="approved-content">
          <table class="librarian-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>School</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($librarians as $librarian): 
                if ($librarian['status'] == 'approved'): ?>
              <tr>
                <td><?php echo $librarian['user_id']; ?></td>
                <td><?php echo htmlspecialchars($librarian['full_name']); ?></td>
                <td><?php echo htmlspecialchars($librarian['username']); ?></td>
                <td><?php echo htmlspecialchars($librarian['email']); ?></td>
                <td><?php echo $librarian['school_name'] ? htmlspecialchars($librarian['school_name']) : 'Not assigned'; ?></td>
                <td><span class="status-badge status-approved">Approved</span></td>
                <td>
                  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a class="btn btn-reject" href="?reject_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to reject this librarian?')">
                      <i class="fas fa-times"></i> Reject
                    </a>
                    <a class="btn btn-delete" href="?delete_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to delete this librarian? This action cannot be undone.')">
                      <i class="fas fa-trash"></i> Delete
                    </a>
                  </div>
                </td>
              </tr>
              <?php endif; endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <!-- Rejected Librarians -->
        <div class="tab-content" id="rejected-content">
          <table class="librarian-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>School</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($librarians as $librarian): 
                if ($librarian['status'] == 'rejected'): ?>
              <tr>
                <td><?php echo $librarian['user_id']; ?></td>
                <td><?php echo htmlspecialchars($librarian['full_name']); ?></td>
                <td><?php echo htmlspecialchars($librarian['username']); ?></td>
                <td><?php echo htmlspecialchars($librarian['email']); ?></td>
                <td><?php echo $librarian['school_name'] ? htmlspecialchars($librarian['school_name']) : 'Not assigned'; ?></td>
                <td><span class="status-badge status-rejected">Rejected</span></td>
                <td>
                  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a class="btn btn-approve" href="?approve_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to approve this librarian?')">
                      <i class="fas fa-check"></i> Approve
                    </a>
                    <a class="btn btn-delete" href="?delete_librarian=<?php echo $librarian['user_id']; ?>" 
                       onclick="return confirm('Are you sure you want to delete this librarian? This action cannot be undone.')">
                      <i class="fas fa-trash"></i> Delete
                    </a>
                  </div>
                </td>
              </tr>
              <?php endif; endforeach; ?>
            </tbody>
          </table>
        </div>
        
        <!-- All Librarians -->
        <div class="tab-content" id="all-content">
          <table class="librarian-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>School</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($librarians as $librarian): ?>
              <tr>
                <td><?php echo $librarian['user_id']; ?></td>
                <td><?php echo htmlspecialchars($librarian['full_name']); ?></td>
                <td><?php echo htmlspecialchars($librarian['username']); ?></td>
                <td><?php echo htmlspecialchars($librarian['email']); ?></td>
                <td><?php echo $librarian['school_name'] ? htmlspecialchars($librarian['school_name']) : 'Not assigned'; ?></td>
                <td>
                  <?php if ($librarian['status'] == 'pending'): ?>
                    <span class="status-badge status-pending">Pending</span>
                  <?php elseif ($librarian['status'] == 'approved'): ?>
                    <span class="status-badge status-approved">Approved</span>
                  <?php elseif ($librarian['status'] == 'rejected'): ?>
                    <span class="status-badge status-rejected">Rejected</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <?php if ($librarian['status'] == 'pending'): ?>
                      <a class="btn btn-approve" href="?approve_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to approve this librarian?')">
                        <i class="fas fa-check"></i> Approve
                      </a>
                      <a class="btn btn-reject" href="?reject_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to reject this librarian?')">
                        <i class="fas fa-times"></i> Reject
                      </a>
                    <?php elseif ($librarian['status'] == 'approved'): ?>
                      <a class="btn btn-reject" href="?reject_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to reject this librarian?')">
                        <i class="fas fa-times"></i> Reject
                      </a>
                      <a class="btn btn-delete" href="?delete_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to delete this librarian? This action cannot be undone.')">
                        <i class="fas fa-trash"></i> Delete
                      </a>
                    <?php elseif ($librarian['status'] == 'rejected'): ?>
                      <a class="btn btn-approve" href="?approve_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to approve this librarian?')">
                        <i class="fas fa-check"></i> Approve
                      </a>
                      <a class="btn btn-delete" href="?delete_librarian=<?php echo $librarian['user_id']; ?>" 
                         onclick="return confirm('Are you sure you want to delete this librarian? This action cannot be undone.')">
                        <i class="fas fa-trash"></i> Delete
                      </a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-state">
          <i class="fas fa-user-shield"></i>
          <h3>No Librarians Found</h3>
          <p>No librarians have been registered yet.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <script>
    // Tab functionality
    document.addEventListener('DOMContentLoaded', function() {
      const tabs = document.querySelectorAll('.tab');
      const tabContents = document.querySelectorAll('.tab-content');
      
      tabs.forEach(tab => {
        tab.addEventListener('click', () => {
          // Remove active class from all tabs and contents
          tabs.forEach(t => t.classList.remove('active'));
          tabContents.forEach(c => c.classList.remove('active'));
          
          // Add active class to clicked tab
          tab.classList.add('active');
          
          // Show corresponding content
          const tabId = tab.getAttribute('data-tab');
          document.getElementById(`${tabId}-content`).classList.add('active');
        });
      });
    });
  </script>
</body>
</html>
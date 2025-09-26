<?php
/**
 * Authentication and authorization functions for Epistome Library System
 */

require_once __DIR__ . '/../config/db.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Redirect to login if not authenticated
 */
function requireAuth() {
    if (!isLoggedIn()) {
        $_SESSION['redirect_url'] = $_SERVER['REQUEST_URI'];
        setFlashMessage('error', 'Please log in to access that page.');
        redirect('../login.php');
    }
}

/**
 * Check if user has specific role
 */
function hasRole($requiredRole) {
    if (!isLoggedIn()) return false;
    return $_SESSION['user_role'] === $requiredRole;
}

/**
 * Redirect if user doesn't have required role
 */
function requireRole($requiredRole) {
    requireAuth();
    
    if (!hasRole($requiredRole)) {
        setFlashMessage('error', 'You do not have permission to access that page.');
        redirect('../index.php');
    }
}

/**
 * Get current user's school ID
 */
function getCurrentSchoolId() {
    return $_SESSION['school_id'] ?? null;
}

/**
 * Login user with email and password
 */
function loginUser($email, $password) {
    global $db;
    
    try {
        $stmt = $db->prepare("
            SELECT user_id, email, password_hash, first_name, last_name, role, school_id 
            FROM users 
            WHERE email = ? AND is_active = TRUE
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            // Regenerate session ID to prevent fixation
            session_regenerate_id(true);
            
            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['school_id'] = $user['school_id'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name'] = $user['last_name'];
            
            // Update last login
            $updateStmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
            $updateStmt->execute([$user['user_id']]);
            
            // Log the login activity
            logActivity($user['user_id'], 'login', 'User logged in successfully');
            
            return true;
        }
        
        return false;
    } catch(PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return false;
    }
}

/**
 * Logout user
 */
function logoutUser() {
    // Log the logout activity
    if (isset($_SESSION['user_id'])) {
        logActivity($_SESSION['user_id'], 'logout', 'User logged out');
    }
    
    // Unset all session variables
    $_SESSION = array();
    
    // Destroy session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destroy session
    session_destroy();
}

/**
 * Check if user can access a school resource
 */
function canAccessSchool($schoolId) {
    // Admins can access any school
    if (hasRole('admin')) {
        return true;
    }
    
    // Teachers and students can only access their own school
    return getCurrentSchoolId() == $schoolId;
}

/**
 * Get current user's information
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    return [
        'user_id' => $_SESSION['user_id'],
        'email' => $_SESSION['email'],
        'role' => $_SESSION['user_role'],
        'school_id' => $_SESSION['school_id'],
        'first_name' => $_SESSION['first_name'],
        'last_name' => $_SESSION['last_name']
    ];
}
?>
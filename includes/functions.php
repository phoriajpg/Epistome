<?php
/**
 * Utility functions for Epistome Library System
 */

require_once __DIR__ . '/../config/db.php';

/**
 * Sanitize input data to prevent XSS and SQL injection
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Set a flash message for display on the next page load
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

/**
 * Display and clear flash messages
 */
function displayFlashMessage() {
    if (isset($_SESSION['flash'])) {
        $type = $_SESSION['flash']['type'];
        $message = $_SESSION['flash']['message'];
        
        echo "<div class='alert alert-$type'>$message</div>";
        
        // Clear the message after displaying
        unset($_SESSION['flash']);
    }
}

/**
 * Redirect to a specified URL
 */
function redirect($url) {
    header("Location: $url");
    exit();
}

/**
 * Get school name by ID
 */
function getSchoolName($schoolId) {
    global $db;
    
    try {
        $stmt = $db->prepare("SELECT school_name FROM schools WHERE school_id = ?");
        $stmt->execute([$schoolId]);
        return $stmt->fetchColumn();
    } catch(PDOException $e) {
        error_log("Error getting school name: " . $e->getMessage());
        return "Unknown School";
    }
}

/**
 * Get user's full name by ID
 */
function getUserName($userId) {
    global $db;
    
    try {
        $stmt = $db->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        return $user ? $user['first_name'] . ' ' . $user['last_name'] : 'Unknown User';
    } catch(PDOException $e) {
        error_log("Error getting user name: " . $e->getMessage());
        return "Unknown User";
    }
}

/**
 * Check if a book is available at a school
 */
function isBookAvailable($schoolBookId) {
    global $db;
    
    try {
        $stmt = $db->prepare("SELECT available_quantity FROM school_books WHERE school_book_id = ?");
        $stmt->execute([$schoolBookId]);
        $quantity = $stmt->fetchColumn();
        
        return $quantity > 0;
    } catch(PDOException $e) {
        error_log("Error checking book availability: " . $e->getMessage());
        return false;
    }
}

/**
 * Format date for display
 */
function formatDate($dateString) {
    return date('M j, Y', strtotime($dateString));
}

/**
 * Log activity for auditing
 */
function logActivity($userId, $action, $details = null) {
    global $db;
    
    try {
        $stmt = $db->prepare("
            INSERT INTO activity_log (user_id, action, details, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $userId,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    } catch(PDOException $e) {
        error_log("Error logging activity: " . $e->getMessage());
    }
}
?>
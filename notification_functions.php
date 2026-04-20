<?php
// notification_functions.php
require_once 'db.php';

/**
 * Create a notification for a user
 */
function createNotification($user_id, $title, $message, $type = 'system', $booking_id = null) {
    global $conn;
    
    $query = "INSERT INTO notifications (user_id, booking_id, title, message, type) VALUES (?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iisss", $user_id, $booking_id, $title, $message, $type);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $result;
    }
    return false;
}

/**
 * Get unread notification count for a user
 */

function getUnreadNotificationCount($user_id) {
    global $conn;
    
    // Check if notifications table exists
    $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'notifications'");
    if (mysqli_num_rows($table_check) == 0) {
        return 0; // Table doesn't exist yet
    }
    
    $query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
    $stmt = mysqli_prepare($conn, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($result && mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);
            return isset($row['count']) ? (int)$row['count'] : 0;
        }
        mysqli_stmt_close($stmt);
    }
    return 0;
}

/**
 * Get user notifications with pagination
 */
function getUserNotifications($user_id, $limit = 10, $offset = 0) {
    global $conn;
    
    $query = "SELECT * FROM notifications 
              WHERE user_id = ? 
              ORDER BY created_at DESC 
              LIMIT ? OFFSET ?";
    $stmt = mysqli_prepare($conn, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "iii", $user_id, $limit, $offset);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
        return $result;
    }
    return false;
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($notification_id, $user_id) {
    global $conn;
    
    $query = "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?";
    $stmt = mysqli_prepare($conn, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $notification_id, $user_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $result;
    }
    return false;
}

/**
 * Mark all notifications as read for a user
 */
function markAllNotificationsAsRead($user_id) {
    global $conn;
    
    $query = "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0";
    $stmt = mysqli_prepare($conn, $query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $result;
    }
    return false;
}

/**
 * Send booking status change notification
 */
function sendBookingStatusNotification($booking_id, $user_id, $vehicle_name, $status, $reason = '') {
    $title = "";
    $type = "";
    
    switch($status) {
        case 'approved':
            $title = "✅ Booking Approved";
            $message = "Your booking for {$vehicle_name} has been approved! You can now proceed with your travel plans.";
            $type = 'booking_approved';
            break;
        case 'rejected':
            $title = "❌ Booking Rejected";
            $message = "Your booking for {$vehicle_name} has been rejected. ";
            if ($reason) {
                $message .= "Reason: {$reason}";
            } else {
                $message .= "Please contact support for more information or try booking a different vehicle.";
            }
            $type = 'booking_rejected';
            break;
        case 'cancelled':
            $title = "⚠️ Booking Cancelled";
            $message = "Your booking for {$vehicle_name} has been cancelled. ";
            if ($reason) {
                $message .= "Reason: {$reason}";
            }
            $type = 'booking_cancelled';
            break;
    }
    
    return createNotification($user_id, $title, $message, $type, $booking_id);
}

/**
 * Send vehicle deleted notification to affected users
 */
function sendVehicleDeletedNotification($vehicle_id, $vehicle_name, $reason = '') {
    global $conn;
    
    // Find all users with active bookings for this vehicle
    $query = "SELECT DISTINCT u.id, u.full_name, b.id as booking_id, b.status 
              FROM users u 
              JOIN bookings b ON u.id = b.user_id 
              WHERE b.vehicle_id = ? AND b.status IN ('approved', 'pending')";
    $stmt = mysqli_prepare($conn, $query);
    
    if (!$stmt) {
        return false;
    }
    
    mysqli_stmt_bind_param($stmt, "i", $vehicle_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $title = "🚫 Vehicle Removed: " . $vehicle_name;
    $success = true;
    
    while ($user = mysqli_fetch_assoc($result)) {
        $message = "The vehicle '{$vehicle_name}' has been removed from our system. ";
        $message .= "Your " . $user['status'] . " booking has been cancelled. ";
        if ($reason) {
            $message .= "Reason: {$reason}";
        } else {
            $message .= "Please contact support for assistance or book another vehicle.";
        }
        
        $notif_result = createNotification(
            $user['id'], 
            $title, 
            $message, 
            'vehicle_deleted', 
            $user['booking_id']
        );
        
        if (!$notif_result) {
            $success = false;
        }
        
        // Update booking status to cancelled
        $update_booking = "UPDATE bookings SET status = 'cancelled' WHERE id = ?";
        $update_stmt = mysqli_prepare($conn, $update_booking);
        if ($update_stmt) {
            mysqli_stmt_bind_param($update_stmt, "i", $user['booking_id']);
            mysqli_stmt_execute($update_stmt);
            mysqli_stmt_close($update_stmt);
        }
    }
    
    mysqli_stmt_close($stmt);
    return $success;
}

/**
 * Get notification icon based on type
 */
function getNotificationIcon($type) {
    switch($type) {
        case 'booking_approved':
            return ['icon' => 'check-circle', 'class' => 'success', 'bg' => '#d4edda', 'color' => '#155724'];
        case 'booking_rejected':
            return ['icon' => 'times-circle', 'class' => 'danger', 'bg' => '#f8d7da', 'color' => '#721c24'];
        case 'booking_cancelled':
            return ['icon' => 'ban', 'class' => 'warning', 'bg' => '#fff3cd', 'color' => '#856404'];
        case 'vehicle_deleted':
            return ['icon' => 'exclamation-triangle', 'class' => 'danger', 'bg' => '#f8d7da', 'color' => '#721c24'];
        default:
            return ['icon' => 'info-circle', 'class' => 'info', 'bg' => '#d1ecf1', 'color' => '#0c5460'];
    }
}

/**
 * Get formatted time difference
 */
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' minute' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 2592000) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $time);
    }
}
?>
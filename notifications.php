<?php
require_once 'db.php';
require_once 'notification_functions.php';

if (!isLoggedIn()) {
    $_SESSION['error'] = 'Please login to view notifications';
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];

// Mark notification as read
if (isset($_GET['mark_read']) && isset($_GET['id'])) {
    $notification_id = sanitize($_GET['id']);
    markNotificationAsRead($notification_id, $user_id);
    redirect('notifications.php');
}

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    markAllNotificationsAsRead($user_id);
    $_SESSION['success'] = 'All notifications marked as read';
    redirect('notifications.php');
}

// Get notifications with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

$notifications = getUserNotifications($user_id, $limit, $offset);

// Get total count for pagination with error handling
$count_query = "SELECT COUNT(*) as total FROM notifications WHERE user_id = ?";
$stmt = mysqli_prepare($conn, $count_query);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $total_result = mysqli_stmt_get_result($stmt);
    
    // Check if result exists and fetch the row
    if ($total_result && mysqli_num_rows($total_result) > 0) {
        $total_row = mysqli_fetch_assoc($total_result);
        $total = isset($total_row['total']) ? $total_row['total'] : 0;
    } else {
        $total = 0;
    }
    mysqli_stmt_close($stmt);
} else {
    $total = 0;
}

$total_pages = $total > 0 ? ceil($total / $limit) : 1;

// Get unread count with error handling
$unread_count = getUnreadNotificationCount($user_id);
if ($unread_count === null) {
    $unread_count = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Transport Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .notification-list {
            max-width: 800px;
            margin: 0 auto;
        }
        .notification-item {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
            border-left: 4px solid transparent;
        }
        .notification-item:hover {
            transform: translateX(5px);
        }
        .notification-item.unread {
            background: #e8f4fd;
            border-left-color: #007bff;
        }
        .notification-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        .notification-time {
            font-size: 12px;
            color: #6c757d;
        }
        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
        }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .empty-state i {
            font-size: 80px;
            color: #dee2e6;
            margin-bottom: 20px;
        }
        .pagination {
            margin-top: 30px;
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="container mt-4">
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2><i class="fas fa-bell me-2"></i>Notifications</h2>
                    <p class="mb-0">You have <strong><?php echo $unread_count; ?></strong> unread notification(s)</p>
                </div>
                <?php if ($unread_count > 0): ?>
                    <a href="?mark_all_read=1" class="btn btn-light" 
                       onclick="return confirm('Mark all notifications as read?')">
                        <i class="fas fa-check-double me-2"></i>Mark All as Read
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <?php displayMessage(); ?>
        
        <div class="notification-list">
            <?php if ($notifications && mysqli_num_rows($notifications) > 0): ?>
                <?php while ($notif = mysqli_fetch_assoc($notifications)): 
                    $icon = getNotificationIcon($notif['type'] ?? 'system');
                    $time_ago = timeAgo($notif['created_at'] ?? date('Y-m-d H:i:s'));
                ?>
                    <div class="notification-item <?php echo ($notif['is_read'] ?? 0) ? '' : 'unread'; ?>" data-id="<?php echo $notif['id'] ?? 0; ?>">
                        <div class="d-flex">
                            <div class="notification-icon me-3" style="background: <?php echo $icon['bg'] ?? '#d1ecf1'; ?>; color: <?php echo $icon['color'] ?? '#0c5460'; ?>">
                                <i class="fas fa-<?php echo $icon['icon'] ?? 'info-circle'; ?>"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h5 class="mb-1"><?php echo htmlspecialchars($notif['title'] ?? 'Notification'); ?></h5>
                                        <p class="mb-2"><?php echo nl2br(htmlspecialchars($notif['message'] ?? '')); ?></p>
                                        <div class="d-flex align-items-center">
                                            <small class="notification-time">
                                                <i class="far fa-clock me-1"></i><?php echo $time_ago; ?>
                                            </small>
                                            <?php if (!empty($notif['booking_id'])): ?>
                                                <span class="badge bg-info ms-2">
                                                    <i class="fas fa-calendar me-1"></i>Booking #<?php echo $notif['booking_id']; ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if (!empty($notif['type'])): ?>
                                                <span class="badge bg-secondary ms-2">
                                                    <?php echo ucfirst(str_replace('_', ' ', $notif['type'])); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if (empty($notif['is_read'])): ?>
                                        <a href="?mark_read=1&id=<?php echo $notif['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary"
                                           title="Mark as read">
                                            <i class="fas fa-check"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page-1; ?>">Previous</a>
                            </li>
                            
                            <?php for($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page+1; ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h4 class="text-muted">No Notifications</h4>
                    <p class="text-muted">You don't have any notifications at the moment.</p>
                    <a href="user_dashboard.php" class="btn btn-primary mt-3">
                        <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    if (alert && alert.remove) {
                        alert.remove();
                    }
                }, 500);
            });
        }, 5000);

        // Mark notification as read when double-clicked
        document.querySelectorAll('.notification-item').forEach(function(item) {
            item.addEventListener('dblclick', function() {
                const notificationId = this.dataset.id;
                if (notificationId && this.classList.contains('unread')) {
                    fetch('mark_notification_read.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'id=' + notificationId
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            this.classList.remove('unread');
                            // Optionally reload to update counts
                            location.reload();
                        }
                    })
                    .catch(error => console.error('Error:', error));
                }
            });
        });
    </script>
</body>
</html>
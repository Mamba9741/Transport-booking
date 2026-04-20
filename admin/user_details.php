<?php
require_once '../db.php';

if (!isAdminLoggedIn()) {
    redirect('admin_login.php');
}

$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch user details
$user_query = "SELECT * FROM users WHERE id = ?";
$stmt = mysqli_prepare($conn, $user_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user) {
    $_SESSION['error'] = 'User not found';
    redirect('manage_users.php');
}

// Fetch user's bookings
$bookings_query = "SELECT b.*, v.vehicle_name FROM bookings b 
                   JOIN vehicles v ON b.vehicle_id = v.id 
                   WHERE b.user_id = ? 
                   ORDER BY b.created_at DESC";
$stmt = mysqli_prepare($conn, $bookings_query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$bookings = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Details - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container mt-4">
        <div class="card">
            <div class="card-header">
                <h3>User Details: <?php echo htmlspecialchars($user['full_name']); ?></h3>
            </div>
            <div class="card-body">
                <!-- User details here -->
                <a href="manage_users.php" class="btn btn-secondary">Back</a>
            </div>
        </div>
    </div>
</body>
</html>
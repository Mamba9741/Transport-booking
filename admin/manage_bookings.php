<?php
require_once '../db.php';

if (!isAdminLoggedIn()) {
    $_SESSION['error'] = 'Please login as admin';
    redirect('admin_login.php');
}

// Handle Approve/Reject/Delete Booking
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $id = sanitize($_GET['id']);
    
    if ($action == 'approve') {
        $status = 'approved';
        $message = 'Booking approved successfully';
    } elseif ($action == 'reject') {
        $status = 'rejected';
        $message = 'Booking rejected successfully';
    } elseif ($action == 'delete') {
        // Delete booking
        $delete_query = "DELETE FROM bookings WHERE id = ?";
        $stmt = mysqli_prepare($conn, $delete_query);
        mysqli_stmt_bind_param($stmt, "i", $id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = 'Booking deleted successfully';
        } else {
            $_SESSION['error'] = 'Failed to delete booking';
        }
        redirect('manage_bookings.php');
    }
    
    if (isset($status)) {
        $update_query = "UPDATE bookings SET status = ? WHERE id = ?";
        $stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($stmt, "si", $status, $id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = $message;
            
            // Optional: Send email notification to user
            // You can add email notification code here
        } else {
            $_SESSION['error'] = 'Failed to update booking';
        }
        redirect('manage_bookings.php');
    }
}

// Handle Bulk Actions
if (isset($_POST['bulk_action']) && isset($_POST['booking_ids']) && is_array($_POST['booking_ids'])) {
    $booking_ids = array_map('intval', $_POST['booking_ids']);
    $ids_string = implode(',', $booking_ids);
    $action = $_POST['bulk_action'];
    
    if ($action == 'approve') {
        $status = 'approved';
        $message = 'bookings approved successfully';
    } elseif ($action == 'reject') {
        $status = 'rejected';
        $message = 'bookings rejected successfully';
    } elseif ($action == 'delete') {
        $delete_query = "DELETE FROM bookings WHERE id IN ($ids_string)";
        if (mysqli_query($conn, $delete_query)) {
            $_SESSION['success'] = count($booking_ids) . ' bookings deleted successfully';
        } else {
            $_SESSION['error'] = 'Failed to delete bookings';
        }
        redirect('manage_bookings.php');
    }
    
    if (isset($status)) {
        $update_query = "UPDATE bookings SET status = '$status' WHERE id IN ($ids_string)";
        if (mysqli_query($conn, $update_query)) {
            $_SESSION['success'] = count($booking_ids) . ' ' . $message;
        } else {
            $_SESSION['error'] = 'Failed to update bookings';
        }
        redirect('manage_bookings.php');
    }
}

// Fetch filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query with filters
$query = "SELECT b.*, u.full_name, u.email, u.phone, v.vehicle_name, v.vehicle_type, v.price_per_day 
          FROM bookings b 
          JOIN users u ON b.user_id = u.id 
          JOIN vehicles v ON b.vehicle_id = v.id 
          WHERE 1=1";

if (!empty($status_filter)) {
    $query .= " AND b.status = '$status_filter'";
}
if (!empty($date_from)) {
    $query .= " AND b.pickup_date >= '$date_from'";
}
if (!empty($date_to)) {
    $query .= " AND b.return_date <= '$date_to'";
}
if (!empty($search)) {
    $search = mysqli_real_escape_string($conn, $search);
    $query .= " AND (u.full_name LIKE '%$search%' OR u.email LIKE '%$search%' OR v.vehicle_name LIKE '%$search%' OR b.pickup_location LIKE '%$search%')";
}

$query .= " ORDER BY 
            CASE b.status 
                WHEN 'pending' THEN 1 
                WHEN 'approved' THEN 2 
                WHEN 'rejected' THEN 3 
                WHEN 'cancelled' THEN 4 
            END, 
            b.created_at DESC";

$bookings = mysqli_query($conn, $query);

// Get statistics for dashboard
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(total_price) as total_revenue
    FROM bookings";
$stats = mysqli_fetch_assoc(mysqli_query($conn, $stats_query));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Bookings - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .stats-card {
            border: none;
            border-radius: 15px;
            transition: transform 0.3s;
        }
        .stats-card:hover {
            transform: translateY(-5px);
        }
        .status-badge {
            padding: 8px 12px;
            border-radius: 20px;
            font-weight: 500;
        }
        .action-btns {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .filter-section {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .booking-details {
            font-size: 0.9rem;
        }
        .user-info {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-2 d-md-block bg-dark sidebar min-vh-100">
                <div class="position-sticky pt-3">
                    <h5 class="text-white text-center py-3">Admin Panel</h5>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link text-white" href="admin_dashboard.php">
                                <i class="fas fa-dashboard me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_users.php">
                                <i class="fas fa-users me-2"></i>Manage Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_vehicles.php">
                                <i class="fas fa-car me-2"></i>Manage Vehicles
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active text-white" href="manage_bookings.php">
                                <i class="fas fa-calendar me-2"></i>Manage Bookings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>
            
            <!-- Main content -->
            <main class="col-md-10 ms-sm-auto px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-calendar-check me-2 text-primary"></i>
                        Manage Bookings
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button class="btn btn-sm btn-outline-primary me-2" onclick="window.print()">
                            <i class="fas fa-print me-1"></i>Print
                        </button>
                        <button class="btn btn-sm btn-outline-success" onclick="exportToExcel()">
                            <i class="fas fa-file-excel me-1"></i>Export
                        </button>
                    </div>
                </div>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card stats-card bg-primary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Bookings</h6>
                                        <h2 class="mb-0"><?php echo $stats['total'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-calendar fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card bg-warning text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Pending</h6>
                                        <h2 class="mb-0"><?php echo $stats['pending'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-clock fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card bg-success text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Approved</h6>
                                        <h2 class="mb-0"><?php echo $stats['approved'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-check-circle fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stats-card bg-danger text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Rejected</h6>
                                        <h2 class="mb-0"><?php echo $stats['rejected'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-times-circle fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Revenue Card -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card stats-card bg-info text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Revenue</h6>
                                        <h2 class="mb-0">Rs. <?php echo number_format($stats['total_revenue'] ?? 0, 2); ?></h2>
                                    </div>
                                    <i class="fas fa-money-bill-wave fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section">
                    <form method="GET" class="row g-3">
                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $status_filter == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date From</label>
                            <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Date To</label>
                            <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Search</label>
                            <input type="text" name="search" class="form-control" placeholder="User, vehicle, location..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="fas fa-filter me-1"></i>Filter
                            </button>
                            <a href="manage_bookings.php" class="btn btn-secondary">
                                <i class="fas fa-redo me-1"></i>Reset
                            </a>
                        </div>
                    </form>
                </div>
                
                <!-- Bulk Actions -->
                <div class="row mb-3">
                    <div class="col-12">
                        <form method="POST" id="bulkActionForm">
                            <div class="btn-group">
                                <button type="button" class="btn btn-success" onclick="bulkApprove()">
                                    <i class="fas fa-check me-1"></i>Approve Selected
                                </button>
                                <button type="button" class="btn btn-warning" onclick="bulkReject()">
                                    <i class="fas fa-times me-1"></i>Reject Selected
                                </button>
                                <button type="button" class="btn btn-danger" onclick="bulkDelete()">
                                    <i class="fas fa-trash me-1"></i>Delete Selected
                                </button>
                            </div>
                            <input type="hidden" name="bulk_action" id="bulk_action" value="">
                    </div>
                </div>
                
                <!-- Bookings Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th width="50">
                                            <input type="checkbox" id="selectAll" onclick="toggleAll()">
                                        </th>
                                        <th>Booking ID</th>
                                        <th>User Details</th>
                                        <th>Vehicle</th>
                                        <th>Trip Details</th>
                                        <th>Duration</th>
                                        <th>Total Price</th>
                                        <th>Status</th>
                                        <th>Booked On</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($bookings && mysqli_num_rows($bookings) > 0): ?>
                                        <?php while ($booking = mysqli_fetch_assoc($bookings)): 
                                            $pickup = new DateTime($booking['pickup_date']);
                                            $return = new DateTime($booking['return_date']);
                                            $days = $pickup->diff($return)->days;
                                        ?>
                                            <tr class="<?php echo $booking['status'] == 'pending' ? 'table-warning' : ''; ?>">
                                                <td>
                                                    <input type="checkbox" name="booking_ids[]" value="<?php echo $booking['id']; ?>" class="booking-checkbox">
                                                </td>
                                                <td>
                                                    <strong>#<?php echo $booking['id']; ?></strong>
                                                </td>
                                                <td>
                                                    <div class="user-info">
                                                        <strong><?php echo htmlspecialchars($booking['full_name']); ?></strong><br>
                                                        <small><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($booking['email']); ?></small><br>
                                                        <small><i class="fas fa-phone"></i> <?php echo htmlspecialchars($booking['phone'] ?: 'N/A'); ?></small>
                                                    </div>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($booking['vehicle_name']); ?></strong><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($booking['vehicle_type']); ?></small>
                                                </td>
                                                <td>
                                                    <div class="booking-details">
                                                        <i class="fas fa-map-marker-alt text-danger"></i> 
                                                        <strong>Pickup:</strong> <?php echo htmlspecialchars($booking['pickup_location']); ?><br>
                                                        <i class="fas fa-flag-checkered text-success"></i> 
                                                        <strong>Drop:</strong> <?php echo htmlspecialchars($booking['drop_location']); ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <i class="fas fa-calendar-alt"></i> 
                                                    <?php echo date('M d', strtotime($booking['pickup_date'])); ?> - 
                                                    <?php echo date('M d, Y', strtotime($booking['return_date'])); ?><br>
                                                    <small class="text-muted"><?php echo $days; ?> day(s)</small>
                                                </td>
                                                <td>
                                                    <strong class="text-primary">Rs. <?php echo number_format($booking['total_price'], 2); ?></strong>
                                                </td>
                                                <td>
                                                    <?php
                                                    $status_class = '';
                                                    $status_icon = '';
                                                    switch($booking['status']) {
                                                        case 'pending':
                                                            $status_class = 'warning';
                                                            $status_icon = 'clock';
                                                            break;
                                                        case 'approved':
                                                            $status_class = 'success';
                                                            $status_icon = 'check-circle';
                                                            break;
                                                        case 'rejected':
                                                            $status_class = 'danger';
                                                            $status_icon = 'times-circle';
                                                            break;
                                                        case 'cancelled':
                                                            $status_class = 'secondary';
                                                            $status_icon = 'ban';
                                                            break;
                                                    }
                                                    ?>
                                                    <span class="badge bg-<?php echo $status_class; ?> status-badge">
                                                        <i class="fas fa-<?php echo $status_icon; ?> me-1"></i>
                                                        <?php echo ucfirst($booking['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <i class="fas fa-clock text-muted me-1"></i>
                                                    <?php echo date('M d, Y', strtotime($booking['created_at'])); ?>
                                                </td>
                                                <td>
                                                    <div class="action-btns">
                                                        <?php if ($booking['status'] == 'pending'): ?>
                                                            <a href="?action=approve&id=<?php echo $booking['id']; ?>" 
                                                               class="btn btn-sm btn-success" 
                                                               onclick="return confirm('Approve this booking?')"
                                                               title="Approve Booking">
                                                                <i class="fas fa-check"></i>
                                                            </a>
                                                            <a href="?action=reject&id=<?php echo $booking['id']; ?>" 
                                                               class="btn btn-sm btn-warning" 
                                                               onclick="return confirm('Reject this booking?')"
                                                               title="Reject Booking">
                                                                <i class="fas fa-times"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($booking['status'] == 'approved'): ?>
                                                            <span class="badge bg-success">
                                                                <i class="fas fa-check"></i> Approved
                                                            </span>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($booking['status'] == 'rejected'): ?>
                                                            <span class="badge bg-danger">
                                                                <i class="fas fa-times"></i> Rejected
                                                            </span>
                                                        <?php endif; ?>
                                                        
                                                        <button type="button" class="btn btn-sm btn-info" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#viewBookingModal<?php echo $booking['id']; ?>"
                                                                title="View Details">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        
                                                        <a href="?action=delete&id=<?php echo $booking['id']; ?>" 
                                                           class="btn btn-sm btn-danger" 
                                                           onclick="return confirm('Are you sure you want to delete this booking?')"
                                                           title="Delete Booking">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                            
                                            <!-- View Booking Modal -->
                                            <div class="modal fade" id="viewBookingModal<?php echo $booking['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-info text-white">
                                                            <h5 class="modal-title">
                                                                <i class="fas fa-info-circle me-2"></i>
                                                                Booking Details #<?php echo $booking['id']; ?>
                                                            </h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="row">
                                                                <div class="col-md-6">
                                                                    <h6 class="border-bottom pb-2">User Information</h6>
                                                                    <p><strong>Name:</strong> <?php echo htmlspecialchars($booking['full_name']); ?></p>
                                                                    <p><strong>Email:</strong> <?php echo htmlspecialchars($booking['email']); ?></p>
                                                                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($booking['phone'] ?: 'N/A'); ?></p>
                                                                    <p><strong>Citizenship:</strong> <?php echo htmlspecialchars($booking['citizenship_id']); ?></p>
                                                                    <p><strong>License:</strong> <?php echo htmlspecialchars($booking['license_number']); ?></p>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <h6 class="border-bottom pb-2">Vehicle Information</h6>
                                                                    <p><strong>Vehicle:</strong> <?php echo htmlspecialchars($booking['vehicle_name']); ?></p>
                                                                    <p><strong>Type:</strong> <?php echo htmlspecialchars($booking['vehicle_type']); ?></p>
                                                                    <p><strong>Price/Day:</strong> Rs. <?php echo number_format($booking['price_per_day'], 2); ?></p>
                                                                </div>
                                                            </div>
                                                            <div class="row mt-3">
                                                                <div class="col-md-6">
                                                                    <h6 class="border-bottom pb-2">Trip Details</h6>
                                                                    <p><strong>Pickup:</strong> <?php echo htmlspecialchars($booking['pickup_location']); ?></p>
                                                                    <p><strong>Drop:</strong> <?php echo htmlspecialchars($booking['drop_location']); ?></p>
                                                                    <p><strong>Pickup Date:</strong> <?php echo date('F d, Y', strtotime($booking['pickup_date'])); ?></p>
                                                                    <p><strong>Return Date:</strong> <?php echo date('F d, Y', strtotime($booking['return_date'])); ?></p>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <h6 class="border-bottom pb-2">Payment Information</h6>
                                                                    <p><strong>Duration:</strong> <?php echo $days; ?> day(s)</p>
                                                                    <p><strong>Total Price:</strong> Rs. <?php echo number_format($booking['total_price'], 2); ?></p>
                                                                    <p><strong>Status:</strong> 
                                                                        <span class="badge bg-<?php echo $status_class; ?>">
                                                                            <?php echo ucfirst($booking['status']); ?>
                                                                        </span>
                                                                    </p>
                                                                    <p><strong>Booked On:</strong> <?php echo date('F d, Y H:i', strtotime($booking['created_at'])); ?></p>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <?php if ($booking['status'] == 'pending'): ?>
                                                                <a href="?action=approve&id=<?php echo $booking['id']; ?>" 
                                                                   class="btn btn-success"
                                                                   onclick="return confirm('Approve this booking?')">
                                                                    <i class="fas fa-check me-1"></i>Approve
                                                                </a>
                                                                <a href="?action=reject&id=<?php echo $booking['id']; ?>" 
                                                                   class="btn btn-warning"
                                                                   onclick="return confirm('Reject this booking?')">
                                                                    <i class="fas fa-times me-1"></i>Reject
                                                                </a>
                                                            <?php endif; ?>
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="10" class="text-center py-5">
                                                <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                                                <h5 class="text-muted">No Bookings Found</h5>
                                                <p class="text-muted">There are no bookings matching your criteria.</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                </form>
            </main>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle all checkboxes
        function toggleAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.getElementsByClassName('booking-checkbox');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = selectAll.checked;
            }
        }
        
        // Bulk Approve
        function bulkApprove() {
            const checkboxes = document.querySelectorAll('.booking-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one booking');
                return;
            }
            
            if (confirm(`Are you sure you want to approve ${checkboxes.length} booking(s)?`)) {
                document.getElementById('bulk_action').value = 'approve';
                document.getElementById('bulkActionForm').submit();
            }
        }
        
        // Bulk Reject
        function bulkReject() {
            const checkboxes = document.querySelectorAll('.booking-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one booking');
                return;
            }
            
            if (confirm(`Are you sure you want to reject ${checkboxes.length} booking(s)?`)) {
                document.getElementById('bulk_action').value = 'reject';
                document.getElementById('bulkActionForm').submit();
            }
        }
        
        // Bulk Delete
        function bulkDelete() {
            const checkboxes = document.querySelectorAll('.booking-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one booking');
                return;
            }
            
            if (confirm(`⚠️ Are you sure you want to delete ${checkboxes.length} booking(s)? This action cannot be undone!`)) {
                document.getElementById('bulk_action').value = 'delete';
                document.getElementById('bulkActionForm').submit();
            }
        }
        
        // Export to Excel
        function exportToExcel() {
            // Get the current filter values
            const status = document.querySelector('select[name="status"]').value;
            const date_from = document.querySelector('input[name="date_from"]').value;
            const date_to = document.querySelector('input[name="date_to"]').value;
            const search = document.querySelector('input[name="search"]').value;
            
            // Build export URL with filters
            let url = 'export_bookings.php?';
            if (status) url += `status=${status}&`;
            if (date_from) url += `date_from=${date_from}&`;
            if (date_to) url += `date_to=${date_to}&`;
            if (search) url += `search=${encodeURIComponent(search)}&`;
            
            window.location.href = url;
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>
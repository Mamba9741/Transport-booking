<?php
require_once '../db.php';
require_once 'notification_functions.php';

if (!isAdminLoggedIn()) {
    $_SESSION['error'] = 'Please login as admin';
    redirect('admin_login.php');
}

// Handle Add Vehicle
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_vehicle'])) {
    $vehicle_name = sanitize($_POST['vehicle_name']);
    $vehicle_type = sanitize($_POST['vehicle_type']);
    $price_per_day = sanitize($_POST['price_per_day']);
    $availability_status = sanitize($_POST['availability_status']);
    
    // Handle image upload
    $image_path = '';
    if (isset($_FILES['vehicle_image']) && $_FILES['vehicle_image']['error'] == 0) {
        $target_dir = "../uploads/vehicles/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file_extension = strtolower(pathinfo($_FILES['vehicle_image']['name'], PATHINFO_EXTENSION));
        $file_name = time() . '_' . uniqid() . '.' . $file_extension;
        $target_file = $target_dir . $file_name;
        
        // Validate file type
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array($file_extension, $allowed_extensions)) {
            if (move_uploaded_file($_FILES['vehicle_image']['tmp_name'], $target_file)) {
                $image_path = 'uploads/vehicles/' . $file_name;
            }
        }
    }
    
    $insert_query = "INSERT INTO vehicles (vehicle_name, vehicle_type, price_per_day, availability_status, image_path) 
                     VALUES (?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $insert_query);
    mysqli_stmt_bind_param($stmt, "ssdss", $vehicle_name, $vehicle_type, $price_per_day, $availability_status, $image_path);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = 'Vehicle added successfully';
    } else {
        $_SESSION['error'] = 'Failed to add vehicle: ' . mysqli_error($conn);
    }
    redirect('admin/manage_vehicles.php');
}

// Handle Delete Vehicle with Notification
if (isset($_GET['delete'])) {
    $id = sanitize($_GET['delete']);
    $reason = isset($_GET['reason']) ? sanitize($_GET['reason']) : 'Vehicle removed from system';
    
    // Start transaction
    mysqli_begin_transaction($conn);
    
    try {
        // Get vehicle details and check for approved bookings
        $vehicle_query = "SELECT * FROM vehicles WHERE id = ?";
        $stmt = mysqli_prepare($conn, $vehicle_query);
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $vehicle_result = mysqli_stmt_get_result($stmt);
        $vehicle = mysqli_fetch_assoc($vehicle_result);
        mysqli_stmt_close($stmt);
        
        if (!$vehicle) {
            throw new Exception("Vehicle not found");
        }
        
        // Check for active bookings (approved or pending)
        $booking_query = "SELECT b.*, u.id as user_id, u.full_name, u.email 
                         FROM bookings b 
                         JOIN users u ON b.user_id = u.id 
                         WHERE b.vehicle_id = ? AND b.status IN ('approved', 'pending')";
        $stmt = mysqli_prepare($conn, $booking_query);
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $bookings_result = mysqli_stmt_get_result($stmt);
        
        $affected_bookings = [];
        while ($booking = mysqli_fetch_assoc($bookings_result)) {
            $affected_bookings[] = $booking;
        }
        mysqli_stmt_close($stmt);
        
        // Send notifications to affected users and update booking status
        foreach ($affected_bookings as $booking) {
            // Create notification for user
            $title = "🚫 Vehicle Removed: " . $vehicle['vehicle_name'];
            $message = "The vehicle '{$vehicle['vehicle_name']}' has been removed from our system. ";
            
            if ($booking['status'] == 'approved') {
                $message .= "Your approved booking (ID: {$booking['id']}) has been cancelled. ";
            } elseif ($booking['status'] == 'pending') {
                $message .= "Your pending booking (ID: {$booking['id']}) has been cancelled. ";
            }
            
            $message .= "Reason: {$reason}. Please contact support if you have any questions or book another vehicle.";
            
            createNotification(
                $booking['user_id'],
                $title,
                $message,
                'vehicle_deleted',
                $booking['id']
            );
            
            // Update booking status to cancelled
            $update_booking = "UPDATE bookings SET status = 'cancelled' WHERE id = ?";
            $update_stmt = mysqli_prepare($conn, $update_booking);
            mysqli_stmt_bind_param($update_stmt, "i", $booking['id']);
            mysqli_stmt_execute($update_stmt);
            mysqli_stmt_close($update_stmt);
        }
        
        // Delete vehicle image if exists
        if (!empty($vehicle['image_path'])) {
            $file_path = "../" . $vehicle['image_path'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }
        
        // Delete the vehicle
        $delete_query = "DELETE FROM vehicles WHERE id = ?";
        $stmt = mysqli_prepare($conn, $delete_query);
        mysqli_stmt_bind_param($stmt, "i", $id);
        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Failed to delete vehicle");
        }
        mysqli_stmt_close($stmt);
        
        // Commit transaction
        mysqli_commit($conn);
        
        $message = "Vehicle '{$vehicle['vehicle_name']}' deleted successfully.";
        if (count($affected_bookings) > 0) {
            $message .= " " . count($affected_bookings) . " active booking(s) were cancelled and affected users notified.";
        }
        $_SESSION['success'] = $message;
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $_SESSION['error'] = 'Failed to delete vehicle: ' . $e->getMessage();
    }
    
    redirect('admin/manage_vehicles.php');
}

// Handle Edit Vehicle
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_vehicle'])) {
    $id = sanitize($_POST['vehicle_id']);
    $vehicle_name = sanitize($_POST['vehicle_name']);
    $vehicle_type = sanitize($_POST['vehicle_type']);
    $price_per_day = sanitize($_POST['price_per_day']);
    $availability_status = sanitize($_POST['availability_status']);
    
    $update_query = "UPDATE vehicles SET vehicle_name=?, vehicle_type=?, price_per_day=?, availability_status=? WHERE id=?";
    $stmt = mysqli_prepare($conn, $update_query);
    mysqli_stmt_bind_param($stmt, "ssdsi", $vehicle_name, $vehicle_type, $price_per_day, $availability_status, $id);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['success'] = 'Vehicle updated successfully';
    } else {
        $_SESSION['error'] = 'Failed to update vehicle: ' . mysqli_error($conn);
    }
    mysqli_stmt_close($stmt);
    redirect('admin/manage_vehicles.php');
}

// Handle Toggle Availability
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $id = sanitize($_GET['id']);
    $new_status = sanitize($_GET['status']);
    
    if (in_array($new_status, ['available', 'unavailable'])) {
        $update_query = "UPDATE vehicles SET availability_status = ? WHERE id = ?";
        $stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($stmt, "si", $new_status, $id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = 'Vehicle status updated successfully';
        } else {
            $_SESSION['error'] = 'Failed to update vehicle status';
        }
        mysqli_stmt_close($stmt);
    }
    redirect('admin/manage_vehicles.php');
}

// Fetch all vehicles with booking counts
$vehicles_query = "SELECT v.*, 
                  (SELECT COUNT(*) FROM bookings WHERE vehicle_id = v.id AND status IN ('approved', 'pending')) as active_bookings,
                  (SELECT COUNT(*) FROM bookings WHERE vehicle_id = v.id) as total_bookings
                  FROM vehicles v 
                  ORDER BY v.created_at DESC";
$vehicles = mysqli_query($conn, $vehicles_query);

if (!$vehicles) {
    die("Query failed: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Vehicles - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .vehicle-card {
            transition: transform 0.3s, box-shadow 0.3s;
            border: none;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            height: 100%;
        }
        .vehicle-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.2);
        }
        .vehicle-image {
            height: 200px;
            object-fit: cover;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-available {
            background: #d4edda;
            color: #155724;
        }
        .status-unavailable {
            background: #f8d7da;
            color: #721c24;
        }
        .delete-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            border-radius: 5px;
        }
        .action-btns .btn {
            margin: 2px;
        }
        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .table th {
            background: #f8f9fa;
            border-top: none;
        }
        .modal-reason {
            min-height: 100px;
            resize: vertical;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-2 d-md-block bg-dark sidebar min-vh-100">
                <div class="position-sticky pt-3">
                    <h5 class="text-white text-center py-3">
                        <i class="fas fa-cog me-2"></i>Admin Panel
                    </h5>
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
                            <a class="nav-link active text-white" href="manage_vehicles.php">
                                <i class="fas fa-car me-2"></i>Manage Vehicles
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_bookings.php">
                                <i class="fas fa-calendar me-2"></i>Manage Bookings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="reports.php">
                                <i class="fas fa-chart-bar me-2"></i>Reports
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
                        <i class="fas fa-car me-2 text-primary"></i>
                        Manage Vehicles
                    </h1>
                    <div>
                        <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#addVehicleModal">
                            <i class="fas fa-plus me-2"></i>Add New Vehicle
                        </button>
                        <button class="btn btn-success" onclick="exportToCSV()">
                            <i class="fas fa-file-csv me-2"></i>Export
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
                
                <?php if (isset($_SESSION['warning'])): ?>
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php echo $_SESSION['warning']; unset($_SESSION['warning']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <?php
                    $total_vehicles = mysqli_num_rows($vehicles);
                    $available_count = 0;
                    $unavailable_count = 0;
                    $total_active_bookings = 0;
                    
                    mysqli_data_seek($vehicles, 0);
                    while($v = mysqli_fetch_assoc($vehicles)) {
                        if($v['availability_status'] == 'available') $available_count++;
                        else $unavailable_count++;
                        $total_active_bookings += $v['active_bookings'];
                    }
                    mysqli_data_seek($vehicles, 0);
                    ?>
                    <div class="col-md-3">
                        <div class="stats-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0">Total Vehicles</h6>
                                    <h2 class="mb-0"><?php echo $total_vehicles; ?></h2>
                                </div>
                                <i class="fas fa-car fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0">Available</h6>
                                    <h2 class="mb-0"><?php echo $available_count; ?></h2>
                                </div>
                                <i class="fas fa-check-circle fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0">Unavailable</h6>
                                    <h2 class="mb-0"><?php echo $unavailable_count; ?></h2>
                                </div>
                                <i class="fas fa-times-circle fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0">Active Bookings</h6>
                                    <h2 class="mb-0"><?php echo $total_active_bookings; ?></h2>
                                </div>
                                <i class="fas fa-calendar-check fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Vehicles Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="vehiclesTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>Image</th>
                                        <th>Vehicle Name</th>
                                        <th>Type</th>
                                        <th>Price/Day</th>
                                        <th>Status</th>
                                        <th>Active Bookings</th>
                                        <th>Total Bookings</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($vehicles) > 0): ?>
                                        <?php while ($vehicle = mysqli_fetch_assoc($vehicles)): ?>
                                            <tr>
                                                <td><strong>#<?php echo $vehicle['id']; ?></strong></td>
                                                <td>
                                                    <?php if (!empty($vehicle['image_path']) && file_exists("../" . $vehicle['image_path'])): ?>
                                                        <img src="../<?php echo $vehicle['image_path']; ?>" 
                                                             alt="<?php echo htmlspecialchars($vehicle['vehicle_name']); ?>" 
                                                             style="width: 60px; height: 60px; object-fit: cover; border-radius: 5px;">
                                                    <?php else: ?>
                                                        <div style="width: 60px; height: 60px; background: #e9ecef; border-radius: 5px; display: flex; align-items: center; justify-content: center;">
                                                            <i class="fas fa-car fa-2x text-secondary"></i>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($vehicle['vehicle_name']); ?></strong>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo htmlspecialchars($vehicle['vehicle_type']); ?></span>
                                                </td>
                                                <td>
                                                    <strong class="text-primary">Rs. <?php echo number_format($vehicle['price_per_day'], 2); ?></strong>
                                                </td>
                                                <td>
                                                    <span class="status-badge <?php echo $vehicle['availability_status'] == 'available' ? 'status-available' : 'status-unavailable'; ?>">
                                                        <i class="fas fa-<?php echo $vehicle['availability_status'] == 'available' ? 'check' : 'times'; ?> me-1"></i>
                                                        <?php echo ucfirst($vehicle['availability_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($vehicle['active_bookings'] > 0): ?>
                                                        <span class="badge bg-warning text-dark">
                                                            <i class="fas fa-exclamation-triangle me-1"></i>
                                                            <?php echo $vehicle['active_bookings']; ?> Active
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success">
                                                            <i class="fas fa-check me-1"></i>No Active
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-secondary">
                                                        <?php echo $vehicle['total_bookings']; ?> Total
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-btns">
                                                        <!-- Toggle Status Button -->
                                                        <?php if ($vehicle['availability_status'] == 'available'): ?>
                                                            <a href="?toggle_status=1&id=<?php echo $vehicle['id']; ?>&status=unavailable" 
                                                               class="btn btn-sm btn-warning" 
                                                               title="Mark as Unavailable"
                                                               onclick="return confirm('Mark this vehicle as unavailable?')">
                                                                <i class="fas fa-ban"></i>
                                                            </a>
                                                        <?php else: ?>
                                                            <a href="?toggle_status=1&id=<?php echo $vehicle['id']; ?>&status=available" 
                                                               class="btn btn-sm btn-success" 
                                                               title="Mark as Available"
                                                               onclick="return confirm('Mark this vehicle as available?')">
                                                                <i class="fas fa-check"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                        
                                                        <!-- Edit Button -->
                                                        <button class="btn btn-sm btn-info" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#editVehicleModal<?php echo $vehicle['id']; ?>"
                                                                title="Edit Vehicle">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        
                                                        <!-- Delete Button with Warning for Active Bookings -->
                                                        <?php if ($vehicle['active_bookings'] > 0): ?>
                                                            <button class="btn btn-sm btn-danger" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#deleteVehicleModal<?php echo $vehicle['id']; ?>"
                                                                    title="Delete Vehicle (Has Active Bookings)">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <a href="?delete=<?php echo $vehicle['id']; ?>&reason=Vehicle%20removed%20by%20admin" 
                                                               class="btn btn-sm btn-danger"
                                                               onclick="return confirm('Are you sure you want to delete this vehicle? This action cannot be undone.')"
                                                               title="Delete Vehicle">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </a>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Vehicle Modal -->
                                            <div class="modal fade" id="editVehicleModal<?php echo $vehicle['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-info text-white">
                                                            <h5 class="modal-title">
                                                                <i class="fas fa-edit me-2"></i>Edit Vehicle
                                                            </h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <form action="" method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="vehicle_id" value="<?php echo $vehicle['id']; ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label for="vehicle_name<?php echo $vehicle['id']; ?>" class="form-label">Vehicle Name</label>
                                                                    <input type="text" class="form-control" id="vehicle_name<?php echo $vehicle['id']; ?>" 
                                                                           name="vehicle_name" value="<?php echo htmlspecialchars($vehicle['vehicle_name']); ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label for="vehicle_type<?php echo $vehicle['id']; ?>" class="form-label">Vehicle Type</label>
                                                                    <select class="form-select" id="vehicle_type<?php echo $vehicle['id']; ?>" name="vehicle_type" required>
                                                                        <option value="Sedan" <?php echo $vehicle['vehicle_type'] == 'Sedan' ? 'selected' : ''; ?>>Sedan</option>
                                                                        <option value="SUV" <?php echo $vehicle['vehicle_type'] == 'SUV' ? 'selected' : ''; ?>>SUV</option>
                                                                        <option value="Van" <?php echo $vehicle['vehicle_type'] == 'Van' ? 'selected' : ''; ?>>Van</option>
                                                                        <option value="Truck" <?php echo $vehicle['vehicle_type'] == 'Truck' ? 'selected' : ''; ?>>Truck</option>
                                                                        <option value="Luxury" <?php echo $vehicle['vehicle_type'] == 'Luxury' ? 'selected' : ''; ?>>Luxury</option>
                                                                    </select>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label for="price_per_day<?php echo $vehicle['id']; ?>" class="form-label">Price per Day (Rs.)</label>
                                                                    <input type="number" step="0.01" class="form-control" id="price_per_day<?php echo $vehicle['id']; ?>" 
                                                                           name="price_per_day" value="<?php echo $vehicle['price_per_day']; ?>" required>
                                                                </div>
                                                                
                                                                <div class="mb-3">
                                                                    <label for="availability_status<?php echo $vehicle['id']; ?>" class="form-label">Status</label>
                                                                    <select class="form-select" id="availability_status<?php echo $vehicle['id']; ?>" name="availability_status" required>
                                                                        <option value="available" <?php echo $vehicle['availability_status'] == 'available' ? 'selected' : ''; ?>>Available</option>
                                                                        <option value="unavailable" <?php echo $vehicle['availability_status'] == 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" name="edit_vehicle" class="btn btn-info">
                                                                    <i class="fas fa-save me-2"></i>Update Vehicle
                                                                </button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Delete Vehicle Modal (for vehicles with active bookings) -->
                                            <?php if ($vehicle['active_bookings'] > 0): ?>
                                            <div class="modal fade" id="deleteVehicleModal<?php echo $vehicle['id']; ?>" tabindex="-1">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title">
                                                                <i class="fas fa-exclamation-triangle me-2"></i>Warning: Delete Vehicle
                                                            </h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="delete-warning mb-3">
                                                                <h6 class="text-warning">
                                                                    <i class="fas fa-exclamation-circle me-2"></i>
                                                                    This vehicle has <?php echo $vehicle['active_bookings']; ?> active booking(s)!
                                                                </h6>
                                                                <p class="mb-0 mt-2">Deleting this vehicle will:</p>
                                                                <ul class="mb-0 mt-2">
                                                                    <li>Immediately cancel all active bookings (<?php echo $vehicle['active_bookings']; ?> bookings)</li>
                                                                    <li>Send notification emails to affected users</li>
                                                                    <li>Permanently remove the vehicle from the system</li>
                                                                    <li>Update booking statuses to 'cancelled'</li>
                                                                </ul>
                                                            </div>
                                                            
                                                            <form action="" method="GET" id="deleteForm<?php echo $vehicle['id']; ?>">
                                                                <input type="hidden" name="delete" value="<?php echo $vehicle['id']; ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label for="reason<?php echo $vehicle['id']; ?>" class="form-label">
                                                                        <strong>Reason for deletion:</strong>
                                                                        <span class="text-danger">*</span>
                                                                    </label>
                                                                    <textarea class="form-control modal-reason" 
                                                                              id="reason<?php echo $vehicle['id']; ?>" 
                                                                              name="reason" 
                                                                              placeholder="Please provide a reason for deleting this vehicle. This will be included in notifications sent to affected users."
                                                                              required><?php echo isset($_GET['reason']) ? htmlspecialchars($_GET['reason']) : ''; ?></textarea>
                                                                    <small class="text-muted">This reason will be sent to all users with active bookings.</small>
                                                                </div>
                                                                
                                                                <div class="form-check mb-3">
                                                                    <input class="form-check-input" type="checkbox" 
                                                                           id="confirm<?php echo $vehicle['id']; ?>" required>
                                                                    <label class="form-check-label" for="confirm<?php echo $vehicle['id']; ?>">
                                                                        I understand that this action will cancel <?php echo $vehicle['active_bookings']; ?> active booking(s) and notify affected users. This action cannot be undone.
                                                                    </label>
                                                                </div>
                                                            </form>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="button" class="btn btn-danger" 
                                                                    onclick="if(document.getElementById('confirm<?php echo $vehicle['id']; ?>').checked) { document.getElementById('deleteForm<?php echo $vehicle['id']; ?>').submit(); } else { alert('Please confirm that you understand the consequences.'); }">
                                                                <i class="fas fa-trash-alt me-2"></i>Delete Vehicle & Notify Users
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-5">
                                                <i class="fas fa-car fa-4x text-muted mb-3"></i>
                                                <h5 class="text-muted">No Vehicles Found</h5>
                                                <p class="text-muted">Click the "Add New Vehicle" button to add your first vehicle.</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Add Vehicle Modal -->
    <div class="modal fade" id="addVehicleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-plus-circle me-2"></i>Add New Vehicle
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST" enctype="multipart/form-data">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="vehicle_name" class="form-label">Vehicle Name</label>
                            <input type="text" class="form-control" id="vehicle_name" name="vehicle_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="vehicle_type" class="form-label">Vehicle Type</label>
                            <select class="form-select" id="vehicle_type" name="vehicle_type" required>
                                <option value="">Select Type</option>
                                <option value="Sedan">Sedan</option>
                                <option value="SUV">SUV</option>
                                <option value="Van">Van</option>
                                <option value="Truck">Truck</option>
                                <option value="Luxury">Luxury</option>
                                <option value="Luxury">Motorcycle</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="price_per_day" class="form-label">Price per Day (Rs.)</label>
                            <input type="number" step="0.01" class="form-control" id="price_per_day" name="price_per_day" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="availability_status" class="form-label">Initial Status</label>
                            <select class="form-select" id="availability_status" name="availability_status" required>
                                <option value="available">Available</option>
                                <option value="unavailable">Unavailable</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="vehicle_image" class="form-label">Vehicle Image</label>
                            <input type="file" class="form-control" id="vehicle_image" name="vehicle_image" accept="image/*">
                            <small class="text-muted">Allowed: JPG, JPEG, PNG, GIF (Max 5MB)</small>
                            <div class="mt-2" id="imagePreviewContainer"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_vehicle" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Add Vehicle
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Image preview
        document.getElementById('vehicle_image')?.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('imagePreviewContainer');
                    preview.innerHTML = `<img src="${e.target.result}" style="max-width: 100%; max-height: 200px; border-radius: 5px; margin-top: 10px;">`;
                }
                reader.readAsDataURL(file);
            }
        });
        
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
        
        // Export to CSV function
        function exportToCSV() {
            const table = document.getElementById('vehiclesTable');
            const rows = table.querySelectorAll('tr');
            const csv = [];
            
            // Get headers
            const headers = [];
            table.querySelectorAll('thead th').forEach(th => {
                if (th.innerText !== 'Actions' && th.innerText !== 'Image') {
                    headers.push(th.innerText);
                }
            });
            csv.push(headers.join(','));
            
            // Get data rows
            rows.forEach((row, index) => {
                if (index === 0) return; // Skip header row
                const rowData = [];
                const cells = row.querySelectorAll('td');
                
                cells.forEach((cell, cellIndex) => {
                    // Skip image column (index 1) and actions column (index 8)
                    if (cellIndex !== 1 && cellIndex !== 8) {
                        let text = cell.innerText.trim().replace(/,/g, ';'); // Replace commas to avoid CSV issues
                        rowData.push('"' + text + '"');
                    }
                });
                
                if (rowData.length > 0) {
                    csv.push(rowData.join(','));
                }
            });
            
            // Download CSV
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'vehicles_export_' + new Date().toISOString().slice(0,10) + '.csv';
            a.click();
        }
        
        // Search functionality
        document.getElementById('searchInput')?.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#vehiclesTable tbody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>
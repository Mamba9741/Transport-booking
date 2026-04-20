<?php
require_once 'db.php';

if (!isLoggedIn()) {
    $_SESSION['error'] = 'Please login to access dashboard';
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];

// Handle booking cancellation
if (isset($_GET['cancel'])) {
    $booking_id = sanitize($_GET['cancel']);
    $cancel_query = "UPDATE bookings SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'pending'";
    $stmt = mysqli_prepare($conn, $cancel_query);
    
    // Check if statement was prepared successfully
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ii", $booking_id, $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = 'Booking cancelled successfully';
        } else {
            $_SESSION['error'] = 'Failed to cancel booking: ' . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    } else {
        $_SESSION['error'] = 'Database error: ' . mysqli_error($conn);
    }
    redirect('user_dashboard.php');
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $full_name = sanitize($_POST['full_name']);
    $phone = sanitize($_POST['phone']);
    $citizenship_id = sanitize($_POST['citizenship_id']);
    $driving_license = sanitize($_POST['driving_license']);
    
    $update_query = "UPDATE users SET full_name = ?, phone = ?, citizenship_id = ?, driving_license = ? WHERE id = ?";
    $stmt = mysqli_prepare($conn, $update_query);
    
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "ssssi", $full_name, $phone, $citizenship_id, $driving_license, $user_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = 'Profile updated successfully';
            $_SESSION['user_name'] = $full_name;
        } else {
            $_SESSION['error'] = 'Failed to update profile: ' . mysqli_error($conn);
        }
        mysqli_stmt_close($stmt);
    } else {
        $_SESSION['error'] = 'Database error: ' . mysqli_error($conn);
    }
    redirect('user_dashboard.php');
}

// Fetch user data with error handling
$user_query = "SELECT * FROM users WHERE id = ?";
$stmt = mysqli_prepare($conn, $user_query);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($result) > 0) {
        $user = mysqli_fetch_assoc($result);
    } else {
        // User not found in database - clear session and redirect to login
        $_SESSION['error'] = 'User account not found. Please login again.';
        session_destroy();
        redirect('login.php');
    }
    mysqli_stmt_close($stmt);
} else {
    $_SESSION['error'] = 'Database error: ' . mysqli_error($conn);
    redirect('login.php');
}

// Check for unread notifications
$unread_notifications_query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
$stmt = mysqli_prepare($conn, $unread_notifications_query);
$unread_count = 0;

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $unread_count = mysqli_fetch_assoc($result)['count'];
    mysqli_stmt_close($stmt);
}

// Fetch user bookings
$bookings_query = "SELECT b.*, v.vehicle_name, v.vehicle_type 
                   FROM bookings b 
                   JOIN vehicles v ON b.vehicle_id = v.id 
                   WHERE b.user_id = ? 
                   ORDER BY b.created_at DESC";
$stmt = mysqli_prepare($conn, $bookings_query);
$bookings = false;

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $bookings = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
} else {
    error_log("Error preparing bookings query: " . mysqli_error($conn));
}

// Fetch available vehicles for booking
$vehicles_query = "SELECT * FROM vehicles WHERE availability_status = 'available' ORDER BY vehicle_name";
$vehicles = mysqli_query($conn, $vehicles_query);

if (!$vehicles) {
    error_log("Error fetching vehicles: " . mysqli_error($conn));
}

// Check if we have user data before proceeding
if (!isset($user)) {
    $_SESSION['error'] = 'Unable to load user data';
    redirect('login.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Transport Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'header.php'; ?>
    
    <?php if ($unread_count > 0): ?>
    <div class="alert alert-info alert-dismissible fade show" role="alert">
        <i class="fas fa-bell me-2"></i>
        <strong>You have <?php echo $unread_count; ?> unread notification(s).</strong>
        <a href="all_notifications.php" class="alert-link">View Notifications</a>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <div class="container">
        <?php displayMessage(); ?>
        
        <div class="row">
            <div class="col-md-4">
                <!-- Profile Card -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-user me-2"></i>Profile Information</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless">
                            <tr>
                                <td><strong>Name:</strong></td>
                                <td><?php echo isset($user['full_name']) ? htmlspecialchars($user['full_name']) : 'N/A'; ?></td>
                            </tr>
                            <tr>
                                <td><strong>Email:</strong></td>
                                <td><?php echo isset($user['email']) ? htmlspecialchars($user['email']) : 'N/A'; ?></td>
                            </tr>
                            <tr>
                                <td><strong>Phone:</strong></td>
                                <td><?php echo isset($user['phone']) && !empty($user['phone']) ? htmlspecialchars($user['phone']) : '<span class="text-muted">Not provided</span>'; ?></td>
                            </tr>
                            <tr>
                                <td><strong>Citizenship ID:</strong></td>
                                <td><?php echo isset($user['citizenship_id']) && !empty($user['citizenship_id']) ? htmlspecialchars($user['citizenship_id']) : '<span class="text-muted">Not provided</span>'; ?></td>
                            </tr>
                            <tr>
                                <td><strong>Driving License:</strong></td>
                                <td><?php echo isset($user['driving_license']) && !empty($user['driving_license']) ? htmlspecialchars($user['driving_license']) : '<span class="text-muted">Not provided</span>'; ?></td>
                            </tr>
                        </table>
                        <button class="btn btn-primary btn-sm w-100" data-bs-toggle="modal" data-bs-target="#editProfileModal">
                            <i class="fas fa-edit me-1"></i>Edit Profile
                        </button>
                    </div>
                </div>
                <!-- After the profile card, add this notification bell -->
<div class="card mb-4">
    <div class="card-header bg-info text-white">
        <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Notifications</h5>
    </div>
    <div class="card-body text-center">
        <?php
        $unread_count = getUnreadNotificationCount($user_id);
        ?>
        <div class="display-4 mb-2">
            <i class="fas fa-bell text-info"></i>
            <?php if ($unread_count > 0): ?>
                <span class="badge bg-danger rounded-pill" style="font-size: 1rem;">
                    <?php echo $unread_count; ?>
                </span>
            <?php endif; ?>
        </div>
        <p class="mb-2">You have <?php echo $unread_count; ?> unread notification(s)</p>
        <a href="notifications.php" class="btn btn-outline-info btn-sm">
            <i class="fas fa-eye me-1"></i>View All
        </a>
        <?php if ($unread_count > 0): ?>
            <a href="notifications.php?mark_all_read=1" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-check-double me-1"></i>Mark All Read
            </a>
        <?php endif; ?>
    </div>
</div>
                <!-- Quick Booking Card -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-car me-2"></i>Quick Book</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($vehicles && mysqli_num_rows($vehicles) > 0): ?>
                            <select class="form-select mb-3" id="vehicleSelect">
                                <option value="">Select a vehicle</option>
                                <?php 
                                mysqli_data_seek($vehicles, 0); // Reset pointer
                                while ($vehicle = mysqli_fetch_assoc($vehicles)): 
                                ?>
                                    <option value="<?php echo $vehicle['id']; ?>" 
                                            data-price="<?php echo $vehicle['price_per_day']; ?>"
                                            data-name="<?php echo htmlspecialchars($vehicle['vehicle_name']); ?>">
                                        <?php echo htmlspecialchars($vehicle['vehicle_name']); ?> - Rs.<?php echo number_format($vehicle['price_per_day'], 2); ?>/day
                                    </option>
                                <?php endwhile; ?>
                            </select>
                            <button class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#bookingModal">
                                <i class="fas fa-calendar-check me-2"></i>Book Now
                            </button>
                        <?php else: ?>
                            <p class="text-muted text-center mb-0">
                                <i class="fas fa-info-circle me-1"></i>
                                No vehicles available at the moment.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Quick Stats</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        $stats_query = "SELECT 
                            COUNT(*) as total,
                            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
                            FROM bookings WHERE user_id = ?";
                        $stmt = mysqli_prepare($conn, $stats_query);
                        $stats = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
                        
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, "i", $user_id);
                            mysqli_stmt_execute($stmt);
                            $result = mysqli_stmt_get_result($stmt);
                            $stats = mysqli_fetch_assoc($result);
                            mysqli_stmt_close($stmt);
                        }
                        ?>
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <h3 class="text-primary mb-0"><?php echo $stats['total'] ?? 0; ?></h3>
                                    <small class="text-muted">Total Bookings</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="p-3 bg-light rounded">
                                    <h3 class="text-warning mb-0"><?php echo $stats['pending'] ?? 0; ?></h3>
                                    <small class="text-muted">Pending</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 bg-light rounded">
                                    <h3 class="text-success mb-0"><?php echo $stats['approved'] ?? 0; ?></h3>
                                    <small class="text-muted">Approved</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 bg-light rounded">
                                    <h3 class="text-danger mb-0"><?php echo $stats['rejected'] ?? 0; ?></h3>
                                    <small class="text-muted">Rejected</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <!-- Bookings List -->
                <div class="card">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>My Bookings</h5>
                        <span class="badge bg-light text-primary"><?php echo $bookings ? mysqli_num_rows($bookings) : 0; ?> Total</span>
                    </div>
                    <div class="card-body">
                        <?php if ($bookings && mysqli_num_rows($bookings) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Vehicle</th>
                                            <th>Pickup</th>
                                            <th>Return</th>
                                            <th>Total</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($booking = mysqli_fetch_assoc($bookings)): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($booking['vehicle_name']); ?></strong>
                                                </td>
                                                <td><?php echo date('M d, Y', strtotime($booking['pickup_date'])); ?><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($booking['pickup_location']); ?></small>
                                                </td>
                                                <td><?php echo date('M d, Y', strtotime($booking['return_date'])); ?><br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($booking['drop_location']); ?></small>
                                                </td>
                                                <td><strong>Rs.<?php echo number_format($booking['total_price'], 2); ?></strong></td>
                                                <td>
                                                    <?php
                                                    $status_class = '';
                                                    switch($booking['status']) {
                                                        case 'pending':
                                                            $status_class = 'warning';
                                                            break;
                                                        case 'approved':
                                                            $status_class = 'success';
                                                            break;
                                                        case 'rejected':
                                                            $status_class = 'danger';
                                                            break;
                                                        case 'cancelled':
                                                            $status_class = 'secondary';
                                                            break;
                                                    }
                                                    ?>
                                                    <span class="badge bg-<?php echo $status_class; ?>">
                                                        <?php echo ucfirst($booking['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($booking['status'] == 'pending'): ?>
                                                        <a href="?cancel=<?php echo $booking['id']; ?>" 
                                                           class="btn btn-sm btn-outline-danger"
                                                           onclick="return confirm('Are you sure you want to cancel this booking?')">
                                                            <i class="fas fa-times"></i> Cancel
                                                        </a>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-outline-secondary" disabled>
                                                            <i class="fas fa-lock"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                                <h5 class="text-muted">No Bookings Found</h5>
                                <p class="text-muted">You haven't made any bookings yet.</p>
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bookingModal">
                                    <i class="fas fa-plus me-2"></i>Book Your First Vehicle
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Profile Modal -->
    <div class="modal fade" id="editProfileModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form action="" method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" 
                                   value="<?php echo isset($user['full_name']) ? htmlspecialchars($user['full_name']) : ''; ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="phone" class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" id="phone" name="phone" 
                                   value="<?php echo isset($user['phone']) ? htmlspecialchars($user['phone']) : ''; ?>"
                                   placeholder="+977-9847896848">
                            <small class="text-muted">Format: +977-XXXXXXXXXX</small>
                        </div>
                        <div class="mb-3">
                            <label for="citizenship_id" class="form-label">Citizenship ID</label>
                            <input type="text" class="form-control" id="citizenship_id" name="citizenship_id" 
                                   value="<?php echo isset($user['citizenship_id']) ? htmlspecialchars($user['citizenship_id']) : ''; ?>">
                        </div>
                        <div class="mb-3">
                            <label for="driving_license" class="form-label">Driving License Number</label>
                            <input type="text" class="form-control" id="driving_license" name="driving_license" 
                                   value="<?php echo isset($user['driving_license']) ? htmlspecialchars($user['driving_license']) : ''; ?>">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_profile" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Booking Modal -->
    <div class="modal fade" id="bookingModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-car me-2"></i>Book a Vehicle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form action="save_booking.php" method="POST" id="bookingForm">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="vehicle_id" class="form-label">Select Vehicle</label>
                                <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                                    <option value="">Choose a vehicle</option>
                                    <?php 
                                    if ($vehicles) {
                                        mysqli_data_seek($vehicles, 0);
                                        while ($vehicle = mysqli_fetch_assoc($vehicles)): 
                                    ?>
                                        <option value="<?php echo $vehicle['id']; ?>" 
                                                data-price="<?php echo $vehicle['price_per_day']; ?>">
                                            <?php echo htmlspecialchars($vehicle['vehicle_name']); ?> - Rs.<?php echo $vehicle['price_per_day']; ?>/day
                                        </option>
                                    <?php 
                                        endwhile;
                                    } 
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="total_price_display" class="form-label">Total Price</label>
                                <input type="text" class="form-control" id="total_price_display" readonly value="Rs. 0.00">
                                <input type="hidden" id="total_price" name="total_price" value="0">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="pickup_location" class="form-label">Pickup Location</label>
                                <input type="text" class="form-control" id="pickup_location" name="pickup_location" 
                                       placeholder="Enter pickup location" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="drop_location" class="form-label">Drop Location</label>
                                <input type="text" class="form-control" id="drop_location" name="drop_location" 
                                       placeholder="Enter drop location" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="pickup_date" class="form-label">Pickup Date</label>
                                <input type="date" class="form-control" id="pickup_date" name="pickup_date" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="return_date" class="form-label">Return Date</label>
                                <input type="date" class="form-control" id="return_date" name="return_date" 
                                       min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="citizenship_id_modal" class="form-label">Citizenship ID</label>
                                <input type="text" class="form-control" id="citizenship_id_modal" name="citizenship_id" 
                                       value="<?php echo isset($user['citizenship_id']) ? htmlspecialchars($user['citizenship_id']) : ''; ?>" 
                                       placeholder="Enter citizenship ID" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="license_number" class="form-label">Driving License Number</label>
                                <input type="text" class="form-control" id="license_number" name="license_number" 
                                       value="<?php echo isset($user['driving_license']) ? htmlspecialchars($user['driving_license']) : ''; ?>" 
                                       placeholder="Enter driving license number" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-check-circle me-2"></i>Confirm Booking
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <?php include 'footer.php'; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
    <script>
        // Calculate total price
        document.getElementById('vehicle_id')?.addEventListener('change', calculateTotal);
        document.getElementById('pickup_date')?.addEventListener('change', calculateTotal);
        document.getElementById('return_date')?.addEventListener('change', calculateTotal);
        
        function calculateTotal() {
            const vehicleSelect = document.getElementById('vehicle_id');
            const pickupDate = new Date(document.getElementById('pickup_date').value);
            const returnDate = new Date(document.getElementById('return_date').value);
            const totalDisplay = document.getElementById('total_price_display');
            const totalHidden = document.getElementById('total_price');
            
            if (vehicleSelect && vehicleSelect.value && pickupDate && returnDate && !isNaN(pickupDate) && !isNaN(returnDate)) {
                if (returnDate > pickupDate) {
                    const pricePerDay = parseFloat(vehicleSelect.options[vehicleSelect.selectedIndex].dataset.price);
                    const days = Math.ceil((returnDate - pickupDate) / (1000 * 60 * 60 * 24));
                    const total = pricePerDay * days;
                    totalDisplay.value = 'Rs. ' + total.toFixed(2);
                    if (totalHidden) totalHidden.value = total.toFixed(2);
                } else {
                    totalDisplay.value = 'Rs. 0.00';
                    if (totalHidden) totalHidden.value = '0';
                    alert('Return date must be after pickup date');
                }
            } else {
                totalDisplay.value = 'Rs. 0.00';
                if (totalHidden) totalHidden.value = '0';
            }
        }

        // Phone number formatting
        const phoneInput = document.getElementById('phone');
        if (phoneInput) {
            phoneInput.addEventListener('input', function(e) {
                let digits = e.target.value.replace(/\D/g, '');
                if (digits.startsWith('977')) {
                    digits = digits.substring(3);
                }
                digits = digits.substring(0, 10);
                if (digits.length > 0) {
                    e.target.value = '+977-' + digits;
                } else {
                    e.target.value = '';
                }
            });
        }
    </script>
</body>
</html>
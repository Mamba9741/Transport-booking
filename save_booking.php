<?php
require_once 'db.php';

if (!isLoggedIn()) {
    $_SESSION['error'] = 'Please login to book a vehicle';
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user_id'];
    $vehicle_id = sanitize($_POST['vehicle_id']);
    $pickup_location = sanitize($_POST['pickup_location']);
    $drop_location = sanitize($_POST['drop_location']);
    $pickup_date = sanitize($_POST['pickup_date']);
    $return_date = sanitize($_POST['return_date']);
    $citizenship_id = sanitize($_POST['citizenship_id']);
    $license_number = sanitize($_POST['license_number']);
    
    // Validate dates
    if (strtotime($pickup_date) < strtotime(date('Y-m-d'))) {
        $_SESSION['error'] = 'Pickup date cannot be in the past';
        redirect('user_dashboard.php');
    }
    
    if (strtotime($return_date) <= strtotime($pickup_date)) {
        $_SESSION['error'] = 'Return date must be after pickup date';
        redirect('user_dashboard.php');
    }
    
    // Get vehicle price
    $vehicle_query = "SELECT price_per_day FROM vehicles WHERE id = ? AND availability_status = 'available'";
    $stmt = mysqli_prepare($conn, $vehicle_query);
    mysqli_stmt_bind_param($stmt, "i", $vehicle_id);
    mysqli_stmt_execute($stmt);
    $vehicle_result = mysqli_stmt_get_result($stmt);
    
    if ($vehicle = mysqli_fetch_assoc($vehicle_result)) {
        $days = ceil((strtotime($return_date) - strtotime($pickup_date)) / (60 * 60 * 24));
        $total_price = $vehicle['price_per_day'] * $days;
        
        // Insert booking
        $insert_query = "INSERT INTO bookings (user_id, vehicle_id, pickup_location, drop_location, 
                         pickup_date, return_date, citizenship_id, license_number, total_price) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $insert_query);
        mysqli_stmt_bind_param($stmt, "iissssssd", $user_id, $vehicle_id, $pickup_location, $drop_location, 
                              $pickup_date, $return_date, $citizenship_id, $license_number, $total_price);
        
        if (mysqli_stmt_execute($stmt)) {
            $_SESSION['success'] = 'Booking successful! Your request is pending approval.';
        } else {
            $_SESSION['error'] = 'Booking failed. Please try again.';
        }
    } else {
        $_SESSION['error'] = 'Selected vehicle is not available';
    }
}

redirect('user_dashboard.php');
?>
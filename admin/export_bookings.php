<?php
require_once '../db.php';

if (!isAdminLoggedIn()) {
    die('Unauthorized');
}

// Get filters
$status = isset($_GET['status']) ? $_GET['status'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query
$query = "SELECT b.*, u.full_name, u.email, u.phone, v.vehicle_name, v.vehicle_type 
          FROM bookings b 
          JOIN users u ON b.user_id = u.id 
          JOIN vehicles v ON b.vehicle_id = v.id 
          WHERE 1=1";

if (!empty($status)) {
    $query .= " AND b.status = '$status'";
}
if (!empty($date_from)) {
    $query .= " AND b.pickup_date >= '$date_from'";
}
if (!empty($date_to)) {
    $query .= " AND b.return_date <= '$date_to'";
}
if (!empty($search)) {
    $search = mysqli_real_escape_string($conn, $search);
    $query .= " AND (u.full_name LIKE '%$search%' OR u.email LIKE '%$search%' OR v.vehicle_name LIKE '%$search%')";
}

$query .= " ORDER BY b.created_at DESC";

$result = mysqli_query($conn, $query);

// Set headers for CSV download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="bookings_export_' . date('Y-m-d') . '.csv"');

// Create output stream
$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'Booking ID',
    'User Name',
    'User Email',
    'User Phone',
    'Vehicle',
    'Vehicle Type',
    'Pickup Location',
    'Drop Location',
    'Pickup Date',
    'Return Date',
    'Duration (Days)',
    'Total Price',
    'Status',
    'Booked On'
]);

// Add data rows
while ($row = mysqli_fetch_assoc($result)) {
    $pickup = new DateTime($row['pickup_date']);
    $return = new DateTime($row['return_date']);
    $days = $pickup->diff($return)->days;
    
    fputcsv($output, [
        $row['id'],
        $row['full_name'],
        $row['email'],
        $row['phone'],
        $row['vehicle_name'],
        $row['vehicle_type'],
        $row['pickup_location'],
        $row['drop_location'],
        $row['pickup_date'],
        $row['return_date'],
        $days,
        $row['total_price'],
        $row['status'],
        $row['created_at']
    ]);
}

fclose($output);
exit();
?>
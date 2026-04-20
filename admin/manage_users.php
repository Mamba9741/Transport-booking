<?php
require_once '../db.php';

if (!isAdminLoggedIn()) {
    $_SESSION['error'] = 'Please login as admin';
    redirect('admin_login.php');
}

// Handle Delete User
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $user_id = mysqli_real_escape_string($conn, $_GET['delete']);
    
    // First, check if user exists
    $check_query = "SELECT id, full_name FROM users WHERE id = ?";
    $check_stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($check_stmt, "i", $user_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (mysqli_num_rows($check_result) > 0) {
        $user = mysqli_fetch_assoc($check_result);
        
        // Start transaction
        mysqli_begin_transaction($conn);
        
        try {
            // First delete related bookings (foreign key constraint)
            $delete_bookings = "DELETE FROM bookings WHERE user_id = ?";
            $bookings_stmt = mysqli_prepare($conn, $delete_bookings);
            mysqli_stmt_bind_param($bookings_stmt, "i", $user_id);
            mysqli_stmt_execute($bookings_stmt);
            
            // Then delete the user
            $delete_user = "DELETE FROM users WHERE id = ?";
            $user_stmt = mysqli_prepare($conn, $delete_user);
            mysqli_stmt_bind_param($user_stmt, "i", $user_id);
            mysqli_stmt_execute($user_stmt);
            
            if (mysqli_stmt_affected_rows($user_stmt) > 0) {
                mysqli_commit($conn);
                $_SESSION['success'] = 'User "' . $user['full_name'] . '" and all their bookings have been deleted successfully!';
            } else {
                throw new Exception("Failed to delete user");
            }
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $_SESSION['error'] = 'Failed to delete user: ' . $e->getMessage();
        }
    } else {
        $_SESSION['error'] = 'User not found';
    }
    
    redirect('manage_users.php');
}

// Handle Bulk Delete
if (isset($_POST['bulk_delete']) && isset($_POST['user_ids']) && is_array($_POST['user_ids'])) {
    $user_ids = array_map('intval', $_POST['user_ids']);
    $ids_string = implode(',', $user_ids);
    
    mysqli_begin_transaction($conn);
    
    try {
        // Delete related bookings
        $delete_bookings = "DELETE FROM bookings WHERE user_id IN ($ids_string)";
        mysqli_query($conn, $delete_bookings);
        
        // Delete users
        $delete_users = "DELETE FROM users WHERE id IN ($ids_string)";
        $result = mysqli_query($conn, $delete_users);
        
        if ($result && mysqli_affected_rows($conn) > 0) {
            mysqli_commit($conn);
            $_SESSION['success'] = count($user_ids) . ' users deleted successfully!';
        } else {
            throw new Exception("Failed to delete users");
        }
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $_SESSION['error'] = 'Failed to delete users: ' . $e->getMessage();
    }
    
    redirect('manage_users.php');
}

// Fetch all users with their booking counts
$users_query = "SELECT u.*, 
                (SELECT COUNT(*) FROM bookings WHERE user_id = u.id) as total_bookings,
                (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'pending') as pending_bookings,
                (SELECT COUNT(*) FROM bookings WHERE user_id = u.id AND status = 'approved') as approved_bookings
                FROM users u 
                ORDER BY u.created_at DESC";
$users = mysqli_query($conn, $users_query);

if (!$users) {
    die("Query failed: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .table-container {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 18px;
        }
        .badge-count {
            background: #e9ecef;
            color: #495057;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            margin-left: 5px;
        }
        .action-btns {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .btn-delete {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .btn-delete:hover {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220,53,69,0.3);
        }
        .btn-view {
            background: #17a2b8;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .btn-view:hover {
            background: #138496;
            transform: translateY(-2px);
        }
        .search-box {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 10px 15px;
            width: 300px;
            transition: all 0.3s;
        }
        .search-box:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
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
                            <a class="nav-link active text-white" href="manage_users.php">
                                <i class="fas fa-users me-2"></i>Manage Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_vehicles.php">
                                <i class="fas fa-car me-2"></i>Manage Vehicles
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-white" href="manage_bookings.php">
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
                        <i class="fas fa-users me-2 text-primary"></i>
                        Manage Users
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button class="btn btn-sm btn-outline-danger me-2" id="bulkDeleteBtn" onclick="confirmBulkDelete()">
                            <i class="fas fa-trash-alt me-1"></i>Bulk Delete
                        </button>
                        <input type="text" class="search-box" id="searchInput" placeholder="Search users...">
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
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Users</h6>
                                        <h3 class="mb-0"><?php echo mysqli_num_rows($users); ?></h3>
                                    </div>
                                    <i class="fas fa-users fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <?php 
                                mysqli_data_seek($users, 0);
                                $total_bookings = 0;
                                while($row = mysqli_fetch_assoc($users)) {
                                    $total_bookings += $row['total_bookings'];
                                }
                                mysqli_data_seek($users, 0);
                                ?>
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Bookings</h6>
                                        <h3 class="mb-0"><?php echo $total_bookings; ?></h3>
                                    </div>
                                    <i class="fas fa-calendar fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Users Table -->
                <div class="table-container">
                    <form method="POST" id="bulkDeleteForm">
                        <div class="table-responsive">
                            <table class="table table-hover" id="usersTable">
                                <thead class="table-light">
                                    <tr>
                                        <th width="50">
                                            <input type="checkbox" id="selectAll" onclick="toggleAll()">
                                        </th>
                                        <th>User</th>
                                        <th>Contact</th>
                                        <th>Documents</th>
                                        <th>Bookings</th>
                                        <th>Registered</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($users) > 0): ?>
                                        <?php while ($user = mysqli_fetch_assoc($users)): 
                                            $initial = strtoupper(substr($user['full_name'], 0, 1));
                                        ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="user_ids[]" value="<?php echo $user['id']; ?>" class="user-checkbox">
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="user-avatar me-3">
                                                            <?php echo $initial; ?>
                                                        </div>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                                            <br>
                                                            <small class="text-muted">ID: <?php echo $user['id']; ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <i class="fas fa-envelope text-primary me-1"></i>
                                                    <?php echo htmlspecialchars($user['email']); ?><br>
                                                    <i class="fas fa-phone text-success me-1"></i>
                                                    <?php echo htmlspecialchars($user['phone'] ?: 'N/A'); ?>
                                                </td>
                                                <td>
                                                    <?php if ($user['citizenship_id']): ?>
                                                        <span class="badge bg-info" title="Citizenship">
                                                            <i class="fas fa-id-card"></i> Yes
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">
                                                            <i class="fas fa-id-card"></i> No
                                                        </span>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($user['driving_license']): ?>
                                                        <span class="badge bg-info" title="Driving License">
                                                            <i class="fas fa-license"></i> Yes
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">
                                                            <i class="fas fa-license"></i> No
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="d-flex gap-1">
                                                        <span class="badge bg-primary" title="Total Bookings">
                                                            <?php echo $user['total_bookings']; ?> Total
                                                        </span>
                                                        <?php if ($user['pending_bookings'] > 0): ?>
                                                            <span class="badge bg-warning text-dark">
                                                                <?php echo $user['pending_bookings']; ?> Pending
                                                            </span>
                                                        <?php endif; ?>
                                                        <?php if ($user['approved_bookings'] > 0): ?>
                                                            <span class="badge bg-success">
                                                                <?php echo $user['approved_bookings']; ?> Approved
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <i class="fas fa-clock text-muted me-1"></i>
                                                    <?php echo date('M d, Y', strtotime($user['created_at'])); ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $user['total_bookings'] > 0 ? 'success' : 'secondary'; ?>">
                                                        <?php echo $user['total_bookings'] > 0 ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-btns">
                                                        <a href="user_details.php?id=<?php echo $user['id']; ?>" 
                                                           class="btn btn-sm btn-info" 
                                                           title="View Details">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <a href="?delete=<?php echo $user['id']; ?>" 
                                                           class="btn btn-sm btn-danger" 
                                                           onclick="return confirmDelete('<?php echo htmlspecialchars($user['full_name']); ?>', <?php echo $user['total_bookings']; ?>)"
                                                           title="Delete User">
                                                            <i class="fas fa-trash-alt"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4">
                                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                                <p class="text-muted">No users found</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                </div>
                
                <!-- User Stats -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">User Statistics</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="userChart" style="height: 300px;"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <button class="btn btn-outline-primary" onclick="exportToCSV()">
                                        <i class="fas fa-file-csv me-2"></i>Export Users to CSV
                                    </button>
                                    <button class="btn btn-outline-success" onclick="sendNewsletter()">
                                        <i class="fas fa-envelope me-2"></i>Send Newsletter
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Confirm delete with warning
        function confirmDelete(userName, bookingCount) {
            let message = `Are you sure you want to delete user "${userName}"?\n`;
            if (bookingCount > 0) {
                message += `⚠️ Warning: This user has ${bookingCount} booking(s) that will also be deleted!`;
            }
            return confirm(message);
        }
        
        // Confirm bulk delete
        function confirmBulkDelete() {
            const checkboxes = document.querySelectorAll('.user-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one user to delete');
                return false;
            }
            
            const message = `Are you sure you want to delete ${checkboxes.length} user(s)?\n⚠️ All their bookings will also be deleted!`;
            if (confirm(message)) {
                document.getElementById('bulkDeleteForm').submit();
            }
        }
        
        // Toggle all checkboxes
        function toggleAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.getElementsByClassName('user-checkbox');
            
            for (let checkbox of checkboxes) {
                checkbox.checked = selectAll.checked;
            }
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const table = document.getElementById('usersTable');
            const rows = table.getElementsByTagName('tr');
            
            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                const name = row.cells[1]?.textContent.toLowerCase() || '';
                const email = row.cells[2]?.textContent.toLowerCase() || '';
                
                if (name.includes(searchTerm) || email.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            }
        });
        
        // Export to CSV
        function exportToCSV() {
            const table = document.getElementById('usersTable');
            const rows = table.querySelectorAll('tr');
            const csv = [];
            
            for (let row of rows) {
                const rowData = [];
                const cells = row.querySelectorAll('td, th');
                
                for (let cell of cells) {
                    // Skip checkbox column
                    if (cell.querySelector('input[type="checkbox"]')) {
                        continue;
                    }
                    rowData.push('"' + cell.textContent.trim().replace(/"/g, '""') + '"');
                }
                
                if (rowData.length > 0) {
                    csv.push(rowData.join(','));
                }
            }
            
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'users_export.csv';
            a.click();
        }
        
        // Send newsletter (placeholder)
        function sendNewsletter() {
            alert('Newsletter feature coming soon!');
        }
        
        // Initialize chart
        document.addEventListener('DOMContentLoaded', function() {
            <?php
            mysqli_data_seek($users, 0);
            $active_users = 0;
            $inactive_users = 0;
            $with_documents = 0;
            $without_documents = 0;
            
            while($user = mysqli_fetch_assoc($users)) {
                if ($user['total_bookings'] > 0) {
                    $active_users++;
                } else {
                    $inactive_users++;
                }
                
                if ($user['citizenship_id'] || $user['driving_license']) {
                    $with_documents++;
                } else {
                    $without_documents++;
                }
            }
            ?>
            
            const ctx = document.getElementById('userChart').getContext('2d');
            new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: ['Active Users', 'Inactive Users', 'With Documents', 'Without Documents'],
                    datasets: [{
                        data: [<?php echo $active_users; ?>, <?php echo $inactive_users; ?>, 
                               <?php echo $with_documents; ?>, <?php echo $without_documents; ?>],
                        backgroundColor: ['#28a745', '#6c757d', '#17a2b8', '#dc3545'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>
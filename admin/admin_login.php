<?php
require_once '../db.php';

// Turn on error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (isAdminLoggedIn()) {
    redirect('admin/admin_dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = sanitize($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        // Debug: Check what's in the database
        $debug_query = "SELECT * FROM admin_users WHERE username = ?";
        $debug_stmt = mysqli_prepare($conn, $debug_query);
        mysqli_stmt_bind_param($debug_stmt, "s", $username);
        mysqli_stmt_execute($debug_stmt);
        $debug_result = mysqli_stmt_get_result($debug_stmt);
        
        if (mysqli_num_rows($debug_result) > 0) {
            $admin_data = mysqli_fetch_assoc($debug_result);
            
            // Debug information (remove in production)
            echo "<!-- Debug: User found in database -->";
            echo "<!-- Username: " . $admin_data['username'] . " -->";
            echo "<!-- Stored hash: " . $admin_data['password'] . " -->";
            
            // Verify password
            if (password_verify($password, $admin_data['password'])) {
                $_SESSION['admin_id'] = $admin_data['id'];
                $_SESSION['admin_username'] = $admin_data['username'];
                $_SESSION['success'] = 'Admin login successful!';
                redirect('admin/admin_dashboard.php');
            } else {
                // Check if password needs rehashing
                if (password_needs_rehash($admin_data['password'], PASSWORD_DEFAULT)) {
                    $new_hash = password_hash($password, PASSWORD_DEFAULT);
                    $update_query = "UPDATE admin_users SET password = ? WHERE id = ?";
                    $update_stmt = mysqli_prepare($conn, $update_query);
                    mysqli_stmt_bind_param($update_stmt, "si", $new_hash, $admin_data['id']);
                    mysqli_stmt_execute($update_stmt);
                    
                    // Try verification again
                    if (password_verify($password, $new_hash)) {
                        $_SESSION['admin_id'] = $admin_data['id'];
                        $_SESSION['admin_username'] = $admin_data['username'];
                        $_SESSION['success'] = 'Admin login successful! (Password rehashed)';
                        redirect('admin/admin_dashboard.php');
                    }
                }
                $error = 'Invalid password';
                echo "<!-- Debug: Password verification failed -->";
            }
        } else {
            $error = 'Admin user not found';
            echo "<!-- Debug: No user found with username: " . $username . " -->";
            
            // List all admin users for debugging (remove in production)
            $list_query = "SELECT username, email FROM admin_users";
            $list_result = mysqli_query($conn, $list_query);
            if (mysqli_num_rows($list_result) > 0) {
                echo "<!-- Available admin users: ";
                while ($user = mysqli_fetch_assoc($list_result)) {
                    echo $user['username'] . " (" . $user['email'] . "), ";
                }
                echo " -->";
            } else {
                echo "<!-- No admin users found in database -->";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Transport Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }
        .login-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
            padding: 30px;
            text-align: center;
        }
        .login-header i {
            font-size: 3rem;
            margin-bottom: 15px;
        }
        .login-body {
            padding: 40px;
        }
        .form-control {
            height: 50px;
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 10px 15px;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: none;
        }
        .btn-login {
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            font-weight: 600;
            transition: transform 0.3s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .debug-info {
            background: #f8f9fa;
            border-left: 4px solid #17a2b8;
            padding: 15px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="card login-card">
                        <div class="login-header">
                            <i class="fas fa-shield-alt"></i>
                            <h4 class="mb-0">Admin Login</h4>
                            <p class="mb-0 mt-2">Access your dashboard</p>
                        </div>
                        <div class="login-body">
                            <?php if (isset($_SESSION['error'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-circle me-2"></i>
                                    <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($error)): ?>
                                <div class="alert alert-danger">
                                    <i class="fas fa-exclamation-circle me-2"></i>
                                    <?php echo $error; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Debug info - remove in production -->
                           
                            
                            <form action="" method="POST">
                                <div class="mb-3">
                                    <label for="username" class="form-label">Username</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-0">
                                            <i class="fas fa-user text-primary"></i>
                                        </span>
                                        <input type="text" class="form-control" id="username" name="username" 
                                               placeholder="Enter username" required>
                                    </div>
                                </div>
                                <div class="mb-4">
                                    <label for="password" class="form-label">Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-0">
                                            <i class="fas fa-lock text-primary"></i>
                                        </span>
                                        <input type="password" class="form-control" id="password" name="password" 
                                               placeholder="Enter password" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-login w-100">
                                    <i class="fas fa-sign-in-alt me-2"></i>Login
                                </button>
                            </form>
                            
                            <div class="text-center mt-4">
                                <a href="../index.php" class="text-decoration-none">
                                    <i class="fas fa-arrow-left me-1"></i>Back to Home
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
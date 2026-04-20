<?php
require_once 'db.php';

// Turn on error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!DOCTYPE html>
<html>
<head>
    <title>Force Admin Fix</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    <style>
        body { padding: 20px; background: #f8f9fa; }
        .container { max-width: 800px; margin: 0 auto; }
        .card { border: none; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .card-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 10px 10px 0 0 !important; }
        .success { color: green; }
        .error { color: red; }
    </style>
</head>
<body>
    <div class='container'>";

echo "<div class='card'>";
echo "<div class='card-header'><h3>🔧 Force Admin Password Reset</h3></div>";
echo "<div class='card-body'>";

// Method 1: Direct SQL update with exact hash we know works
echo "<h4>Method 1: Direct SQL Update</h4>";

// This is a known working hash for 'admin123'
$known_hash = password_hash('admin123', PASSWORD_DEFAULT);

// Update admin password directly
$sql = "UPDATE admin_users SET password = ? WHERE username = 'admin' OR email = 'admin@transport.com'";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "s", $known_hash);

if (mysqli_stmt_execute($stmt)) {
    $affected = mysqli_stmt_affected_rows($stmt);
    if ($affected > 0) {
        echo "<p class='success'>✅ Direct update successful! Password for 'admin' has been reset.</p>";
    } else {
        echo "<p class='warning'>⚠️ No admin user found with username 'admin'. Creating new admin...</p>";
        
        // Create new admin
        $insert = "INSERT INTO admin_users (username, password, email) VALUES (?, ?, ?)";
        $insert_stmt = mysqli_prepare($conn, $insert);
        mysqli_stmt_bind_param($insert_stmt, "sss", $username, $known_hash, $email);
        
        $username = 'admin';
        $email = 'admin@transport.com';
        
        if (mysqli_stmt_execute($insert_stmt)) {
            echo "<p class='success'>✅ New admin created successfully!</p>";
        } else {
            echo "<p class='error'>❌ Failed to create admin: " . mysqli_error($conn) . "</p>";
        }
    }
} else {
    echo "<p class='error'>❌ Update failed: " . mysqli_error($conn) . "</p>";
}

echo "<hr>";

// Method 2: Verify the password
echo "<h4>Method 2: Verification Test</h4>";

$test_query = "SELECT * FROM admin_users WHERE username = 'admin'";
$test_result = mysqli_query($conn, $test_query);

if (mysqli_num_rows($test_result) > 0) {
    $admin = mysqli_fetch_assoc($test_result);
    echo "<p>Found admin user: <strong>" . $admin['username'] . "</strong></p>";
    
    if (password_verify('admin123', $admin['password'])) {
        echo "<p class='success'>✅ Password 'admin123' verifies correctly! Login should work now.</p>";
    } else {
        echo "<p class='error'>❌ Password verification failed. Hash: " . $admin['password'] . "</p>";
        
        // Force set a new hash
        $new_hash = password_hash('admin123', PASSWORD_DEFAULT);
        $force_update = "UPDATE admin_users SET password = ? WHERE id = ?";
        $force_stmt = mysqli_prepare($conn, $force_update);
        mysqli_stmt_bind_param($force_stmt, "si", $new_hash, $admin['id']);
        
        if (mysqli_stmt_execute($force_stmt)) {
            echo "<p class='success'>✅ Password hash forcefully updated! Try logging in now.</p>";
            
            // Verify again
            if (password_verify('admin123', $new_hash)) {
                echo "<p class='success'>✅ New hash verified working!</p>";
            }
        }
    }
} else {
    echo "<p class='error'>❌ No admin user found with username 'admin'</p>";
    
    // Create admin
    $new_hash = password_hash('admin123', PASSWORD_DEFAULT);
    $create = "INSERT INTO admin_users (username, password, email) VALUES ('admin', ?, 'admin@transport.com')";
    $create_stmt = mysqli_prepare($conn, $create);
    mysqli_stmt_bind_param($create_stmt, "s", $new_hash);
    
    if (mysqli_stmt_execute($create_stmt)) {
        echo "<p class='success'>✅ Admin user created successfully!</p>";
    } else {
        echo "<p class='error'>❌ Failed to create admin: " . mysqli_error($conn) . "</p>";
    }
}

echo "<hr>";

// Show all admin users
echo "<h4>Current Admin Users:</h4>";
$all_admins = mysqli_query($conn, "SELECT id, username, email, password, created_at FROM admin_users");
if (mysqli_num_rows($all_admins) > 0) {
    echo "<table class='table table-bordered'>";
    echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Password Hash (first 30 chars)</th><th>Created</th></tr>";
    while ($row = mysqli_fetch_assoc($all_admins)) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['username'] . "</td>";
        echo "<td>" . $row['email'] . "</td>";
        echo "<td><code>" . substr($row['password'], 0, 30) . "...</code></td>";
        echo "<td>" . $row['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No admin users found.</p>";
}

echo "<div class='alert alert-info mt-3'>";
echo "<strong>Login Credentials:</strong><br>";
echo "Username: <strong>admin</strong><br>";
echo "Password: <strong>admin123</strong><br>";
echo "</div>";

echo "<a href='admin/admin_login.php' class='btn btn-primary'>Go to Admin Login</a>";
echo " ";
echo "<a href='check_admin.php' class='btn btn-secondary'>Check Admin Status</a>";

echo "</div></div></div></body></html>";
?>
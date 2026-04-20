<?php
require_once 'db.php';

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Fetch available vehicles with error handling
$query = "SELECT * FROM vehicles WHERE availability_status = 'available' ORDER BY created_at DESC LIMIT 6";
$result = mysqli_query($conn, $query);

// Check if query failed
if (!$result) {
    // Log error (in production, log to file instead of displaying)
    error_log("Database query failed: " . mysqli_error($conn));
    $vehicles = [];
} else {
    $vehicles = mysqli_fetch_all($result, MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transport Booking System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .vehicle-img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            background-color: #f8f9fa;
        }
        .vehicle-placeholder {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, #4155ea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h1 class="display-4 fw-bold">Book Your Ride</h1>
                    <p class="lead">Choose from our wide range of vehicles for your journey. Easy booking, secure payments, and 24/7 support.</p>
                    <?php if (!isLoggedIn()): ?>
                        <a href="register.php" class="btn btn-primary btn-lg me-2">Get Started</a>
                        <a href="login.php" class="btn btn-outline-primary btn-lg">Login</a>
                    <?php else: ?>
                        <a href="user_dashboard.php" class="btn btn-primary btn-lg">Go to Dashboard</a>
                    <?php endif; ?>
                </div>
                <div class="col-lg-6">
                    <div class="hero-image text-center">
                        <i class="fas fa-car-side fa-10x text-white"></i>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Featured Vehicles -->
    <section class="featured-vehicles py-5">
        <div class="container">
            <h2 class="text-center mb-5">Featured Vehicles</h2>
            <div class="row">
                <?php if (!empty($vehicles)): ?>
                    <?php foreach ($vehicles as $vehicle): ?>
                        <div class="col-md-4 mb-4">
                            <div class="card vehicle-card h-100">
                                <?php if (!empty($vehicle['image_path']) && file_exists($vehicle['image_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($vehicle['image_path']); ?>" 
                                         class="card-img-top vehicle-img" 
                                         alt="<?php echo htmlspecialchars($vehicle['vehicle_name']); ?>">
                                <?php else: ?>
                                    <div class="vehicle-placeholder">
                                        <i class="fas fa-car"></i>
                                    </div>
                                <?php endif; ?>
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($vehicle['vehicle_name']); ?></h5>
                                    <p class="card-text">
                                        <strong>Type:</strong> <?php echo htmlspecialchars($vehicle['vehicle_type']); ?><br>
                                        <strong>Price:</strong> Rs.<?php echo number_format($vehicle['price_per_day'], 2); ?>/day
                                    </p>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="badge bg-<?php echo $vehicle['availability_status'] == 'available' ? 'success' : 'danger'; ?>">
                                            <?php echo ucfirst($vehicle['availability_status']); ?>
                                        </span>
                                        <?php if (isLoggedIn()): ?>
                                            <a href="user_dashboard.php?book=<?php echo $vehicle['id']; ?>" class="btn btn-primary btn-sm">Book Now</a>
                                        <?php else: ?>
                                            <a href="login.php" class="btn btn-outline-primary btn-sm">Login to Book</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-12">
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle me-2"></i>
                            No vehicles available at the moment. Please check back later.
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features py-5 bg-light">
        <div class="container">
            <h2 class="text-center mb-5">Why Choose Us</h2>
            <div class="row g-4">
                <div class="col-md-3 col-sm-6">
                    <div class="feature-box text-center p-4">
                        <i class="fas fa-car fa-3x text-primary mb-3"></i>
                        <h4>Wide Selection</h4>
                        <p class="text-muted">Choose from various vehicle types</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="feature-box text-center p-4">
                        <i class="fas fa-tag fa-3x text-primary mb-3"></i>
                        <h4>Best Prices</h4>
                        <p class="text-muted">Competitive rates and no hidden fees</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="feature-box text-center p-4">
                        <i class="fas fa-clock fa-3x text-primary mb-3"></i>
                        <h4>24/7 Support</h4>
                        <p class="text-muted">Round-the-clock customer service</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="feature-box text-center p-4">
                        <i class="fas fa-shield-alt fa-3x text-primary mb-3"></i>
                        <h4>Secure Booking</h4>
                        <p class="text-muted">Safe and encrypted transactions</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- How It Works -->
    <section class="how-it-works py-5">
        <div class="container">
            <h2 class="text-center mb-5">How It Works</h2>
            <div class="row">
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="step-box text-center">
                        <div class="step-number bg-primary text-white rounded-circle mx-auto mb-3">1</div>
                        <h5>Register Account</h5>
                        <p class="text-muted">Create your free account</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="step-box text-center">
                        <div class="step-number bg-primary text-white rounded-circle mx-auto mb-3">2</div>
                        <h5>Choose Vehicle</h5>
                        <p class="text-muted">Select from our fleet</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="step-box text-center">
                        <div class="step-number bg-primary text-white rounded-circle mx-auto mb-3">3</div>
                        <h5>Make Booking</h5>
                        <p class="text-muted">Fill in your details</p>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6 mb-4">
                    <div class="step-box text-center">
                        <div class="step-number bg-primary text-white rounded-circle mx-auto mb-3">4</div>
                        <h5>Enjoy Ride</h5>
                        <p class="text-muted">Pick up and go</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php include 'footer.php'; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/script.js"></script>
</body>
</html>
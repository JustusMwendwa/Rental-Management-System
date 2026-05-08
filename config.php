<?php
session_start();

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'rental_system');

// M-Pesa details
define('MPESA_PAYBILL', '174379');
define('MPESA_PHONE', '0748945594');

// Site configuration
define('SITE_NAME', 'RentManager');
define('SITE_URL', 'http://localhost/rental_system');
define('UPLOAD_PATH', __DIR__ . '/uploads/');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to handle special characters
$conn->set_charset("utf8mb4");

// Create uploads directory if it doesn't exist
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0777, true);
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

// Function to get user role
function getUserRole() {
    return $_SESSION['user_type'] ?? null;
}

// Function to check if user is landlord
function isLandlord() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'landlord';
}

// Function to check if user is tenant
function isTenant() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'tenant';
}

// Function to redirect with message
function redirect($url, $message = null, $type = 'success') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: $url");
    exit();
}

// Function to display flash messages
function displayFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'success';
        unset($_SESSION['flash_message']);
        unset($_SESSION['flash_type']);
        return "<div class='alert alert-$type alert-dismissible fade show' role='alert'>
                $message
                <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                </div>";
    }
    return '';
}

// Function to sanitize input
function sanitize($data) {
    global $conn;
    return mysqli_real_escape_string($conn, htmlspecialchars(trim($data)));
}

// Function to safely execute query and return result
function safeQuery($sql) {
    global $conn;
    $result = $conn->query($sql);
    if ($result === false) {
        error_log("SQL Error: " . $conn->error . " in query: " . $sql);
        return false;
    }
    return $result;
}

// Function to get single row safely
function getSingleRow($sql) {
    $result = safeQuery($sql);
    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    return null;
}

// Function to get multiple rows safely
function getRows($sql) {
    $result = safeQuery($sql);
    $rows = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

// Function to check if tenant has active rental
function hasActiveRental($user_id) {
    $result = safeQuery("SELECT id FROM rentals WHERE tenant_id = $user_id AND status = 'active'");
    return $result && $result->num_rows > 0;
}

// Function to get tenant's active rental with error handling
function getActiveRental($user_id) {
    return getSingleRow("
        SELECT r.*, p.title as property_name, p.address, p.image_path, p.price as rent_amount
        FROM rentals r 
        JOIN properties p ON r.property_id = p.id 
        WHERE r.tenant_id = $user_id AND r.status = 'active'
    ");
}

// Function to create notification
function createNotification($user_id, $type, $title, $message, $link = null) {
    global $conn;
    $type = sanitize($type);
    $title = sanitize($title);
    $message = sanitize($message);
    $link = $link ? "'" . sanitize($link) . "'" : "NULL";
    
    $sql = "INSERT INTO notifications (user_id, type, title, message, link) 
            VALUES ($user_id, '$type', '$title', '$message', $link)";
    return $conn->query($sql);
}

// Function to redirect based on role
function redirectToDashboard() {
    if (!isLoggedIn()) {
        redirect('index.php');
    }
    
    if (isLandlord()) {
        redirect('dashboard.php');
    } else {
        redirect('tenant-dashboard.php');
    }
}

// Function to check if tenant has access to a specific property
function canAccessProperty($tenant_id, $property_id) {
    $result = safeQuery("
        SELECT id FROM rentals 
        WHERE tenant_id = $tenant_id AND property_id = $property_id AND status = 'active'
    ");
    return $result && $result->num_rows > 0;
}

// Function to check for overdue payments and send reminders
function checkOverduePayments() {
    global $conn;
    $today = date('Y-m-d');
    
    // Get payments that are overdue
    $overdue = safeQuery("
        SELECT p.*, r.tenant_id, r.landlord_id, u.name as tenant_name, u.email 
        FROM payments p
        JOIN rentals r ON p.rental_id = r.id
        JOIN users u ON r.tenant_id = u.id
        WHERE p.status = 'pending' AND p.due_date < '$today'
    ");
    
    if ($overdue && $overdue->num_rows > 0) {
        while ($payment = $overdue->fetch_assoc()) {
            // Update status to overdue
            safeQuery("UPDATE payments SET status = 'overdue' WHERE id = {$payment['id']}");
            
            // Create notification for tenant
            createNotification(
                $payment['tenant_id'],
                'payment_reminder',
                'Payment Overdue',
                "Your rent payment of KSh " . number_format($payment['amount'], 2) . " for " . date('F Y', strtotime($payment['due_date'])) . " is overdue. Please pay immediately to avoid penalties.",
                'make-payment.php'
            );
            
            // Create notification for landlord
            createNotification(
                $payment['landlord_id'],
                'payment_reminder',
                'Payment Overdue - Action Required',
                "Tenant {$payment['tenant_name']} has an overdue payment of KSh " . number_format($payment['amount'], 2),
                'payments.php'
            );
        }
    }
}

// Run overdue check (you can set up a cron job for this)
// checkOverduePayments();
?>
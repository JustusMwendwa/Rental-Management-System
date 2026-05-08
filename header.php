<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo defined('SITE_NAME') ? SITE_NAME : 'RentManager'; ?> - Rental Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Inter', sans-serif;
        }
        
        :root {
            --primary-color: #2563eb;
            --secondary-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
            --dark-color: #1f2937;
            --light-color: #f9fafb;
        }
        
        body {
            background-color: #f3f4f6;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--dark-color) 0%, #374151 100%);
            padding: 1rem 0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
            color: white !important;
            letter-spacing: -0.5px;
        }
        
        .navbar-brand i {
            color: var(--secondary-color);
            margin-right: 0.5rem;
        }
        
        .nav-link {
            color: rgba(255,255,255,0.9) !important;
            font-weight: 500;
            padding: 0.5rem 1rem !important;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white !important;
        }
        
        .nav-link.active {
            background: var(--primary-color);
            color: white !important;
        }
        
        .dropdown-menu {
            border: none;
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
            border-radius: 12px;
            padding: 0.5rem;
        }
        
        .dropdown-item {
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-weight: 500;
        }
        
        .dropdown-item i {
            margin-right: 0.5rem;
            width: 1.2rem;
            color: var(--primary-color);
        }
        
        .dropdown-item:hover {
            background: var(--light-color);
        }
        
        .notification-badge {
            position: absolute;
            top: 0;
            right: 0;
            background: var(--danger-color);
            color: white;
            border-radius: 20px;
            padding: 0.2rem 0.5rem;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .navbar-toggler {
            border: none;
            padding: 0.5rem;
        }
        
        .navbar-toggler:focus {
            box-shadow: none;
        }
        
        .navbar-toggler-icon {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba(255, 255, 255, 0.9)' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
        }
        
        .main-content {
            min-height: calc(100vh - 76px);
            padding: 2rem 0;
        }
        
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
        }
        
        .btn-primary {
            background: var(--primary-color);
            border: none;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.3s;
        }
        
        .btn-primary:hover {
            background: #1d4ed8;
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.3);
        }
        
        .btn-success {
            background: var(--secondary-color);
            border: none;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            border-radius: 12px;
        }
        
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-available { background: #d1fae5; color: #065f46; }
        .status-occupied { background: #dbeafe; color: #1e40af; }
        .status-maintenance { background: #fed7aa; color: #92400e; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-verified { background: #d1fae5; color: #065f46; }
        .status-overdue { background: #fee2e2; color: #991b1b; }
        .status-emergency { background: #dc2626; color: white; }
        
        .property-card {
            height: 100%;
        }
        
        .property-card img {
            height: 200px;
            object-fit: cover;
            border-top-left-radius: 16px;
            border-top-right-radius: 16px;
        }
        
        .price-tag {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--primary-color);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 30px;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .featured-badge {
            position: absolute;
            top: 1rem;
            left: 1rem;
            background: var(--warning-color);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .footer {
            background: var(--dark-color);
            color: white;
            padding: 3rem 0 1.5rem;
            margin-top: 3rem;
        }
        
        .footer a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: color 0.3s;
        }
        
        .footer a:hover {
            color: white;
        }
        
        @media (max-width: 768px) {
            .navbar-collapse {
                background: var(--dark-color);
                padding: 1rem;
                border-radius: 12px;
                margin-top: 1rem;
            }
            
            .nav-link {
                padding: 0.75rem !important;
            }
            
            .property-card img {
                height: 180px;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-building"></i> <?php echo defined('SITE_NAME') ? SITE_NAME : 'RentManager'; ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <!-- Public Navigation - Visible to everyone -->
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'index.php' ? 'active' : ''; ?>" href="index.php">
                            <i class="bi bi-house-door"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'properties.php' ? 'active' : ''; ?>" href="properties.php">
                            <i class="bi bi-building"></i> Properties
                        </a>
                    </li>
                    <?php if (!isLoggedIn()): ?>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'register.php' ? 'active' : ''; ?>" href="register.php">
                            <i class="bi bi-person-plus"></i> Register
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page == 'login.php' ? 'active' : ''; ?>" href="login.php">
                            <i class="bi bi-box-arrow-in-right"></i> Login
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
                
                <!-- User Specific Navigation - Only shown when logged in -->
                <?php if (isLoggedIn()): 
                    $user_role = getUserRole();
                    $user_id = $_SESSION['user_id'];
                    
                    // Get unread notifications count safely
                    $unread_query = safeQuery("SELECT COUNT(*) as count FROM notifications WHERE user_id = $user_id AND is_read = 0");
                    $unread = $unread_query ? $unread_query->fetch_assoc() : ['count' => 0];
                ?>
                
                <ul class="navbar-nav ms-auto">
                    <!-- LANDLORD NAVIGATION - Only visible to landlords -->
                    <?php if ($user_role == 'landlord'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                                <i class="bi bi-speedometer2"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'manage-properties.php' ? 'active' : ''; ?>" href="manage-properties.php">
                                <i class="bi bi-gear"></i> My Properties
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'applications.php' ? 'active' : ''; ?>" href="applications.php">
                                <i class="bi bi-file-text"></i> Applications
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'payments.php' ? 'active' : ''; ?>" href="payments.php">
                                <i class="bi bi-cash"></i> Payments
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'tenants.php' ? 'active' : ''; ?>" href="tenants.php">
                                <i class="bi bi-people"></i> Tenants
                            </a>
                        </li>
                    
                    <!-- TENANT NAVIGATION - Only visible to tenants -->
                    <?php elseif ($user_role == 'tenant'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'tenant-dashboard.php' ? 'active' : ''; ?>" href="tenant-dashboard.php">
                                <i class="bi bi-speedometer2"></i> My Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'make-payment.php' ? 'active' : ''; ?>" href="make-payment.php">
                                <i class="bi bi-cash"></i> Pay Rent
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'payment-history.php' ? 'active' : ''; ?>" href="payment-history.php">
                                <i class="bi bi-clock-history"></i> Payment History
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'maintenance.php' ? 'active' : ''; ?>" href="maintenance.php">
                                <i class="bi bi-tools"></i> Maintenance
                            </a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Notifications - Common for both roles -->
                    <li class="nav-item dropdown">
                        <a class="nav-link position-relative" href="#" id="notificationDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-bell"></i>
                            <?php if (($unread['count'] ?? 0) > 0): ?>
                                <span class="notification-badge"><?php echo $unread['count']; ?></span>
                            <?php endif; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" style="width: 300px;">
                            <?php
                            $notifications = getRows("
                                SELECT * FROM notifications 
                                WHERE user_id = $user_id 
                                ORDER BY created_at DESC 
                                LIMIT 5
                            ");
                            
                            if (!empty($notifications)):
                                foreach($notifications as $notif):
                            ?>
                                <li>
                                    <a class="dropdown-item <?php echo !($notif['is_read'] ?? 0) ? 'fw-bold' : ''; ?>" href="<?php echo $notif['link'] ?? '#'; ?>">
                                        <small class="text-muted"><?php echo date('M d, H:i', strtotime($notif['created_at'])); ?></small><br>
                                        <?php echo htmlspecialchars($notif['title'] ?? 'Notification'); ?>
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                            <?php 
                                endforeach;
                            else:
                            ?>
                                <li><a class="dropdown-item text-muted" href="#">No notifications</a></li>
                            <?php endif; ?>
                            <li><a class="dropdown-item text-center text-primary" href="notifications.php">View All</a></li>
                        </ul>
                    </li>
                    
                    <!-- User Menu - Common for both roles -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="settings.php"><i class="bi bi-gear"></i> Settings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    
    <div class="main-content">
        <div class="container">
            <?php echo displayFlashMessage(); ?>
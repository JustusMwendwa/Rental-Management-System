<?php
require_once 'config.php';

// Check if user is logged in and is tenant
if (!isLoggedIn()) {
    redirect('login.php?type=tenant', 'Please login to access your dashboard', 'warning');
}

if (!isTenant()) {
    redirect('dashboard.php', 'Access denied. This area is for tenants only.', 'danger');
}

$tenant_id = $_SESSION['user_id'];
$rental = getActiveRental($tenant_id);

// Get payment statistics with error handling
$payments_stats = getSingleRow("
    SELECT 
        COUNT(*) as total_payments,
        SUM(CASE WHEN status = 'verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue,
        COALESCE(SUM(CASE WHEN status = 'verified' THEN amount ELSE 0 END), 0) as total_paid
    FROM payments p
    JOIN rentals r ON p.rental_id = r.id
    WHERE r.tenant_id = $tenant_id
");

// Get maintenance requests count
$maintenance_stats = getSingleRow("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
    FROM maintenance_requests 
    WHERE tenant_id = $tenant_id
");

// Get upcoming payment
$next_payment = getSingleRow("
    SELECT p.*, r.rent_amount 
    FROM payments p
    JOIN rentals r ON p.rental_id = r.id
    WHERE r.tenant_id = $tenant_id AND p.status IN ('pending', 'overdue')
    ORDER BY p.due_date ASC
    LIMIT 1
");

// Get recent payments
$recent_payments = getRows("
    SELECT p.*, r.rent_amount 
    FROM payments p
    JOIN rentals r ON p.rental_id = r.id
    WHERE r.tenant_id = $tenant_id 
    ORDER BY p.created_at DESC 
    LIMIT 5
");

// Get recent maintenance requests
$recent_requests = getRows("
    SELECT * FROM maintenance_requests 
    WHERE tenant_id = $tenant_id 
    ORDER BY 
        CASE priority 
            WHEN 'emergency' THEN 1 
            WHEN 'high' THEN 2 
            WHEN 'medium' THEN 3 
            WHEN 'low' THEN 4 
        END,
        created_at DESC 
    LIMIT 3
");

// Get unread notifications count
$unread_notifications = getSingleRow("
    SELECT COUNT(*) as count FROM notifications 
    WHERE user_id = $tenant_id AND is_read = 0
");
?>

<?php include 'header.php'; ?>

<?php if (!$rental): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i>
        You don't have an active rental. <a href="properties.php" class="alert-link">Browse available properties</a> to apply.
    </div>
<?php endif; ?>

<!-- Welcome Section -->
<div class="row mb-4">
    <div class="col-md-8">
        <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h2>
        <p class="text-muted">Here's what's happening with your rental</p>
    </div>
    <div class="col-md-4 text-md-end">
        <?php if ($rental): ?>
            <a href="make-payment.php" class="btn btn-primary">
                <i class="bi bi-cash"></i> Pay Rent Now
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- Stats Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Verified Payments</h6>
                        <h3 class="mb-0"><?php echo intval($payments_stats['verified'] ?? 0); ?></h3>
                    </div>
                    <i class="bi bi-check-circle display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-warning text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Pending</h6>
                        <h3 class="mb-0"><?php echo intval($payments_stats['pending'] ?? 0); ?></h3>
                    </div>
                    <i class="bi bi-clock-history display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-danger text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Overdue</h6>
                        <h3 class="mb-0"><?php echo intval($payments_stats['overdue'] ?? 0); ?></h3>
                    </div>
                    <i class="bi bi-exclamation-triangle display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-info text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Maintenance</h6>
                        <h3 class="mb-0"><?php echo intval($maintenance_stats['pending'] ?? 0); ?></h3>
                        <small>pending</small>
                    </div>
                    <i class="bi bi-tools display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($rental): ?>
<!-- Active Rental Details -->
<div class="row">
    <div class="col-md-8">
        <div class="card mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-house-door"></i> Your Current Rental</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-5">
                        <?php if (!empty($rental['image_path']) && file_exists($rental['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($rental['image_path']); ?>" class="img-fluid rounded" alt="Property" style="height: 200px; width: 100%; object-fit: cover;">
                        <?php else: ?>
                            <div class="bg-light rounded d-flex align-items-center justify-content-center" style="height: 200px;">
                                <i class="bi bi-building display-1 text-muted"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-7">
                        <h4><?php echo htmlspecialchars($rental['property_name'] ?? 'N/A'); ?></h4>
                        <p class="text-muted">
                            <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($rental['address'] ?? 'Address not available'); ?>
                        </p>
                        
                        <div class="row mt-3">
                            <div class="col-6">
                                <strong>Monthly Rent:</strong><br>
                                <span class="h4 text-primary">KSh <?php echo number_format($rental['rent_amount'] ?? 0, 2); ?></span>
                            </div>
                            <div class="col-6">
                                <strong>Lease Period:</strong><br>
                                <?php 
                                if (!empty($rental['lease_start']) && !empty($rental['lease_end'])) {
                                    echo date('d M Y', strtotime($rental['lease_start'])) . ' - ' . date('d M Y', strtotime($rental['lease_end']));
                                } else {
                                    echo 'Not specified';
                                }
                                ?>
                            </div>
                        </div>
                        
                        <hr>
                        
                        <div class="d-flex gap-2">
                            <a href="make-payment.php" class="btn btn-primary">
                                <i class="bi bi-cash"></i> Pay Rent
                            </a>
                            <a href="maintenance.php" class="btn btn-warning">
                                <i class="bi bi-tools"></i> Report Issue
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Payments -->
        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-clock-history"></i> Recent Payments</h5>
                <a href="payment-history.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($recent_payments)): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Month</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($recent_payments as $payment): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                                    <td><?php echo date('F Y', strtotime($payment['due_date'])); ?></td>
                                    <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $payment['status']; ?>">
                                            <?php echo ucfirst($payment['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="text-muted text-center mb-0">No payment records found</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="col-md-4">
        <!-- Next Payment Due -->
        <?php if ($next_payment): ?>
        <div class="card mb-4 border-<?php echo ($next_payment['status'] ?? '') == 'overdue' ? 'danger' : 'warning'; ?>">
            <div class="card-header bg-<?php echo ($next_payment['status'] ?? '') == 'overdue' ? 'danger' : 'warning'; ?> text-white">
                <h5 class="mb-0">Payment Due</h5>
            </div>
            <div class="card-body">
                <div class="text-center">
                    <h6><?php echo isset($next_payment['due_date']) ? date('F Y', strtotime($next_payment['due_date'])) : 'N/A'; ?></h6>
                    <h3 class="text-<?php echo ($next_payment['status'] ?? '') == 'overdue' ? 'danger' : 'warning'; ?> mb-3">
                        KSh <?php echo number_format($next_payment['amount'] ?? 0, 2); ?>
                    </h3>
                    <p class="text-muted">Due by: <?php echo isset($next_payment['due_date']) ? date('d M Y', strtotime($next_payment['due_date'])) : 'N/A'; ?></p>
                    <a href="make-payment.php" class="btn btn-primary w-100">Pay Now</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Recent Maintenance -->
        <div class="card mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-tools"></i> Recent Requests</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($recent_requests)): ?>
                    <?php foreach($recent_requests as $req): ?>
                    <div class="mb-3 pb-2 border-bottom">
                        <div class="d-flex justify-content-between">
                            <h6 class="mb-1"><?php echo htmlspecialchars($req['title'] ?? 'N/A'); ?></h6>
                            <span class="badge bg-<?php 
                                echo ($req['status'] ?? '') == 'pending' ? 'warning' : 
                                    (($req['status'] ?? '') == 'in_progress' ? 'info' : 
                                    (($req['status'] ?? '') == 'completed' ? 'success' : 'secondary')); 
                            ?>">
                                <?php echo str_replace('_', ' ', ucfirst($req['status'] ?? 'pending')); ?>
                            </span>
                        </div>
                        <small class="text-muted"><?php echo isset($req['created_at']) ? date('d M Y', strtotime($req['created_at'])) : 'N/A'; ?></small>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted text-center mb-0">No maintenance requests</p>
                <?php endif; ?>
                
                <a href="maintenance.php" class="btn btn-outline-primary w-100 mt-3">
                    <i class="bi bi-plus-circle"></i> New Request
                </a>
            </div>
        </div>
        
        <!-- Quick Links -->
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0">Quick Links</h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="profile.php" class="btn btn-outline-primary">
                        <i class="bi bi-person"></i> My Profile
                    </a>
                    <a href="payment-history.php" class="btn btn-outline-primary">
                        <i class="bi bi-clock-history"></i> Payment History
                    </a>
                    <a href="maintenance.php" class="btn btn-outline-primary">
                        <i class="bi bi-tools"></i> Maintenance Requests
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>
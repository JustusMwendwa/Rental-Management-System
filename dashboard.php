<?php
require_once 'config.php';

// Check if user is logged in and is landlord
if (!isLoggedIn()) {
    redirect('login.php?type=landlord', 'Please login to access the dashboard', 'warning');
}

if (!isLandlord()) {
    redirect('tenant-dashboard.php', 'Access denied. This area is for landlords only.', 'danger');
}

$landlord_id = $_SESSION['user_id'];

// Get statistics with error handling
$properties_stats = getSingleRow("SELECT COUNT(*) as total FROM properties WHERE landlord_id = $landlord_id");
$properties_count = $properties_stats['total'] ?? 0;

$tenants_stats = getSingleRow("
    SELECT COUNT(DISTINCT t.id) as total 
    FROM tenants t 
    JOIN properties p ON t.property_id = p.id 
    WHERE p.landlord_id = $landlord_id
");
$tenants_count = $tenants_stats['total'] ?? 0;

$payments_stats = getSingleRow("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN status='overdue' THEN 1 ELSE 0 END) as overdue
    FROM payments p 
    JOIN properties pr ON p.property_id = pr.id 
    WHERE pr.landlord_id = $landlord_id
");

$revenue_stats = getSingleRow("
    SELECT COALESCE(SUM(amount), 0) as total 
    FROM payments p 
    JOIN properties pr ON p.property_id = pr.id 
    WHERE pr.landlord_id = $landlord_id AND status='verified'
");

$applications_stats = getSingleRow("
    SELECT COUNT(*) as total,
           SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending
    FROM applications a
    JOIN properties p ON a.property_id = p.id
    WHERE p.landlord_id = $landlord_id
");

// Get recent payments
$recent_payments = getRows("
    SELECT p.*, t.name as tenant_name, pr.name as property_name 
    FROM payments p 
    JOIN tenants t ON p.tenant_id = t.id 
    JOIN properties pr ON p.property_id = pr.id 
    WHERE pr.landlord_id = $landlord_id 
    ORDER BY p.created_at DESC 
    LIMIT 5
");

// Get recent applications
$recent_applications = getRows("
    SELECT a.*, p.title as property_name, u.name as tenant_name
    FROM applications a
    JOIN properties p ON a.property_id = p.id
    JOIN users u ON a.tenant_id = u.id
    WHERE p.landlord_id = $landlord_id AND a.status = 'pending'
    ORDER BY a.applied_date DESC
    LIMIT 5
");

// Get overdue payments
$overdue_payments = getRows("
    SELECT p.*, t.name as tenant_name, pr.name as property_name 
    FROM payments p 
    JOIN tenants t ON p.tenant_id = t.id 
    JOIN properties pr ON p.property_id = pr.id 
    WHERE pr.landlord_id = $landlord_id AND p.status = 'overdue'
    ORDER BY p.due_date ASC
    LIMIT 5
");
?>

<?php include 'header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-speedometer2"></i> Landlord Dashboard</h2>
    <div>
        <span class="text-muted">Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
    </div>
</div>

<!-- Statistics Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card dashboard-card bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Properties</h6>
                        <h3 class="mb-0"><?php echo $properties_count; ?></h3>
                    </div>
                    <i class="bi bi-house-door display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card dashboard-card bg-success text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Active Tenants</h6>
                        <h3 class="mb-0"><?php echo $tenants_count; ?></h3>
                    </div>
                    <i class="bi bi-people display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card dashboard-card bg-warning text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Pending Payments</h6>
                        <h3 class="mb-0"><?php echo $payments_stats['pending'] ?? 0; ?></h3>
                    </div>
                    <i class="bi bi-clock-history display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card dashboard-card bg-info text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Total Revenue</h6>
                        <h3 class="mb-0">KSh <?php echo number_format($revenue_stats['total'] ?? 0, 2); ?></h3>
                    </div>
                    <i class="bi bi-cash-stack display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Recent Applications -->
    <div class="col-md-6 mb-4">
        <div class="card shadow h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-file-text"></i> Pending Applications</h5>
                <a href="applications.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($recent_applications)): ?>
                    <div class="list-group">
                        <?php foreach($recent_applications as $app): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($app['tenant_name']); ?></h6>
                                        <small class="text-muted">
                                            Applied for: <?php echo htmlspecialchars($app['property_name']); ?>
                                        </small>
                                    </div>
                                    <small class="text-muted">
                                        <?php echo date('d M Y', strtotime($app['applied_date'])); ?>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No pending applications</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Overdue Payments -->
    <div class="col-md-6 mb-4">
        <div class="card shadow h-100 border-danger">
            <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-exclamation-triangle"></i> Overdue Payments</h5>
                <a href="payments.php?filter=overdue" class="btn btn-sm btn-light">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($overdue_payments)): ?>
                    <div class="list-group">
                        <?php foreach($overdue_payments as $payment): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($payment['tenant_name']); ?></h6>
                                        <small class="text-muted">
                                            KSh <?php echo number_format($payment['amount'], 2); ?> - 
                                            Due: <?php echo date('d M Y', strtotime($payment['due_date'])); ?>
                                        </small>
                                    </div>
                                    <span class="badge bg-danger">Overdue</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No overdue payments</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recent Payments -->
<div class="card shadow mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-cash"></i> Recent Payments</h5>
        <a href="payments.php" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Tenant</th>
                        <th>Property</th>
                        <th>Amount</th>
                        <th>M-Pesa Code</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recent_payments)): ?>
                        <?php foreach($recent_payments as $payment): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                                <td><?php echo htmlspecialchars($payment['tenant_name']); ?></td>
                                <td><?php echo htmlspecialchars($payment['property_name']); ?></td>
                                <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
                                <td><?php echo $payment['mpesa_code'] ?? '-'; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $payment['status']; ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($payment['status'] == 'pending'): ?>
                                        <a href="verify-payment.php?id=<?php echo $payment['id']; ?>" 
                                           class="btn btn-sm btn-success">
                                            Verify
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">No payments found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="row">
    <div class="col-12">
        <div class="card shadow">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-lightning"></i> Quick Actions</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <a href="manage-properties.php?action=add" class="btn btn-outline-primary w-100">
                            <i class="bi bi-plus-circle"></i> Add Property
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="tenants.php?action=add" class="btn btn-outline-success w-100">
                            <i class="bi bi-person-plus"></i> Add Tenant
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="applications.php" class="btn btn-outline-warning w-100">
                            <i class="bi bi-file-text"></i> Review Applications
                        </a>
                    </div>
                    <div class="col-md-3">
                        <a href="payments.php?filter=pending" class="btn btn-outline-info w-100">
                            <i class="bi bi-cash"></i> Verify Payments
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
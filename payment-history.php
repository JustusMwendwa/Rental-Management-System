<?php
require_once 'config.php';

// Check if user is logged in and is tenant
if (!isLoggedIn()) {
    redirect('login.php', 'Please login to view payment history', 'warning');
}

if (!isTenant()) {
    redirect('dashboard.php', 'Access denied. This area is for tenants only.', 'danger');
}

$tenant_id = $_SESSION['user_id'];

// Get all payments for this tenant
$payments = getRows("
    SELECT p.*, r.property_id, pr.title as property_name, pr.price as rent_amount
    FROM payments p
    JOIN rentals r ON p.rental_id = r.id
    JOIN properties pr ON r.property_id = pr.id
    WHERE r.tenant_id = $tenant_id
    ORDER BY p.due_date DESC
");

// Calculate statistics
$total_paid = 0;
$verified_count = 0;
$pending_count = 0;
$overdue_count = 0;

foreach ($payments as $payment) {
    if ($payment['status'] == 'verified') {
        $total_paid += $payment['amount'];
        $verified_count++;
    } elseif ($payment['status'] == 'pending') {
        $pending_count++;
    } elseif ($payment['status'] == 'overdue') {
        $overdue_count++;
    }
}
?>

<?php include 'header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-clock-history"></i> Payment History</h2>
    <a href="make-payment.php" class="btn btn-primary">
        <i class="bi bi-plus-circle"></i> Make New Payment
    </a>
</div>

<!-- Statistics Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-success text-white">
            <div class="card-body">
                <h6>Total Paid</h6>
                <h3>KSh <?php echo number_format($total_paid, 2); ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <h6>Verified Payments</h6>
                <h3><?php echo $verified_count; ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-warning text-white">
            <div class="card-body">
                <h6>Pending</h6>
                <h3><?php echo $pending_count; ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-danger text-white">
            <div class="card-body">
                <h6>Overdue</h6>
                <h3><?php echo $overdue_count; ?></h3>
            </div>
        </div>
    </div>
</div>

<!-- Payments Table -->
<div class="card shadow">
    <div class="card-body">
        <?php if (!empty($payments)): ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Payment For</th>
                            <th>Property</th>
                            <th>Amount</th>
                            <th>Payment Date</th>
                            <th>Due Date</th>
                            <th>M-Pesa Code</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Verified On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($payments as $payment): ?>
                            <tr>
                                <td><strong><?php echo date('F Y', strtotime($payment['due_date'])); ?></strong></td>
                                <td><?php echo htmlspecialchars($payment['property_name']); ?></td>
                                <td>KSh <?php echo number_format($payment['amount'], 2); ?></td>
                                <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                                <td><?php echo date('d/m/Y', strtotime($payment['due_date'])); ?></td>
                                <td>
                                    <?php if ($payment['mpesa_code']): ?>
                                        <span class="badge bg-light text-dark"><?php echo $payment['mpesa_code']; ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $payment['phone_number'] ?? '-'; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $payment['status']; ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($payment['verified_at']): ?>
                                        <?php echo date('d/m/Y H:i', strtotime($payment['verified_at'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox display-1"></i>
                <p class="mt-3">No payment records found</p>
                <a href="make-payment.php" class="btn btn-primary">Make Your First Payment</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
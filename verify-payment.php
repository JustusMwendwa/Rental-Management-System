<?php
require_once 'config.php';

// Check if user is logged in and is landlord
if (!isLoggedIn()) {
    redirect('login.php', 'Please login to access this page', 'warning');
}

if (!isLandlord()) {
    redirect('index.php', 'Access denied. This area is for landlords only.', 'danger');
}

$payment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = '';
$error = '';

if ($payment_id == 0) {
    redirect('payments.php', 'Invalid payment ID', 'danger');
}

// Get payment details with error handling using safeQuery
$payment_query = "
    SELECT p.*, t.name as tenant_name, t.phone as tenant_phone, t.email as tenant_email,
           pr.title as property_name, pr.price as rent_amount,
           r.rental_id, r.lease_start, r.lease_end
    FROM payments p 
    JOIN rentals r ON p.rental_id = r.id
    JOIN tenants t ON r.tenant_id = t.id 
    JOIN properties pr ON r.property_id = pr.id 
    WHERE p.id = $payment_id
";

$payment_result = safeQuery($payment_query);

if (!$payment_result || $payment_result->num_rows == 0) {
    redirect('payments.php', 'Payment not found or you do not have permission to view it', 'danger');
}

$payment = $payment_result->fetch_assoc();

// Handle verification
if (isset($_POST['verify'])) {
    $landlord_id = $_SESSION['user_id'];
    
    // Update payment status
    $update_sql = "UPDATE payments SET 
                   status = 'verified', 
                   verified_by = $landlord_id, 
                   verified_at = NOW() 
                   WHERE id = $payment_id";
    
    if (safeQuery($update_sql)) {
        // Create notification for tenant
        $notification_title = "Payment Verified";
        $notification_message = "Your payment of KSh " . number_format($payment['amount'], 2) . 
                                " for " . date('F Y', strtotime($payment['due_date'])) . 
                                " has been verified by the landlord.";
        
        createNotification(
            $payment['tenant_id'],
            'payment_verified',
            $notification_title,
            $notification_message,
            'payment-history.php'
        );
        
        // Also send SMS notification if phone number is available (optional)
        // You can add SMS integration here
        
        $_SESSION['flash_message'] = "Payment verified successfully! Tenant has been notified.";
        $_SESSION['flash_type'] = "success";
        redirect('payments.php');
    } else {
        $error = "Error verifying payment. Please try again.";
    }
}

// Handle rejection (optional feature)
if (isset($_POST['reject'])) {
    $reason = sanitize($_POST['rejection_reason']);
    $landlord_id = $_SESSION['user_id'];
    
    $update_sql = "UPDATE payments SET 
                   status = 'failed',
                   notes = '$reason'
                   WHERE id = $payment_id";
    
    if (safeQuery($update_sql)) {
        // Create notification for tenant
        $notification_message = "Your payment of KSh " . number_format($payment['amount'], 2) . 
                                " for " . date('F Y', strtotime($payment['due_date'])) . 
                                " could not be verified. Reason: $reason. Please contact your landlord.";
        
        createNotification(
            $payment['tenant_id'],
            'payment_failed',
            'Payment Verification Failed',
            $notification_message,
            'make-payment.php'
        );
        
        $_SESSION['flash_message'] = "Payment rejected. Tenant has been notified.";
        $_SESSION['flash_type'] = "warning";
        redirect('payments.php');
    } else {
        $error = "Error rejecting payment. Please try again.";
    }
}
?>

<?php include 'header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-check-circle"></i> Verify Payment</h5>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="bi bi-exclamation-triangle-fill"></i> <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Payment Details Card -->
                <div class="mb-4">
                    <h6 class="text-muted mb-3">Payment Details</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Tenant Name</small>
                                <strong><?php echo htmlspecialchars($payment['tenant_name']); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Tenant Contact</small>
                                <strong><?php echo htmlspecialchars($payment['tenant_phone']); ?></strong><br>
                                <small><?php echo htmlspecialchars($payment['tenant_email']); ?></small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Property</small>
                                <strong><?php echo htmlspecialchars($payment['property_name']); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Monthly Rent</small>
                                <strong class="text-primary">KSh <?php echo number_format($payment['rent_amount'], 2); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Payment Amount</small>
                                <strong class="text-success">KSh <?php echo number_format($payment['amount'], 2); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Payment For</small>
                                <strong><?php echo date('F Y', strtotime($payment['due_date'])); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Payment Date</small>
                                <strong><?php echo date('d M Y', strtotime($payment['payment_date'])); ?></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Due Date</small>
                                <strong class="<?php echo strtotime($payment['due_date']) < time() ? 'text-danger' : 'text-success'; ?>">
                                    <?php echo date('d M Y', strtotime($payment['due_date'])); ?>
                                    <?php if (strtotime($payment['due_date']) < time()): ?>
                                        (Overdue)
                                    <?php endif; ?>
                                </strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">M-Pesa Transaction Code</small>
                                <strong><code><?php echo htmlspecialchars($payment['mpesa_code']); ?></code></strong>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bg-light p-3 rounded">
                                <small class="text-muted d-block">Phone Number Used</small>
                                <strong><?php echo htmlspecialchars($payment['phone_number']); ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Payment Status -->
                <div class="alert alert-info mb-4">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-info-circle-fill fs-3 me-3"></i>
                        <div>
                            <strong>Current Status:</strong> 
                            <span class="badge bg-<?php 
                                echo $payment['status'] == 'pending' ? 'warning' : 
                                    ($payment['status'] == 'verified' ? 'success' : 'danger'); 
                            ?>">
                                <?php echo strtoupper($payment['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <!-- Verification Actions -->
                <?php if ($payment['status'] == 'pending' || $payment['status'] == 'overdue'): ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <form method="POST" onsubmit="return confirmVerification()">
                                <button type="submit" name="verify" class="btn btn-success w-100 py-3">
                                    <i class="bi bi-check-circle-fill"></i> Verify Payment
                                </button>
                            </form>
                        </div>
                        <div class="col-md-6">
                            <button type="button" class="btn btn-danger w-100 py-3" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                <i class="bi bi-x-circle-fill"></i> Reject Payment
                            </button>
                        </div>
                    </div>
                    
                    <div class="alert alert-warning mt-4">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <strong>Before verifying:</strong>
                        <ol class="mb-0 mt-2">
                            <li>Confirm the M-Pesa transaction code <?php echo htmlspecialchars($payment['mpesa_code']); ?> is valid</li>
                            <li>Verify the amount KSh <?php echo number_format($payment['amount'], 2); ?> matches the rent</li>
                            <li>Check the payment date matches when the tenant made the transaction</li>
                            <li>Contact the tenant if you need more information</li>
                        </ol>
                    </div>
                <?php elseif ($payment['status'] == 'verified'): ?>
                    <div class="alert alert-success">
                        <i class="bi bi-check-circle-fill"></i>
                        This payment has already been verified on 
                        <?php echo date('d M Y H:i', strtotime($payment['verified_at'])); ?>.
                    </div>
                    <div class="text-center">
                        <a href="payments.php" class="btn btn-primary">
                            <i class="bi bi-arrow-left"></i> Back to Payments
                        </a>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <i class="bi bi-x-circle-fill"></i>
                        This payment has been marked as failed.
                    </div>
                    <div class="text-center">
                        <a href="payments.php" class="btn btn-primary">
                            <i class="bi bi-arrow-left"></i> Back to Payments
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Payment History Card -->
        <div class="card mt-4">
            <div class="card-header bg-white">
                <h6 class="mb-0"><i class="bi bi-clock-history"></i> Payment History for this Tenant</h6>
            </div>
            <div class="card-body">
                <?php
                // Get tenant's payment history
                $history_query = "
                    SELECT p.*, pr.title as property_name
                    FROM payments p
                    JOIN rentals r ON p.rental_id = r.id
                    JOIN properties pr ON r.property_id = pr.id
                    WHERE r.tenant_id = {$payment['tenant_id']}
                    ORDER BY p.due_date DESC
                    LIMIT 6
                ";
                
                $history_result = safeQuery($history_query);
                
                if ($history_result && $history_result->num_rows > 0):
                ?>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Verified On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($hist = $history_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo date('M Y', strtotime($hist['due_date'])); ?></td>
                                    <td>KSh <?php echo number_format($hist['amount'], 2); ?></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $hist['status'] == 'verified' ? 'success' : 
                                                ($hist['status'] == 'pending' ? 'warning' : 'danger'); 
                                        ?>">
                                            <?php echo ucfirst($hist['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $hist['verified_at'] ? date('d/m/Y', strtotime($hist['verified_at'])) : '-'; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="text-muted text-center mb-0">No previous payment records</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Reject Payment Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">Reject Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <p>Are you sure you want to reject this payment?</p>
                    <div class="mb-3">
                        <label class="form-label">Reason for rejection <span class="text-danger">*</span></label>
                        <textarea name="rejection_reason" class="form-control" rows="3" 
                                  placeholder="e.g., M-Pesa code not found, wrong amount, etc." required></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i>
                        The tenant will be notified and will need to make a new payment.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="reject" class="btn btn-danger">Reject Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmVerification() {
    return confirm('Have you confirmed that the M-Pesa transaction is valid?\n\nClick OK to verify this payment. The tenant will be notified immediately.');
}
</script>

<?php include 'footer.php'; ?>
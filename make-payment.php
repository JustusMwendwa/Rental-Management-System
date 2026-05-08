<?php
require_once 'config.php';

// Check if user is logged in and is tenant
if (!isLoggedIn()) {
    redirect('login.php', 'Please login to make a payment', 'warning');
}

if (!isTenant()) {
    redirect('dashboard.php', 'Access denied. This area is for tenants only.', 'danger');
}

$tenant_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Get tenant's active rental with error handling
$rental = getActiveRental($tenant_id);

if (!$rental) {
    redirect('tenant-dashboard.php', 'You do not have an active rental to make payments', 'warning');
}

// Get last payment to determine next due date
$last_payment = getSingleRow("
    SELECT * FROM payments 
    WHERE rental_id = {$rental['id']} 
    ORDER BY due_date DESC 
    LIMIT 1
");

// Calculate next due date
if ($last_payment && $last_payment['status'] == 'verified') {
    $next_due_date = date('Y-m-d', strtotime($last_payment['due_date'] . ' +1 month'));
    $next_month = date('F Y', strtotime($next_due_date));
} else {
    // If no previous payments or last payment not verified, use lease start date
    $next_due_date = date('Y-m-d', strtotime($rental['lease_start']));
    $next_month = date('F Y', strtotime($next_due_date));
}

// Check if there's already a pending payment for this month
$existing_payment = getSingleRow("
    SELECT * FROM payments 
    WHERE rental_id = {$rental['id']} 
    AND due_date = '$next_due_date' 
    AND status = 'pending'
");

// Handle payment submission
if (isset($_POST['submit_payment'])) {
    $amount = floatval($_POST['amount']);
    $mpesa_code = sanitize($_POST['mpesa_code']);
    $phone_number = sanitize($_POST['phone_number']);
    $payment_date = date('Y-m-d');
    $due_date = $next_due_date;
    $month_year = date('Y-m', strtotime($due_date));
    
    // Validate M-Pesa code format (basic validation)
    if (!preg_match('/^[A-Z0-9]{10,}$/', $mpesa_code)) {
        $error = "Invalid M-Pesa transaction code format";
    } elseif ($amount != $rental['rent_amount']) {
        $error = "Payment amount must be exactly KSh " . number_format($rental['rent_amount'], 2);
    } elseif ($existing_payment) {
        $error = "You already have a pending payment for " . date('F Y', strtotime($due_date));
    } else {
        $sql = "INSERT INTO payments (rental_id, amount, payment_date, due_date, month_year, status, mpesa_code, phone_number) 
                VALUES ({$rental['id']}, $amount, '$payment_date', '$due_date', '$month_year', 'pending', '$mpesa_code', '$phone_number')";
        
        if ($conn->query($sql)) {
            // Notify landlord
            createNotification(
                $rental['landlord_id'],
                'payment_received',
                'New Payment Submitted',
                "Tenant {$_SESSION['user_name']} has submitted a payment of KSh " . number_format($amount, 2) . " for $month_year",
                'payments.php'
            );
            
            // Create notification for tenant
            createNotification(
                $tenant_id,
                'payment_submitted',
                'Payment Submitted',
                "Your payment of KSh " . number_format($amount, 2) . " for $month_year has been submitted and is awaiting verification",
                'payment-history.php'
            );
            
            $message = "Payment submitted successfully! The landlord will verify your payment within 24 hours.";
            
            // Refresh to prevent duplicate submission
            echo "<script>setTimeout(function(){ window.location.href = 'payment-history.php'; }, 3000);</script>";
        } else {
            $error = "Error submitting payment: " . $conn->error;
        }
    }
}

// Get payment history for display
$payment_history = getRows("
    SELECT * FROM payments 
    WHERE rental_id = {$rental['id']} 
    ORDER BY due_date DESC 
    LIMIT 5
");
?>

<?php include 'header.php'; ?>

<div class="row">
    <div class="col-md-8">
        <div class="card shadow mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-cash"></i> Make Rent Payment</h5>
            </div>
            <div class="card-body">
                
                <!-- M-Pesa Instructions -->
                <div class="alert alert-info mb-4">
                    <h6><i class="bi bi-phone"></i> M-Pesa Payment Instructions:</h6>
                    <ol class="mb-0">
                        <li>Go to <strong>Safaricom M-Pesa</strong> on your phone</li>
                        <li>Select <strong>Lipa Na M-Pesa</strong></li>
                        <li>Select <strong>Pay Bill</strong></li>
                        <li>Enter Business Number: <strong><?php echo MPESA_PAYBILL; ?></strong></li>
                        <li>Enter Account Number: <strong><?php echo 'RENT' . $rental['id'] . $tenant_id; ?></strong></li>
                        <li>Enter Amount: <strong>KSh <?php echo number_format($rental['rent_amount'], 2); ?></strong></li>
                        <li>Enter your M-Pesa PIN and complete the transaction</li>
                        <li>You will receive an SMS with a confirmation code</li>
                        <li>Enter that confirmation code in the form below</li>
                    </ol>
                </div>
                
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($existing_payment): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i>
                        You already have a pending payment for <?php echo date('F Y', strtotime($next_due_date)); ?>.
                        Please wait for the landlord to verify it before making another payment.
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="paymentForm">
                    <div class="mb-3">
                        <label class="form-label">Property</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($rental['property_name'] ?? 'N/A'); ?>" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Payment For</label>
                        <input type="text" class="form-control" value="<?php echo $next_month; ?>" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Rent Amount (KSh)</label>
                        <input type="number" name="amount" class="form-control" 
                               value="<?php echo $rental['rent_amount']; ?>" readonly>
                        <small class="text-muted">Amount is fixed based on your rental agreement</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">M-Pesa Transaction Code</label>
                        <input type="text" name="mpesa_code" class="form-control" 
                               placeholder="e.g., PPI22X4H9" required 
                               pattern="[A-Z0-9]{10,}" 
                               title="Enter the 10+ character confirmation code from M-Pesa">
                        <small class="text-muted">Enter the confirmation code from your M-Pesa message</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Phone Number Used</label>
                        <input type="text" name="phone_number" class="form-control" 
                               placeholder="e.g., 0712345678" required 
                               pattern="[0-9]{10}" 
                               title="Enter a valid 10-digit phone number">
                        <small class="text-muted">The phone number you used for M-Pesa transaction</small>
                    </div>
                    
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="confirm" required>
                            <label class="form-check-label" for="confirm">
                                I confirm that I have made the M-Pesa payment and the information provided is correct
                            </label>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" name="submit_payment" class="btn btn-primary btn-lg" 
                                <?php echo $existing_payment ? 'disabled' : ''; ?>>
                            <i class="bi bi-check-circle"></i> Submit Payment
                        </button>
                        <a href="tenant-dashboard.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <!-- Payment Summary -->
        <div class="card mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Payment Summary</h5>
            </div>
            <div class="card-body">
                <table class="table table-sm">
                    <tr>
                        <th>Monthly Rent:</th>
                        <td class="text-end">KSh <?php echo number_format($rental['rent_amount'], 2); ?></td>
                    </tr>
                    <tr>
                        <th>Payment For:</th>
                        <td class="text-end"><?php echo $next_month; ?></td>
                    </tr>
                    <tr>
                        <th>Due Date:</th>
                        <td class="text-end"><?php echo date('d M Y', strtotime($next_due_date)); ?></td>
                    </tr>
                    <tr class="table-active">
                        <th>Total Due:</th>
                        <td class="text-end fw-bold text-primary">KSh <?php echo number_format($rental['rent_amount'], 2); ?></td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Recent Payments -->
        <?php if (!empty($payment_history)): ?>
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0">Recent Payments</h5>
            </div>
            <div class="card-body">
                <div class="list-group">
                    <?php foreach($payment_history as $payment): ?>
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo date('F Y', strtotime($payment['due_date'])); ?></strong>
                                    <br>
                                    <small class="text-muted">Paid: <?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></small>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-<?php 
                                        echo $payment['status'] == 'verified' ? 'success' : 
                                            ($payment['status'] == 'pending' ? 'warning' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="text-center mt-3">
                    <a href="payment-history.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.getElementById('paymentForm').addEventListener('submit', function(e) {
    var mpesaCode = document.querySelector('input[name="mpesa_code"]').value;
    var phone = document.querySelector('input[name="phone_number"]').value;
    
    // Additional validation
    if (!/^[A-Z0-9]{10,}$/.test(mpesaCode)) {
        e.preventDefault();
        alert('Please enter a valid M-Pesa transaction code');
    }
    
    if (!/^[0-9]{10}$/.test(phone)) {
        e.preventDefault();
        alert('Please enter a valid 10-digit phone number');
    }
});
</script>

<?php include 'footer.php'; ?>
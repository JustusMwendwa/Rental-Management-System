<?php
require_once 'config.php';

// Check if user is logged in and is landlord
if (!isLoggedIn()) {
    redirect('login.php', 'Please login to access this page', 'warning');
}

if (!isLandlord()) {
    redirect('index.php', 'Access denied. This area is for landlords only.', 'danger');
}

$landlord_id = $_SESSION['user_id'];
$filter = $_GET['filter'] ?? 'all';
$message = '';
$error = '';

// Handle payment verification via AJAX or direct POST
if (isset($_POST['verify_payment'])) {
    $payment_id = intval($_POST['payment_id']);
    
    // Verify payment belongs to this landlord's property
    $check_query = "
        SELECT p.*, r.tenant_id, pr.title as property_name, t.name as tenant_name, t.email as tenant_email
        FROM payments p
        JOIN rentals r ON p.rental_id = r.id
        JOIN properties pr ON r.property_id = pr.id
        JOIN tenants t ON r.tenant_id = t.id
        WHERE p.id = $payment_id AND pr.landlord_id = $landlord_id
    ";
    
    $payment = getSingleRow($check_query);
    
    if ($payment) {
        // Update payment status
        $update = safeQuery("
            UPDATE payments SET 
                status = 'verified', 
                verified_by = $landlord_id, 
                verified_at = NOW() 
            WHERE id = $payment_id
        ");
        
        if ($update) {
            $message = "Payment #{$payment['mpesa_code']} has been verified successfully.";
            
            // Create notification for tenant
            createNotification(
                $payment['tenant_id'],
                'payment_verified',
                'Payment Verified',
                "Your payment of KSh " . number_format($payment['amount'], 2) . " for " . date('F Y', strtotime($payment['due_date'])) . " has been verified.",
                'payment-history.php'
            );
            
            // Log the verification
            error_log("Payment $payment_id verified by landlord $landlord_id at " . date('Y-m-d H:i:s'));
        } else {
            $error = "Error verifying payment. Please try again.";
        }
    } else {
        $error = "Invalid payment or you don't have permission to verify it.";
    }
}

// Handle bulk verification
if (isset($_POST['bulk_verify']) && isset($_POST['payment_ids'])) {
    $payment_ids = array_map('intval', $_POST['payment_ids']);
    $ids_string = implode(',', $payment_ids);
    
    // Verify all selected payments belong to this landlord
    $check_query = "
        SELECT p.id, p.amount, p.mpesa_code, p.due_date, r.tenant_id, t.name as tenant_name
        FROM payments p
        JOIN rentals r ON p.rental_id = r.id
        JOIN properties pr ON r.property_id = pr.id
        JOIN tenants t ON r.tenant_id = t.id
        WHERE p.id IN ($ids_string) AND pr.landlord_id = $landlord_id AND p.status = 'pending'
    ";
    
    $result = safeQuery($check_query);
    $verified_count = 0;
    $verified_payments = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $verified_payments[] = $row;
        }
        
        if (!empty($verified_payments)) {
            $verified_ids = array_column($verified_payments, 'id');
            $verified_ids_string = implode(',', $verified_ids);
            
            $update = safeQuery("
                UPDATE payments SET 
                    status = 'verified', 
                    verified_by = $landlord_id, 
                    verified_at = NOW() 
                WHERE id IN ($verified_ids_string)
            ");
            
            if ($update) {
                $verified_count = count($verified_payments);
                $message = "$verified_count payments have been verified successfully.";
                
                // Create notifications for each tenant
                foreach ($verified_payments as $vp) {
                    createNotification(
                        $vp['tenant_id'],
                        'payment_verified',
                        'Payment Verified',
                        "Your payment of KSh " . number_format($vp['amount'], 2) . " for " . date('F Y', strtotime($vp['due_date'])) . " has been verified.",
                        'payment-history.php'
                    );
                }
            } else {
                $error = "Error verifying payments. Please try again.";
            }
        } else {
            $error = "No valid pending payments selected.";
        }
    }
}

// Build query based on filter with error handling
$query = "
    SELECT p.*, t.name as tenant_name, t.phone as tenant_phone, t.email as tenant_email,
           pr.title as property_name, pr.price as rent_amount,
           u.name as verifier_name
    FROM payments p 
    JOIN rentals r ON p.rental_id = r.id
    JOIN tenants t ON r.tenant_id = t.id 
    JOIN properties pr ON r.property_id = pr.id 
    LEFT JOIN users u ON p.verified_by = u.id
    WHERE pr.landlord_id = $landlord_id
";

if ($filter != 'all') {
    $query .= " AND p.status = '$filter'";
}

$query .= " ORDER BY 
    CASE p.status 
        WHEN 'pending' THEN 1 
        WHEN 'overdue' THEN 2 
        WHEN 'verified' THEN 3 
    END,
    p.due_date DESC";

// Get payments with error handling
$payments_result = safeQuery($query);
$payments = [];
if ($payments_result) {
    while ($row = $payments_result->fetch_assoc()) {
        $payments[] = $row;
    }
}

// Get summary stats with error handling
$stats_query = "
    SELECT 
        COUNT(*) as total_payments,
        SUM(CASE WHEN p.status='pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN p.status='verified' THEN 1 ELSE 0 END) as verified_count,
        SUM(CASE WHEN p.status='overdue' THEN 1 ELSE 0 END) as overdue_count,
        COALESCE(SUM(CASE WHEN p.status='verified' THEN p.amount ELSE 0 END), 0) as total_verified,
        COALESCE(SUM(CASE WHEN p.status='pending' THEN p.amount ELSE 0 END), 0) as total_pending,
        COALESCE(SUM(CASE WHEN p.status='overdue' THEN p.amount ELSE 0 END), 0) as total_overdue
    FROM payments p 
    JOIN rentals r ON p.rental_id = r.id
    JOIN properties pr ON r.property_id = pr.id 
    WHERE pr.landlord_id = $landlord_id
";

$stats_result = safeQuery($stats_query);
if ($stats_result) {
    $stats = $stats_result->fetch_assoc();
} else {
    $stats = [
        'total_payments' => 0, 'pending_count' => 0, 'verified_count' => 0, 'overdue_count' => 0,
        'total_verified' => 0, 'total_pending' => 0, 'total_overdue' => 0
    ];
}

// Get pending payments count for badge
$pending_count = $stats['pending_count'] ?? 0;

// Get recent verification activity
$recent_verifications = getRows("
    SELECT p.*, t.name as tenant_name, pr.title as property_name, u.name as verified_by_name
    FROM payments p
    JOIN rentals r ON p.rental_id = r.id
    JOIN tenants t ON r.tenant_id = t.id
    JOIN properties pr ON r.property_id = pr.id
    LEFT JOIN users u ON p.verified_by = u.id
    WHERE pr.landlord_id = $landlord_id AND p.status = 'verified'
    ORDER BY p.verified_at DESC
    LIMIT 5
");
?>

<?php include 'header.php'; ?>

<style>
.verify-checkbox {
    width: 20px;
    height: 20px;
    cursor: pointer;
}
.verify-checkbox:checked {
    accent-color: #10b981;
}
.payment-row-pending {
    background-color: #fff3cd;
    transition: background-color 0.3s;
}
.payment-row-pending:hover {
    background-color: #ffe69c !important;
}
.payment-row-overdue {
    background-color: #f8d7da;
}
.payment-row-overdue:hover {
    background-color: #f5c2c7 !important;
}
.verification-badge {
    position: absolute;
    top: -10px;
    right: -10px;
    background: #10b981;
    color: white;
    border-radius: 50%;
    width: 25px;
    height: 25px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: bold;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-cash"></i> Payments Management</h2>
    <div class="d-flex gap-2">
        <?php if ($pending_count > 0): ?>
        <button class="btn btn-success" id="bulkVerifyBtn" style="display: none;" onclick="bulkVerify()">
            <i class="bi bi-check-all"></i> Verify Selected (<span id="selectedCount">0</span>)
        </button>
        <?php endif; ?>
        <div class="btn-group">
            <a href="payments.php?filter=all" class="btn btn-outline-primary <?php echo $filter == 'all' ? 'active' : ''; ?>">
                All <span class="badge bg-secondary"><?php echo $stats['total_payments'] ?? 0; ?></span>
            </a>
            <a href="payments.php?filter=pending" class="btn btn-outline-warning <?php echo $filter == 'pending' ? 'active' : ''; ?>">
                Pending <span class="badge bg-warning"><?php echo $stats['pending_count'] ?? 0; ?></span>
            </a>
            <a href="payments.php?filter=verified" class="btn btn-outline-success <?php echo $filter == 'verified' ? 'active' : ''; ?>">
                Verified <span class="badge bg-success"><?php echo $stats['verified_count'] ?? 0; ?></span>
            </a>
            <a href="payments.php?filter=overdue" class="btn btn-outline-danger <?php echo $filter == 'overdue' ? 'active' : ''; ?>">
                Overdue <span class="badge bg-danger"><?php echo $stats['overdue_count'] ?? 0; ?></span>
            </a>
        </div>
    </div>
</div>

<!-- Summary Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Total Collected</h6>
                        <h3 class="mb-0">KSh <?php echo number_format($stats['total_verified'] ?? 0, 2); ?></h3>
                        <small><?php echo $stats['verified_count'] ?? 0; ?> verified payments</small>
                    </div>
                    <i class="bi bi-check-circle display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-warning text-white">
            <div class="card-body position-relative">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Pending Verification</h6>
                        <h3 class="mb-0">KSh <?php echo number_format($stats['total_pending'] ?? 0, 2); ?></h3>
                        <small><?php echo $stats['pending_count'] ?? 0; ?> pending payments</small>
                    </div>
                    <i class="bi bi-clock-history display-4 opacity-50"></i>
                </div>
                <?php if (($stats['pending_count'] ?? 0) > 0): ?>
                <span class="verification-badge"><?php echo $stats['pending_count']; ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-danger text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Overdue</h6>
                        <h3 class="mb-0">KSh <?php echo number_format($stats['total_overdue'] ?? 0, 2); ?></h3>
                        <small><?php echo $stats['overdue_count'] ?? 0; ?> overdue payments</small>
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
                        <h6 class="text-white-50">Collection Rate</h6>
                        <?php
                        $total_due = ($stats['total_verified'] ?? 0) + ($stats['total_pending'] ?? 0) + ($stats['total_overdue'] ?? 0);
                        $rate = $total_due > 0 ? round(($stats['total_verified'] ?? 0) / $total_due * 100, 1) : 0;
                        ?>
                        <h3 class="mb-0"><?php echo $rate; ?>%</h3>
                        <small>This month: <?php echo $rate; ?>%</small>
                    </div>
                    <i class="bi bi-graph-up display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Success/Error Messages -->
<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill"></i> <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i> <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Recent Verifications (if any) -->
<?php if (!empty($recent_verifications) && $filter == 'all'): ?>
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-clock-history"></i> Recent Verifications</h5>
    </div>
    <div class="card-body">
        <div class="row">
            <?php foreach($recent_verifications as $rv): ?>
            <div class="col-md-4 mb-2">
                <div class="alert alert-success mb-0 py-2">
                    <small>
                        <i class="bi bi-check-circle"></i>
                        <strong><?php echo htmlspecialchars($rv['tenant_name']); ?></strong> - 
                        KSh <?php echo number_format($rv['amount'], 2); ?><br>
                        <span class="text-muted"><?php echo date('d/m/Y H:i', strtotime($rv['verified_at'])); ?></span>
                    </small>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bulk Verify Form -->
<form method="POST" id="bulkVerifyForm">
    <input type="hidden" name="bulk_verify" value="1">
    
    <!-- Payments Table -->
    <div class="card shadow">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="bi bi-list"></i> 
                <?php echo ucfirst($filter); ?> Payments 
                <span class="badge bg-secondary"><?php echo count($payments); ?></span>
            </h5>
            <div class="btn-group">
                <?php if ($filter == 'pending' && !empty($payments)): ?>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAll()">
                    <i class="bi bi-check-all"></i> Select All
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAll()">
                    <i class="bi bi-x"></i> Clear
                </button>
                <?php endif; ?>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                    <i class="bi bi-printer"></i> Print
                </button>
                <a href="export-payments.php?filter=<?php echo $filter; ?>" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-download"></i> Export
                </a>
            </div>
        </div>
        <div class="card-body">
            <?php if (!empty($payments)): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <?php if ($filter == 'pending'): ?>
                                <th width="40">
                                    <input type="checkbox" class="form-check-input" id="selectAllCheckbox" onclick="toggleSelectAll(this)">
                                </th>
                                <?php endif; ?>
                                <th>Date</th>
                                <th>Tenant</th>
                                <th>Property</th>
                                <th>Amount</th>
                                <th>Payment For</th>
                                <th>M-Pesa Code</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Due Date</th>
                                <th>Verified By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($payments as $payment): 
                                $row_class = '';
                                if ($payment['status'] == 'pending') $row_class = 'payment-row-pending';
                                elseif ($payment['status'] == 'overdue') $row_class = 'payment-row-overdue';
                            ?>
                                <tr class="<?php echo $row_class; ?>">
                                    <?php if ($filter == 'pending'): ?>
                                    <td>
                                        <?php if ($payment['status'] == 'pending'): ?>
                                        <input type="checkbox" name="payment_ids[]" value="<?php echo $payment['id']; ?>" 
                                               class="form-check-input payment-checkbox" onchange="updateBulkVerifyButton()">
                                        <?php endif; ?>
                                    </td>
                                    <?php endif; ?>
                                    <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($payment['tenant_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo $payment['tenant_phone']; ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($payment['property_name']); ?></td>
                                    <td>
                                        <strong class="text-primary">KSh <?php echo number_format($payment['amount'], 2); ?></strong>
                                    </td>
                                    <td><?php echo date('F Y', strtotime($payment['due_date'])); ?></td>
                                    <td>
                                        <?php if ($payment['mpesa_code']): ?>
                                            <span class="badge bg-light text-dark"><?php echo $payment['mpesa_code']; ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $payment['phone_number'] ?? '-'; ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $payment['status']; ?>">
                                            <?php echo ucfirst($payment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php 
                                        $due_date = strtotime($payment['due_date']);
                                        $today = time();
                                        $days_diff = round(($due_date - $today) / (60 * 60 * 24));
                                        
                                        if ($payment['status'] == 'pending') {
                                            if ($days_diff < 0) {
                                                echo '<span class="text-danger fw-bold">Overdue by ' . abs($days_diff) . ' days</span>';
                                            } elseif ($days_diff <= 3) {
                                                echo '<span class="text-warning fw-bold">Due in ' . $days_diff . ' days</span>';
                                            } else {
                                                echo date('d/m/Y', $due_date);
                                            }
                                        } else {
                                            echo date('d/m/Y', $due_date);
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php if ($payment['status'] == 'verified' && $payment['verifier_name']): ?>
                                            <small><?php echo htmlspecialchars($payment['verifier_name']); ?><br>
                                            <?php echo date('d/m H:i', strtotime($payment['verified_at'])); ?></small>
                                        <?php elseif ($payment['status'] == 'verified'): ?>
                                            <small>Verified<br><?php echo date('d/m H:i', strtotime($payment['verified_at'])); ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($payment['status'] == 'pending' || $payment['status'] == 'overdue'): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Verify this payment?')">
                                                <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                                <button type="submit" name="verify_payment" class="btn btn-sm btn-success">
                                                    <i class="bi bi-check-circle"></i> Verify
                                                </button>
                                            </form>
                                            <button type="button" class="btn btn-sm btn-outline-info" 
                                                    onclick="showPaymentDetails(<?php echo htmlspecialchars(json_encode($payment)); ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        <?php elseif ($payment['status'] == 'verified'): ?>
                                            <button class="btn btn-sm btn-outline-success" disabled>
                                                <i class="bi bi-check-circle-fill"></i> Verified
                                            </button>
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
                    <p class="mt-3">No <?php echo $filter == 'all' ? '' : $filter; ?> payments found</p>
                    <?php if ($filter != 'all'): ?>
                        <a href="payments.php" class="btn btn-primary">View All Payments</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<!-- Payment Details Modal -->
<div class="modal fade" id="paymentDetailsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Payment Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="paymentDetailsBody">
                <!-- Content will be loaded via JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success" id="verifyFromModalBtn" onclick="verifyFromModal()">Verify Payment</button>
            </div>
        </div>
    </div>
</div>

<script>
// Global variables
let currentPaymentId = null;
let paymentDetailsModal = null;

document.addEventListener('DOMContentLoaded', function() {
    paymentDetailsModal = new bootstrap.Modal(document.getElementById('paymentDetailsModal'));
    updateBulkVerifyButton();
});

function showPaymentDetails(payment) {
    currentPaymentId = payment.id;
    const modalBody = document.getElementById('paymentDetailsBody');
    
    // Parse payment if it's a string
    if (typeof payment === 'string') {
        payment = JSON.parse(payment);
    }
    
    const statusClass = payment.status === 'pending' ? 'warning' : (payment.status === 'overdue' ? 'danger' : 'success');
    const statusText = payment.status.charAt(0).toUpperCase() + payment.status.slice(1);
    
    modalBody.innerHTML = `
        <table class="table table-bordered">
            <tr>
                <th width="40%">Tenant Name:</th>
                <td>${escapeHtml(payment.tenant_name)}</td>
            </tr>
            <tr>
                <th>Phone Number:</th>
                <td>${escapeHtml(payment.tenant_phone || 'N/A')}</td>
            </tr>
            <tr>
                <th>Email:</th>
                <td>${escapeHtml(payment.tenant_email || 'N/A')}</td>
            </tr>
            <tr>
                <th>Property:</th>
                <td>${escapeHtml(payment.property_name)}</td>
            </tr>
            <tr>
                <th>Amount:</th>
                <td><strong class="text-primary">KSh ${Number(payment.amount).toLocaleString()}</strong></td>
            </tr>
            <tr>
                <th>Payment For:</th>
                <td>${new Date(payment.due_date).toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}</td>
            </tr>
            <tr>
                <th>Payment Date:</th>
                <td>${new Date(payment.payment_date).toLocaleDateString()}</td>
            </tr>
            <tr>
                <th>Due Date:</th>
                <td>${new Date(payment.due_date).toLocaleDateString()}</td>
            </tr>
            <tr>
                <th>M-Pesa Code:</th>
                <td><span class="badge bg-light text-dark">${escapeHtml(payment.mpesa_code || 'N/A')}</span></td>
            </tr>
            <tr>
                <th>Phone Used:</th>
                <td>${escapeHtml(payment.phone_number || 'N/A')}</td>
            </tr>
            <tr>
                <th>Status:</th>
                <td><span class="status-badge status-${payment.status}">${statusText}</span></td>
            </tr>
        </table>
    `;
    
    // Show/hide verify button based on status
    const verifyBtn = document.getElementById('verifyFromModalBtn');
    if (payment.status === 'pending' || payment.status === 'overdue') {
        verifyBtn.style.display = 'inline-block';
    } else {
        verifyBtn.style.display = 'none';
    }
    
    paymentDetailsModal.show();
}

function verifyFromModal() {
    if (currentPaymentId && confirm('Verify this payment?')) {
        // Create a form and submit it
        const form = document.createElement('form');
        form.method = 'POST';
        form.style.display = 'none';
        
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'payment_id';
        input.value = currentPaymentId;
        
        const verifyInput = document.createElement('input');
        verifyInput.type = 'hidden';
        verifyInput.name = 'verify_payment';
        verifyInput.value = '1';
        
        form.appendChild(input);
        form.appendChild(verifyInput);
        document.body.appendChild(form);
        form.submit();
    }
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.payment-checkbox');
    checkboxes.forEach(cb => cb.checked = checkbox.checked);
    updateBulkVerifyButton();
}

function selectAll() {
    const checkboxes = document.querySelectorAll('.payment-checkbox');
    checkboxes.forEach(cb => cb.checked = true);
    document.getElementById('selectAllCheckbox') && (document.getElementById('selectAllCheckbox').checked = true);
    updateBulkVerifyButton();
}

function deselectAll() {
    const checkboxes = document.querySelectorAll('.payment-checkbox');
    checkboxes.forEach(cb => cb.checked = false);
    document.getElementById('selectAllCheckbox') && (document.getElementById('selectAllCheckbox').checked = false);
    updateBulkVerifyButton();
}

function updateBulkVerifyButton() {
    const checkboxes = document.querySelectorAll('.payment-checkbox:checked');
    const count = checkboxes.length;
    const bulkBtn = document.getElementById('bulkVerifyBtn');
    
    if (bulkBtn) {
        if (count > 0) {
            bulkBtn.style.display = 'inline-block';
            document.getElementById('selectedCount').textContent = count;
        } else {
            bulkBtn.style.display = 'none';
        }
    }
}

function bulkVerify() {
    const checkboxes = document.querySelectorAll('.payment-checkbox:checked');
    if (checkboxes.length === 0) {
        alert('Please select at least one payment to verify.');
        return;
    }
    
    if (confirm(`Verify ${checkboxes.length} selected payment(s)?`)) {
        document.getElementById('bulkVerifyForm').submit();
    }
}

// Auto-refresh pending payments every 30 seconds (optional)
<?php if ($filter == 'pending'): ?>
setInterval(function() {
    location.reload();
}, 30000);
<?php endif; ?>
</script>

<?php include 'footer.php'; ?>
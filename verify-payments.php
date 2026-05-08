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
$message = '';
$error = '';

// Handle status toggle (Verify or Pending)
if (isset($_POST['toggle_status'])) {
    $payment_id = intval($_POST['payment_id']);
    $new_status = sanitize($_POST['new_status']);
    
    // Validate status
    if (!in_array($new_status, ['pending', 'verified'])) {
        $error = "Invalid status value.";
    } else {
        // Verify payment belongs to this landlord's property
        $check_sql = "SELECT p.*, r.tenant_id, t.name as tenant_name 
                      FROM payments p
                      JOIN rentals r ON p.rental_id = r.id
                      JOIN properties pr ON r.property_id = pr.id
                      JOIN tenants t ON r.tenant_id = t.id
                      WHERE p.id = $payment_id AND pr.landlord_id = $landlord_id";
        
        $check_result = safeQuery($check_sql);
        
        if ($check_result && $check_result->num_rows > 0) {
            $payment_data = $check_result->fetch_assoc();
            
            // Update payment status
            if ($new_status == 'verified') {
                $update_sql = "UPDATE payments SET 
                               status = 'verified', 
                               verified_by = $landlord_id, 
                               verified_at = NOW() 
                               WHERE id = $payment_id";
            } else {
                $update_sql = "UPDATE payments SET 
                               status = 'pending', 
                               verified_by = NULL, 
                               verified_at = NULL 
                               WHERE id = $payment_id";
            }
            
            if (safeQuery($update_sql)) {
                $status_text = $new_status == 'verified' ? 'verified' : 'marked as pending';
                $message = "Payment #{$payment_data['mpesa_code']} has been $status_text successfully!";
                
                // Create notification for tenant
                if ($new_status == 'verified') {
                    createNotification(
                        $payment_data['tenant_id'],
                        'payment_verified',
                        'Payment Verified',
                        "Your payment of KSh " . number_format($payment_data['amount'], 2) . " has been verified.",
                        'payment-history.php'
                    );
                } else {
                    createNotification(
                        $payment_data['tenant_id'],
                        'payment_pending',
                        'Payment Status Changed',
                        "Your payment of KSh " . number_format($payment_data['amount'], 2) . " has been marked as pending. Please contact your landlord.",
                        'payment-history.php'
                    );
                }
            } else {
                $error = "Error updating payment status. Please try again.";
            }
        } else {
            $error = "Invalid payment or you don't have permission to modify it.";
        }
    }
}

// Get all payments for this landlord's properties
$query = "
    SELECT p.*, 
           t.name as tenant_name, 
           t.phone as tenant_phone, 
           t.email as tenant_email,
           pr.title as property_name, 
           pr.address as property_address,
           u.name as verifier_name
    FROM payments p 
    JOIN rentals r ON p.rental_id = r.id
    JOIN tenants t ON r.tenant_id = t.id 
    JOIN properties pr ON r.property_id = pr.id 
    LEFT JOIN users u ON p.verified_by = u.id
    WHERE pr.landlord_id = $landlord_id
    ORDER BY 
        CASE p.status 
            WHEN 'pending' THEN 1 
            WHEN 'verified' THEN 2 
        END,
        p.payment_date DESC
";

$payments_result = safeQuery($query);
$payments = [];
if ($payments_result) {
    while ($row = $payments_result->fetch_assoc()) {
        $payments[] = $row;
    }
}

// Get statistics
$pending_count = 0;
$verified_count = 0;
$total_pending = 0;
$total_verified = 0;

foreach ($payments as $p) {
    if ($p['status'] == 'pending') {
        $pending_count++;
        $total_pending += $p['amount'];
    } elseif ($p['status'] == 'verified') {
        $verified_count++;
        $total_verified += $p['amount'];
    }
}
?>

<?php include 'header.php'; ?>

<style>
    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        display: inline-block;
    }
    .status-pending {
        background-color: #fff3cd;
        color: #856404;
    }
    .status-verified {
        background-color: #d4edda;
        color: #155724;
    }
    .payment-card {
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .payment-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(0,0,0,0.1);
    }
    .toggle-switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 34px;
    }
    .toggle-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }
    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 34px;
    }
    .slider:before {
        position: absolute;
        content: "";
        height: 26px;
        width: 26px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
    }
    input:checked + .slider {
        background-color: #28a745;
    }
    input:checked + .slider:before {
        transform: translateX(26px);
    }
    .filter-btn {
        margin-right: 5px;
    }
    .table-payment-pending {
        background-color: #fff3cd !important;
    }
    .table-payment-verified {
        background-color: #d4edda !important;
    }
</style>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
    <h2><i class="bi bi-cash-stack"></i> Verify Payments</h2>
    <div>
        <a href="payments.php" class="btn btn-outline-primary">
            <i class="bi bi-arrow-left"></i> Back to Payments
        </a>
    </div>
</div>

<!-- Statistics Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-warning text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Pending Payments</h6>
                        <h2 class="mb-0"><?php echo $pending_count; ?></h2>
                        <small>KSh <?php echo number_format($total_pending, 2); ?></small>
                    </div>
                    <i class="bi bi-clock-history display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-success text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Verified Payments</h6>
                        <h2 class="mb-0"><?php echo $verified_count; ?></h2>
                        <small>KSh <?php echo number_format($total_verified, 2); ?></small>
                    </div>
                    <i class="bi bi-check-circle display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Total Payments</h6>
                        <h2 class="mb-0"><?php echo count($payments); ?></h2>
                        <small>All time</small>
                    </div>
                    <i class="bi bi-cash display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-info text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Total Amount</h6>
                        <h2 class="mb-0">KSh <?php echo number_format($total_pending + $total_verified, 2); ?></h2>
                        <small>All transactions</small>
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

<!-- Filters -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row">
            <div class="col-md-4">
                <label class="form-label">Filter by Status</label>
                <select id="statusFilter" class="form-select" onchange="filterPayments()">
                    <option value="all">All Payments</option>
                    <option value="pending">Pending Only</option>
                    <option value="verified">Verified Only</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="text" id="searchInput" class="form-control" placeholder="Search by tenant or property..." onkeyup="filterPayments()">
            </div>
            <div class="col-md-4">
                <label class="form-label">&nbsp;</label><br>
                <button class="btn btn-outline-secondary" onclick="resetFilters()">
                    <i class="bi bi-arrow-clockwise"></i> Reset Filters
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Payments Table -->
<div class="card shadow">
    <div class="card-header bg-white">
        <h5 class="mb-0">
            <i class="bi bi-list-ul"></i> Payment Transactions
        </h5>
    </div>
    <div class="card-body">
        <?php if (!empty($payments)): ?>
            <div class="table-responsive">
                <table class="table table-hover" id="paymentsTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Payment Date</th>
                            <th>Tenant</th>
                            <th>Property</th>
                            <th>Amount</th>
                            <th>Payment For</th>
                            <th>M-Pesa Code</th>
                            <th>Phone Number</th>
                            <th>Status</th>
                            <th>Verified By</th>
                            <th>Verified At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($payments as $payment): ?>
                            <tr class="payment-row status-<?php echo $payment['status']; ?>" 
                                data-status="<?php echo $payment['status']; ?>"
                                data-search="<?php echo strtolower($payment['tenant_name'] . ' ' . $payment['property_name']); ?>">
                                <td><?php echo $payment['id']; ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($payment['payment_date'])); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($payment['tenant_name']); ?></strong><br>
                                    <small class="text-muted"><?php echo $payment['tenant_phone']; ?></small><br>
                                    <small><?php echo $payment['tenant_email']; ?></small>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($payment['property_name']); ?><br>
                                    <small class="text-muted"><?php echo htmlspecialchars(substr($payment['property_address'], 0, 30)); ?></small>
                                </td>
                                <td>
                                    <strong class="text-primary">KSh <?php echo number_format($payment['amount'], 2); ?></strong>
                                </td>
                                <td><?php echo date('F Y', strtotime($payment['due_date'])); ?></td>
                                <td>
                                    <code><?php echo $payment['mpesa_code']; ?></code>
                                </td>
                                <td><?php echo $payment['phone_number']; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $payment['status']; ?>">
                                        <i class="bi bi-<?php echo $payment['status'] == 'verified' ? 'check-circle' : 'clock'; ?>"></i>
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($payment['verified_by'] && $payment['verifier_name']): ?>
                                        <?php echo htmlspecialchars($payment['verifier_name']); ?>
                                    <?php elseif ($payment['verified_by']): ?>
                                        System
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($payment['verified_at']): ?>
                                        <?php echo date('d/m/Y H:i', strtotime($payment['verified_at'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" style="display: inline-block;" 
                                          onsubmit="return confirmToggle('<?php echo $payment['status']; ?>', '<?php echo htmlspecialchars($payment['tenant_name']); ?>', '<?php echo number_format($payment['amount'], 2); ?>')">
                                        <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $payment['status'] == 'verified' ? 'pending' : 'verified'; ?>">
                                        <button type="submit" name="toggle_status" 
                                                class="btn btn-<?php echo $payment['status'] == 'verified' ? 'warning' : 'success'; ?> btn-sm">
                                            <i class="bi bi-<?php echo $payment['status'] == 'verified' ? 'arrow-return-left' : 'check-circle'; ?>"></i>
                                            <?php echo $payment['status'] == 'verified' ? 'Mark Pending' : 'Verify'; ?>
                                        </button>
                                    </form>
                                    
                                    <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" 
                                            data-bs-target="#detailsModal<?php echo $payment['id']; ?>">
                                        <i class="bi bi-eye"></i> Details
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox display-1"></i>
                <p class="mt-3">No payments found</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Details Modals -->
<?php foreach($payments as $payment): ?>
<div class="modal fade" id="detailsModal<?php echo $payment['id']; ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header <?php echo $payment['status'] == 'verified' ? 'bg-success' : 'bg-warning'; ?> text-white">
                <h5 class="modal-title">Payment Details - #<?php echo $payment['id']; ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <strong>Payment Information</strong>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <th width="40%">Payment ID:</th>
                                        <td><?php echo $payment['id']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Rental ID:</th>
                                        <td><?php echo $payment['rental_id']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Amount:</th>
                                        <td><strong class="text-primary">KSh <?php echo number_format($payment['amount'], 2); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Payment Date:</th>
                                        <td><?php echo date('d/m/Y H:i:s', strtotime($payment['payment_date'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Due Date:</th>
                                        <td><?php echo date('d/m/Y', strtotime($payment['due_date'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Month/Year:</th>
                                        <td><?php echo date('F Y', strtotime($payment['month_year'] . '-01')); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Status:</th>
                                        <td>
                                            <span class="status-badge status-<?php echo $payment['status']; ?>">
                                                <?php echo ucfirst($payment['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <strong>M-Pesa Transaction Details</strong>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <th width="40%">M-Pesa Code:</th>
                                        <td><code><?php echo $payment['mpesa_code']; ?></code></td>
                                    </tr>
                                    <tr>
                                        <th>Phone Number:</th>
                                        <td><?php echo $payment['phone_number']; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <strong>Verification Details</strong>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <th width="40%">Verified By:</th>
                                        <td><?php echo $payment['verifier_name'] ? htmlspecialchars($payment['verifier_name']) : 'Not verified'; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Verified At:</th>
                                        <td><?php echo $payment['verified_at'] ? date('d/m/Y H:i:s', strtotime($payment['verified_at'])) : 'Not verified'; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header bg-light">
                                <strong>Tenant Information</strong>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <th width="40%">Name:</th>
                                        <td><?php echo htmlspecialchars($payment['tenant_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Phone:</th>
                                        <td><?php echo $payment['tenant_phone']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Email:</th>
                                        <td><?php echo $payment['tenant_email']; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <form method="POST" style="display: inline-block;">
                    <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                    <input type="hidden" name="new_status" value="<?php echo $payment['status'] == 'verified' ? 'pending' : 'verified'; ?>">
                    <button type="submit" name="toggle_status" 
                            class="btn btn-<?php echo $payment['status'] == 'verified' ? 'warning' : 'success'; ?>">
                        <i class="bi bi-<?php echo $payment['status'] == 'verified' ? 'arrow-return-left' : 'check-circle'; ?>"></i>
                        <?php echo $payment['status'] == 'verified' ? 'Mark as Pending' : 'Verify Payment'; ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script>
function filterPayments() {
    const statusFilter = document.getElementById('statusFilter').value;
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#paymentsTable tbody tr');
    
    rows.forEach(row => {
        const status = row.getAttribute('data-status');
        const searchText = row.getAttribute('data-search');
        
        let statusMatch = false;
        if (statusFilter === 'all') {
            statusMatch = true;
        } else {
            statusMatch = (status === statusFilter);
        }
        
        let searchMatch = false;
        if (searchTerm === '') {
            searchMatch = true;
        } else {
            searchMatch = searchText.includes(searchTerm);
        }
        
        if (statusMatch && searchMatch) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

function resetFilters() {
    document.getElementById('statusFilter').value = 'all';
    document.getElementById('searchInput').value = '';
    filterPayments();
}

function confirmToggle(currentStatus, tenantName, amount) {
    if (currentStatus === 'verified') {
        return confirm(`Mark this payment of KSh ${amount} from ${tenantName} as PENDING?\n\nThis will change the status from Verified to Pending.`);
    } else {
        return confirm(`Verify this payment of KSh ${amount} from ${tenantName}?\n\nClick OK to verify this payment. The tenant will be notified.`);
    }
}
</script>

<?php include 'footer.php'; ?>
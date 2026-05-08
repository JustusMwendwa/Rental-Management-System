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

// Handle Add Tenant
if (isset($_POST['add_tenant'])) {
    $name = sanitize($_POST['name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $property_id = intval($_POST['property_id']);
    $lease_start = $_POST['lease_start'];
    $lease_end = $_POST['lease_end'];
    
    // Verify property belongs to landlord and is available
    $property = getSingleRow("
        SELECT * FROM properties 
        WHERE id = $property_id AND landlord_id = $landlord_id AND status = 'available'
    ");
    
    if (!$property) {
        $error = "Selected property is not available or doesn't belong to you";
    } else {
        // Check if email already exists
        $existing = getSingleRow("SELECT id FROM tenants WHERE email = '$email'");
        if ($existing) {
            $error = "A tenant with this email already exists";
        } else {
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Insert into tenants table
                $sql = "INSERT INTO tenants (name, email, phone, password, property_id, lease_start, lease_end) 
                        VALUES ('$name', '$email', '$phone', '$password', $property_id, '$lease_start', '$lease_end')";
                
                if ($conn->query($sql)) {
                    $tenant_id = $conn->insert_id;
                    
                    // Create rental record
                    $rental_sql = "INSERT INTO rentals (property_id, tenant_id, landlord_id, rent_amount, lease_start, lease_end, status) 
                                   VALUES ($property_id, $tenant_id, $landlord_id, {$property['price']}, '$lease_start', '$lease_end', 'active')";
                    $conn->query($rental_sql);
                    
                    // Update property status
                    $conn->query("UPDATE properties SET status = 'occupied' WHERE id = $property_id");
                    
                    // Create notification for tenant
                    createNotification(
                        $tenant_id,
                        'welcome',
                        'Welcome to RentManager!',
                        "You have been assigned to {$property['title']}. Your lease starts on " . date('d M Y', strtotime($lease_start)),
                        'tenant-dashboard.php'
                    );
                    
                    $conn->commit();
                    $message = "Tenant added successfully and assigned to property";
                } else {
                    throw new Exception("Error adding tenant");
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error adding tenant: " . $e->getMessage();
            }
        }
    }
}

// Handle Edit Tenant
if (isset($_POST['edit_tenant'])) {
    $tenant_id = intval($_POST['tenant_id']);
    $name = sanitize($_POST['name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone']);
    $property_id = intval($_POST['property_id']);
    $lease_start = $_POST['lease_start'];
    $lease_end = $_POST['lease_end'];
    
    // Verify tenant belongs to landlord's property
    $tenant = getSingleRow("
        SELECT t.*, p.landlord_id, p.id as current_property_id 
        FROM tenants t
        JOIN properties p ON t.property_id = p.id
        WHERE t.id = $tenant_id AND p.landlord_id = $landlord_id
    ");
    
    if (!$tenant) {
        $error = "Tenant not found or doesn't belong to you";
    } else {
        // Check if email exists for another tenant
        $existing = getSingleRow("SELECT id FROM tenants WHERE email = '$email' AND id != $tenant_id");
        if ($existing) {
            $error = "Email already in use by another tenant";
        } else {
            $conn->begin_transaction();
            
            try {
                // Update tenant
                $sql = "UPDATE tenants SET 
                        name = '$name', 
                        email = '$email', 
                        phone = '$phone',
                        lease_start = '$lease_start',
                        lease_end = '$lease_end'
                        WHERE id = $tenant_id";
                
                if ($conn->query($sql)) {
                    // If property changed
                    if ($property_id != $tenant['current_property_id']) {
                        // Check if new property is available
                        $new_property = getSingleRow("
                            SELECT * FROM properties 
                            WHERE id = $property_id AND landlord_id = $landlord_id AND status = 'available'
                        ");
                        
                        if (!$new_property) {
                            throw new Exception("New property is not available");
                        }
                        
                        // Update old property status
                        $conn->query("UPDATE properties SET status = 'available' WHERE id = {$tenant['current_property_id']}");
                        
                        // Update new property status
                        $conn->query("UPDATE properties SET status = 'occupied' WHERE id = $property_id");
                        
                        // Update rental record
                        $conn->query("
                            UPDATE rentals SET 
                                property_id = $property_id,
                                rent_amount = {$new_property['price']},
                                lease_start = '$lease_start',
                                lease_end = '$lease_end'
                            WHERE tenant_id = $tenant_id AND status = 'active'
                        ");
                        
                        // Update tenant's property_id
                        $conn->query("UPDATE tenants SET property_id = $property_id WHERE id = $tenant_id");
                        
                        // Notify tenant about property change
                        createNotification(
                            $tenant_id,
                            'property_change',
                            'Property Assignment Changed',
                            "You have been reassigned to {$new_property['title']}",
                            'tenant-dashboard.php'
                        );
                    } else {
                        // Just update rental dates
                        $conn->query("
                            UPDATE rentals SET 
                                lease_start = '$lease_start',
                                lease_end = '$lease_end'
                            WHERE tenant_id = $tenant_id AND status = 'active'
                        ");
                    }
                    
                    $conn->commit();
                    $message = "Tenant updated successfully";
                } else {
                    throw new Exception("Error updating tenant");
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Error updating tenant: " . $e->getMessage();
            }
        }
    }
}

// Handle Delete Tenant
if (isset($_GET['delete'])) {
    $tenant_id = intval($_GET['delete']);
    
    // Verify tenant belongs to landlord's property
    $tenant = getSingleRow("
        SELECT t.*, p.id as property_id 
        FROM tenants t
        JOIN properties p ON t.property_id = p.id
        WHERE t.id = $tenant_id AND p.landlord_id = $landlord_id
    ");
    
    if ($tenant) {
        $conn->begin_transaction();
        
        try {
            // Delete tenant (cascade will handle rentals and payments)
            $sql = "DELETE FROM tenants WHERE id = $tenant_id";
            
            if ($conn->query($sql)) {
                // Update property status to available
                $conn->query("UPDATE properties SET status = 'available' WHERE id = {$tenant['property_id']}");
                
                $conn->commit();
                $message = "Tenant removed successfully";
            } else {
                throw new Exception("Error deleting tenant");
            }
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error deleting tenant: " . $e->getMessage();
        }
    } else {
        $error = "Tenant not found or doesn't belong to you";
    }
}

// Handle Send Reminder
if (isset($_POST['send_reminder'])) {
    $tenant_id = intval($_POST['tenant_id']);
    $reminder_type = $_POST['reminder_type'];
    $custom_message = sanitize($_POST['custom_message'] ?? '');
    
    $tenant = getSingleRow("
        SELECT t.*, p.title as property_name 
        FROM tenants t
        JOIN properties p ON t.property_id = p.id
        WHERE t.id = $tenant_id AND p.landlord_id = $landlord_id
    ");
    
    if ($tenant) {
        $title = '';
        $message = '';
        $link = '';
        
        switch ($reminder_type) {
            case 'payment':
                $title = 'Payment Reminder';
                $message = "Dear {$tenant['name']}, this is a reminder to pay your rent for " . date('F Y') . ".";
                $link = 'make-payment.php';
                break;
            case 'maintenance':
                $title = 'Maintenance Reminder';
                $message = "Please ensure any maintenance issues are reported through the system.";
                $link = 'maintenance.php';
                break;
            case 'lease':
                $lease_end = date('d M Y', strtotime($tenant['lease_end']));
                $title = 'Lease Expiry Reminder';
                $message = "Your lease for {$tenant['property_name']} will expire on $lease_end. Please contact us to discuss renewal.";
                $link = 'contact.php';
                break;
            case 'custom':
                $title = 'Message from Landlord';
                $message = $custom_message;
                break;
        }
        
        if (createNotification($tenant_id, 'reminder', $title, $message, $link)) {
            $message = "Reminder sent successfully to {$tenant['name']}";
        } else {
            $error = "Error sending reminder";
        }
    }
}

// Get filter parameters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$status = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$property_filter = isset($_GET['property']) ? intval($_GET['property']) : '';

// Build query for tenants
$query = "
    SELECT 
        t.*, 
        p.id as property_id, 
        p.title as property_name, 
        p.price as rent_amount,
        p.address as property_address,
        (SELECT COUNT(*) FROM payments 
         JOIN rentals r ON payments.rental_id = r.id 
         WHERE r.tenant_id = t.id AND payments.status = 'pending') as pending_payments,
        (SELECT COUNT(*) FROM payments 
         JOIN rentals r ON payments.rental_id = r.id 
         WHERE r.tenant_id = t.id AND payments.status = 'overdue') as overdue_payments,
        (SELECT SUM(amount) FROM payments 
         JOIN rentals r ON payments.rental_id = r.id 
         WHERE r.tenant_id = t.id AND payments.status = 'verified') as total_paid
    FROM tenants t
    JOIN properties p ON t.property_id = p.id
    WHERE p.landlord_id = $landlord_id
";

if ($search) {
    $query .= " AND (t.name LIKE '%$search%' OR t.email LIKE '%$search%' OR t.phone LIKE '%$search%')";
}

if ($property_filter) {
    $query .= " AND p.id = $property_filter";
}

if ($status == 'active') {
    $query .= " AND t.lease_end >= CURDATE()";
} elseif ($status == 'expiring') {
    $query .= " AND t.lease_end BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
} elseif ($status == 'expired') {
    $query .= " AND t.lease_end < CURDATE()";
}

$query .= " ORDER BY t.created_at DESC";

// Get tenants
$tenants_result = safeQuery($query);
$tenants = [];
if ($tenants_result) {
    while ($row = $tenants_result->fetch_assoc()) {
        $tenants[] = $row;
    }
}

// Get properties for dropdown (available and occupied)
$properties = getRows("
    SELECT id, title, price, status 
    FROM properties 
    WHERE landlord_id = $landlord_id 
    ORDER BY 
        CASE status 
            WHEN 'available' THEN 1 
            WHEN 'occupied' THEN 2 
            ELSE 3 
        END,
        title ASC
");

// Get statistics
$stats_query = "
    SELECT 
        COUNT(DISTINCT t.id) as total_tenants,
        SUM(CASE WHEN t.lease_end >= CURDATE() THEN 1 ELSE 0 END) as active_tenants,
        SUM(CASE WHEN t.lease_end BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as expiring_soon,
        SUM(CASE WHEN t.lease_end < CURDATE() THEN 1 ELSE 0 END) as expired_leases,
        COALESCE(SUM(p.rent_amount), 0) as total_monthly_rent
    FROM tenants t
    JOIN properties p ON t.property_id = p.id
    WHERE p.landlord_id = $landlord_id
";

$stats = getSingleRow($stats_query) ?: [
    'total_tenants' => 0,
    'active_tenants' => 0,
    'expiring_soon' => 0,
    'expired_leases' => 0,
    'total_monthly_rent' => 0
];

// Get tenant for editing
$edit_tenant = null;
if (isset($_GET['edit'])) {
    $tenant_id = intval($_GET['edit']);
    $edit_tenant = getSingleRow("
        SELECT t.*, p.id as property_id, p.title as property_name
        FROM tenants t
        JOIN properties p ON t.property_id = p.id
        WHERE t.id = $tenant_id AND p.landlord_id = $landlord_id
    ");
}
?>

<?php include 'header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-people"></i> Tenants Management</h2>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTenantModal">
        <i class="bi bi-plus-circle"></i> Add New Tenant
    </button>
</div>

<!-- Statistics Cards -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Total Tenants</h6>
                        <h3 class="mb-0"><?php echo $stats['total_tenants']; ?></h3>
                    </div>
                    <i class="bi bi-people display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-success text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Active</h6>
                        <h3 class="mb-0"><?php echo $stats['active_tenants']; ?></h3>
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
                        <h6 class="text-white-50">Expiring Soon</h6>
                        <h3 class="mb-0"><?php echo $stats['expiring_soon']; ?></h3>
                        <small>Next 30 days</small>
                    </div>
                    <i class="bi bi-clock-history display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-3 mb-3">
        <div class="card bg-info text-white">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50">Monthly Revenue</h6>
                        <h3 class="mb-0">KSh <?php echo number_format($stats['total_monthly_rent'], 2); ?></h3>
                    </div>
                    <i class="bi bi-cash-stack display-4 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Search and Filter Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search by name, email or phone" 
                       value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-3">
                <select name="property" class="form-select">
                    <option value="">All Properties</option>
                    <?php foreach($properties as $prop): ?>
                        <option value="<?php echo $prop['id']; ?>" <?php echo $property_filter == $prop['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($prop['title']); ?> (<?php echo ucfirst($prop['status']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $status == 'active' ? 'selected' : ''; ?>>Active Leases</option>
                    <option value="expiring" <?php echo $status == 'expiring' ? 'selected' : ''; ?>>Expiring Soon</option>
                    <option value="expired" <?php echo $status == 'expired' ? 'selected' : ''; ?>>Expired Leases</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i> Filter
                </button>
            </div>
        </form>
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

<!-- Tenants Table -->
<div class="card shadow">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <i class="bi bi-list"></i> 
            Tenants List 
            <span class="badge bg-secondary"><?php echo count($tenants); ?></span>
        </h5>
        <div class="btn-group">
            <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
                <i class="bi bi-printer"></i> Print
            </button>
            <a href="export-tenants.php" class="btn btn-sm btn-outline-success">
                <i class="bi bi-download"></i> Export
            </a>
        </div>
    </div>
    <div class="card-body">
        <?php if (!empty($tenants)): ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th>Contact</th>
                            <th>Property</th>
                            <th>Rent</th>
                            <th>Lease Period</th>
                            <th>Payment Status</th>
                            <th>Total Paid</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($tenants as $tenant): 
                            $lease_end = strtotime($tenant['lease_end']);
                            $today = time();
                            $days_remaining = round(($lease_end - $today) / (60 * 60 * 24));
                            
                            $lease_status = '';
                            $lease_badge = '';
                            
                            if ($days_remaining < 0) {
                                $lease_status = 'Expired';
                                $lease_badge = 'danger';
                            } elseif ($days_remaining <= 30) {
                                $lease_status = 'Expiring Soon';
                                $lease_badge = 'warning';
                            } else {
                                $lease_status = 'Active';
                                $lease_badge = 'success';
                            }
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($tenant['name']); ?></strong><br>
                                    <small class="text-muted">Since: <?php echo date('d/m/Y', strtotime($tenant['created_at'])); ?></small>
                                </td>
                                <td>
                                    <i class="bi bi-envelope"></i> <?php echo htmlspecialchars($tenant['email']); ?><br>
                                    <i class="bi bi-telephone"></i> <?php echo htmlspecialchars($tenant['phone']); ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($tenant['property_name']); ?></strong><br>
                                    <small class="text-muted"><?php echo htmlspecialchars(substr($tenant['property_address'], 0, 30)); ?>...</small>
                                </td>
                                <td>
                                    <strong class="text-primary">KSh <?php echo number_format($tenant['rent_amount'], 2); ?></strong><br>
                                    <small class="text-muted">per month</small>
                                </td>
                                <td>
                                    <?php echo date('d/m/Y', strtotime($tenant['lease_start'])); ?> - <br>
                                    <?php echo date('d/m/Y', strtotime($tenant['lease_end'])); ?>
                                    <br>
                                    <span class="badge bg-<?php echo $lease_badge; ?>"><?php echo $lease_status; ?></span>
                                    <?php if ($days_remaining > 0 && $days_remaining <= 30): ?>
                                        <small class="text-warning d-block"><?php echo $days_remaining; ?> days left</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($tenant['overdue_payments'] > 0): ?>
                                        <span class="badge bg-danger"><?php echo $tenant['overdue_payments']; ?> Overdue</span>
                                    <?php endif; ?>
                                    <?php if ($tenant['pending_payments'] > 0): ?>
                                        <span class="badge bg-warning"><?php echo $tenant['pending_payments']; ?> Pending</span>
                                    <?php endif; ?>
                                    <?php if ($tenant['overdue_payments'] == 0 && $tenant['pending_payments'] == 0): ?>
                                        <span class="badge bg-success">All Paid</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong>KSh <?php echo number_format($tenant['total_paid'] ?? 0, 2); ?></strong>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" 
                                                data-bs-toggle="dropdown">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li>
                                                <a class="dropdown-item" href="?edit=<?php echo $tenant['id']; ?>" 
                                                   data-bs-toggle="modal" data-bs-target="#editTenantModal<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-pencil"></i> Edit
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="tenant-profile.php?id=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-person"></i> View Profile
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item" href="payments.php?tenant=<?php echo $tenant['id']; ?>">
                                                    <i class="bi bi-cash"></i> Payment History
                                                </a>
                                            </li>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <a class="dropdown-item" href="#" onclick="showReminderModal(<?php echo $tenant['id']; ?>, '<?php echo htmlspecialchars($tenant['name']); ?>')">
                                                    <i class="bi bi-bell"></i> Send Reminder
                                                </a>
                                            </li>
                                            <li>
                                                <a class="dropdown-item text-danger" href="?delete=<?php echo $tenant['id']; ?>" 
                                                   onclick="return confirm('Are you sure you want to remove this tenant? This will free up the property but all payment history will be lost.')">
                                                    <i class="bi bi-trash"></i> Remove
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox display-1"></i>
                <p class="mt-3">No tenants found</p>
                <?php if ($search || $property_filter || $status): ?>
                    <a href="tenants.php" class="btn btn-primary">Clear Filters</a>
                <?php else: ?>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTenantModal">
                        Add Your First Tenant
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Tenant Modal -->
<div class="modal fade" id="addTenantModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Tenant</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone" class="form-control" placeholder="0712345678" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                            <small class="text-muted">Minimum 6 characters</small>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Select Property</label>
                        <select name="property_id" class="form-select" required>
                            <option value="">Choose property...</option>
                            <?php foreach($properties as $prop): ?>
                                <?php if ($prop['status'] == 'available'): ?>
                                <option value="<?php echo $prop['id']; ?>">
                                    <?php echo htmlspecialchars($prop['title']); ?> - KSh <?php echo number_format($prop['price'], 2); ?>/mo
                                </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <?php 
                        $available_count = count(array_filter($properties, function($p) { return $p['status'] == 'available'; }));
                        if ($available_count == 0): 
                        ?>
                            <small class="text-danger">No available properties. Please add a property first or free up an occupied one.</small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Lease Start Date</label>
                            <input type="date" name="lease_start" class="form-control" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Lease End Date</label>
                            <input type="date" name="lease_end" class="form-control" 
                                   value="<?php echo date('Y-m-d', strtotime('+1 year')); ?>" required>
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        <strong>Note:</strong> Adding a tenant will automatically:
                        <ul class="mb-0 mt-2">
                            <li>Mark the selected property as occupied</li>
                            <li>Create a rental agreement record</li>
                            <li>Send welcome notification to tenant</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_tenant" class="btn btn-primary" 
                            <?php echo $available_count == 0 ? 'disabled' : ''; ?>>
                        Add Tenant
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Tenant Modals -->
<?php foreach($tenants as $tenant): ?>
<div class="modal fade" id="editTenantModal<?php echo $tenant['id']; ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Tenant: <?php echo htmlspecialchars($tenant['name']); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="tenant_id" value="<?php echo $tenant['id']; ?>">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control" 
                                   value="<?php echo htmlspecialchars($tenant['name']); ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo htmlspecialchars($tenant['email']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone" class="form-control" 
                               value="<?php echo htmlspecialchars($tenant['phone']); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Select Property</label>
                        <select name="property_id" class="form-select" required>
                            <option value="">Choose property...</option>
                            <?php foreach($properties as $prop): ?>
                                <?php if ($prop['status'] == 'available' || $prop['id'] == $tenant['property_id']): ?>
                                <option value="<?php echo $prop['id']; ?>" 
                                        <?php echo $prop['id'] == $tenant['property_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($prop['title']); ?> - 
                                    KSh <?php echo number_format($prop['price'], 2); ?>/mo
                                    (<?php echo ucfirst($prop['status']); ?>)
                                </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Lease Start Date</label>
                            <input type="date" name="lease_start" class="form-control" 
                                   value="<?php echo $tenant['lease_start']; ?>" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Lease End Date</label>
                            <input type="date" name="lease_end" class="form-control" 
                                   value="<?php echo $tenant['lease_end']; ?>" required>
                        </div>
                    </div>
                    
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i>
                        <strong>Warning:</strong> Changing the property will:
                        <ul class="mb-0 mt-2">
                            <li>Free up the current property</li>
                            <li>Assign the tenant to the new property</li>
                            <li>Update rental agreement dates</li>
                        </ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_tenant" class="btn btn-primary">Update Tenant</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Reminder Modal -->
<div class="modal fade" id="reminderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Send Reminder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="tenant_id" id="reminder_tenant_id">
                <div class="modal-body">
                    <p id="reminder_tenant_name"></p>
                    
                    <div class="mb-3">
                        <label class="form-label">Reminder Type</label>
                        <select name="reminder_type" class="form-select" id="reminder_type" onchange="toggleCustomMessage()">
                            <option value="payment">Payment Reminder</option>
                            <option value="maintenance">Maintenance Reminder</option>
                            <option value="lease">Lease Expiry Reminder</option>
                            <option value="custom">Custom Message</option>
                        </select>
                    </div>
                    
                    <div class="mb-3" id="custom_message_div" style="display: none;">
                        <label class="form-label">Custom Message</label>
                        <textarea name="custom_message" class="form-control" rows="3" placeholder="Type your message here..."></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        The tenant will receive a notification in their dashboard.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="send_reminder" class="btn btn-primary">Send Reminder</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let reminderModal;

document.addEventListener('DOMContentLoaded', function() {
    reminderModal = new bootstrap.Modal(document.getElementById('reminderModal'));
});

function showReminderModal(tenantId, tenantName) {
    document.getElementById('reminder_tenant_id').value = tenantId;
    document.getElementById('reminder_tenant_name').innerHTML = 
        '<strong>Sending reminder to: ' + escapeHtml(tenantName) + '</strong>';
    reminderModal.show();
}

function toggleCustomMessage() {
    const type = document.getElementById('reminder_type').value;
    const customDiv = document.getElementById('custom_message_div');
    
    if (type === 'custom') {
        customDiv.style.display = 'block';
        document.getElementById('custom_message').setAttribute('required', 'required');
    } else {
        customDiv.style.display = 'none';
        document.getElementById('custom_message').removeAttribute('required');
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}
</script>

<?php include 'footer.php'; ?>
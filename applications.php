<?php
require_once 'config.php';

if (!isLoggedIn() || getUserRole() != 'landlord') {
    redirect('login.php?type=landlord', 'Please login as landlord', 'warning');
}

$landlord_id = $_SESSION['user_id'];

// Handle application action
if (isset($_GET['action']) && isset($_GET['id'])) {
    $app_id = intval($_GET['id']);
    $action = $_GET['action'];
    
    // Get application details
    $app = $conn->query("
        SELECT a.*, p.title as property_name, p.id as property_id, p.price, 
               u.name as tenant_name, u.email as tenant_email, u.phone as tenant_phone
        FROM applications a
        JOIN properties p ON a.property_id = p.id
        JOIN users u ON a.tenant_id = u.id
        WHERE a.id = $app_id AND p.landlord_id = $landlord_id
    ")->fetch_assoc();
    
    if ($app) {
        if ($action == 'approve') {
            // Check if property is still available
            $property_check = $conn->query("SELECT status FROM properties WHERE id = {$app['property_id']}")->fetch_assoc();
            
            if ($property_check['status'] == 'available') {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Create rental
                    $lease_start = date('Y-m-d');
                    $lease_end = date('Y-m-d', strtotime('+1 year'));
                    
                    $sql = "INSERT INTO rentals (property_id, tenant_id, landlord_id, rent_amount, lease_start, lease_end) 
                            VALUES ({$app['property_id']}, {$app['tenant_id']}, $landlord_id, {$app['price']}, '$lease_start', '$lease_end')";
                    $conn->query($sql);
                    
                    // Update property status
                    $conn->query("UPDATE properties SET status = 'occupied' WHERE id = {$app['property_id']}");
                    
                    // Update application status
                    $conn->query("UPDATE applications SET status = 'approved', reviewed_by = $landlord_id, reviewed_at = NOW() WHERE id = $app_id");
                    
                    // Notify tenant
                    createNotification(
                        $app['tenant_id'],
                        'application_status',
                        'Application Approved',
                        "Your application for {$app['property_name']} has been approved! You can now make payments.",
                        'tenant-dashboard.php'
                    );
                    
                    $conn->commit();
                    $message = "Application approved and tenant assigned successfully";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Error approving application";
                }
            } else {
                $error = "Property is no longer available";
            }
        } elseif ($action == 'reject') {
            $conn->query("UPDATE applications SET status = 'rejected', reviewed_by = $landlord_id, reviewed_at = NOW() WHERE id = $app_id");
            
            createNotification(
                $app['tenant_id'],
                'application_status',
                'Application Status Update',
                "Your application for {$app['property_name']} was not approved at this time.",
                'properties.php'
            );
            
            $message = "Application rejected";
        }
    }
}

// Get applications
$applications = $conn->query("
    SELECT a.*, p.title as property_name, p.price, 
           u.name as tenant_name, u.email as tenant_email, u.phone as tenant_phone,
           p.status as property_status
    FROM applications a
    JOIN properties p ON a.property_id = p.id
    JOIN users u ON a.tenant_id = u.id
    WHERE p.landlord_id = $landlord_id
    ORDER BY 
        CASE a.status 
            WHEN 'pending' THEN 1 
            WHEN 'approved' THEN 2 
            WHEN 'rejected' THEN 3 
        END,
        a.applied_date DESC
");
?>

<?php include 'header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-file-text"></i> Rental Applications</h2>
</div>

<?php if (isset($message)): ?>
    <div class="alert alert-success"><?php echo $message; ?></div>
<?php endif; ?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger"><?php echo $error; ?></div>
<?php endif; ?>

<div class="card shadow">
    <div class="card-body">
        <?php if ($applications->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Property</th>
                            <th>Tenant</th>
                            <th>Contact</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($app = $applications->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($app['applied_date'])); ?></td>
                                <td>
                                    <strong><?php echo $app['property_name']; ?></strong><br>
                                    <small>KSh <?php echo number_format($app['price']); ?>/mo</small>
                                </td>
                                <td><?php echo $app['tenant_name']; ?></td>
                                <td>
                                    <small>
                                        <i class="bi bi-envelope"></i> <?php echo $app['tenant_email']; ?><br>
                                        <i class="bi bi-telephone"></i> <?php echo $app['tenant_phone']; ?>
                                    </small>
                                </td>
                                <td>
                                    <?php if ($app['message']): ?>
                                        <button type="button" class="btn btn-sm btn-outline-info" 
                                                data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($app['message']); ?>">
                                            <i class="bi bi-chat-dots"></i> View
                                        </button>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php 
                                        echo $app['status'] == 'pending' ? 'warning' : 
                                            ($app['status'] == 'approved' ? 'success' : 'danger'); 
                                    ?>">
                                        <?php echo ucfirst($app['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($app['status'] == 'pending' && $app['property_status'] == 'available'): ?>
                                        <a href="?action=approve&id=<?php echo $app['id']; ?>" 
                                           class="btn btn-sm btn-success"
                                           onclick="return confirm('Approve this application and assign the property?')">
                                            <i class="bi bi-check-circle"></i> Approve
                                        </a>
                                        <a href="?action=reject&id=<?php echo $app['id']; ?>" 
                                           class="btn btn-sm btn-danger"
                                           onclick="return confirm('Reject this application?')">
                                            <i class="bi bi-x-circle"></i> Reject
                                        </a>
                                    <?php elseif($app['status'] == 'pending' && $app['property_status'] != 'available'): ?>
                                        <span class="text-danger small">Property not available</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted text-center py-5">
                <i class="bi bi-inbox display-1 d-block"></i>
                No applications yet
            </p>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
<?php
require_once 'config.php';

if (!isLoggedIn() || getUserRole() != 'tenant') {
    redirect('login.php?type=tenant', 'Please login as tenant', 'warning');
}

$tenant_id = $_SESSION['user_id'];
$rental = getActiveRental($tenant_id);

if (!$rental) {
    redirect('tenant-dashboard.php', 'You need an active rental to submit maintenance requests', 'warning');
}

// Handle new request
if (isset($_POST['submit_request'])) {
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $category = sanitize($_POST['category']);
    $priority = sanitize($_POST['priority']);
    
    // Handle image upload
    $image_path = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'maintenance_' . time() . '_' . uniqid() . '.' . $ext;
        $target = UPLOAD_PATH . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $image_path = 'uploads/' . $filename;
        }
    }
    
    $sql = "INSERT INTO maintenance_requests (rental_id, tenant_id, title, description, category, priority, image_path) 
            VALUES ({$rental['id']}, $tenant_id, '$title', '$description', '$category', '$priority', '$image_path')";
    
    if ($conn->query($sql)) {
        // Notify landlord
        createNotification(
            $rental['landlord_id'],
            'maintenance_update',
            'New Maintenance Request',
            "Tenant has submitted a $priority priority maintenance request: $title",
            'maintenance-requests.php'
        );
        
        $success = "Maintenance request submitted successfully";
    } else {
        $error = "Error submitting request";
    }
}

// Get user's requests
$requests = $conn->query("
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
");
?>

<?php include 'header.php'; ?>

<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-plus-circle"></i> New Request</h5>
            </div>
            <div class="card-body">
                <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g., Leaking faucet" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select name="category" class="form-select" required>
                            <option value="plumbing">Plumbing</option>
                            <option value="electrical">Electrical</option>
                            <option value="appliance">Appliance</option>
                            <option value="structural">Structural</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select" required>
                            <option value="low">Low - Can wait</option>
                            <option value="medium">Medium - Needs attention</option>
                            <option value="high">High - Urgent</option>
                            <option value="emergency">🚨 Emergency - Immediate danger</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3" required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Photo (Optional)</label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                    
                    <button type="submit" name="submit_request" class="btn btn-primary w-100">
                        Submit Request
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-md-8">
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-tools"></i> My Requests</h5>
            </div>
            <div class="card-body">
                <?php if ($requests->num_rows > 0): ?>
                    <div class="list-group">
                        <?php while($request = $requests->fetch_assoc()): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h6 class="mb-1"><?php echo $request['title']; ?></h6>
                                        <small class="text-muted">
                                            <?php echo date('d M Y', strtotime($request['created_at'])); ?> | 
                                            Category: <?php echo ucfirst($request['category']); ?>
                                        </small>
                                        <p class="mb-1 mt-2"><?php echo $request['description']; ?></p>
                                        
                                        <?php if ($request['image_path']): ?>
                                            <a href="<?php echo $request['image_path']; ?>" target="_blank" class="btn btn-sm btn-outline-primary mt-2">
                                                <i class="bi bi-image"></i> View Photo
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-<?php 
                                            echo $request['priority'] == 'emergency' ? 'danger' : 
                                                ($request['priority'] == 'high' ? 'warning' : 
                                                ($request['priority'] == 'medium' ? 'info' : 'secondary')); 
                                        ?> mb-2">
                                            <?php echo ucfirst($request['priority']); ?>
                                        </span>
                                        <br>
                                        <span class="badge bg-<?php 
                                            echo $request['status'] == 'pending' ? 'warning' : 
                                                ($request['status'] == 'in_progress' ? 'info' : 
                                                ($request['status'] == 'completed' ? 'success' : 'secondary')); 
                                        ?>">
                                            <?php echo str_replace('_', ' ', ucfirst($request['status'])); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-5">
                        <i class="bi bi-tools display-1 d-block"></i>
                        No maintenance requests yet
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
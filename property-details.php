<?php
require_once 'config.php';

$property_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get property details
$property = getSingleRow("
    SELECT p.*, u.name as landlord_name, u.phone as landlord_phone, u.email as landlord_email,
           u.profile_image as landlord_image
    FROM properties p 
    JOIN users u ON p.landlord_id = u.id 
    WHERE p.id = $property_id
");

if (!$property) {
    redirect('properties.php', 'Property not found', 'danger');
}

// Get additional images
$additional_images = getRows("SELECT * FROM property_images WHERE property_id = $property_id");

// Get similar properties
$similar_properties = getRows("
    SELECT * FROM properties 
    WHERE status = 'available' AND id != $property_id 
    AND bedrooms = {$property['bedrooms']} 
    LIMIT 3
");

// Handle application
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['apply'])) {
    if (!isLoggedIn()) {
        redirect('login.php', 'Please login to apply for this property', 'warning');
    }
    
    if (!isTenant()) {
        redirect("property-details.php?id=$property_id", 'Only tenants can apply for properties', 'danger');
    }
    
    $tenant_id = $_SESSION['user_id'];
    $message = sanitize($_POST['message']);
    
    // Check if already applied
    $existing = getSingleRow("
        SELECT id FROM applications 
        WHERE property_id = $property_id AND tenant_id = $tenant_id
    ");
    
    if ($existing) {
        $apply_error = "You have already applied for this property";
    } else {
        // Check if tenant already has an active rental
        $active_rental = getSingleRow("SELECT id FROM rentals WHERE tenant_id = $tenant_id AND status = 'active'");
        if ($active_rental) {
            $apply_error = "You already have an active rental. Please complete that lease first.";
        } else {
            $sql = "INSERT INTO applications (property_id, tenant_id, message) 
                    VALUES ($property_id, $tenant_id, '$message')";
            
            if ($conn->query($sql)) {
                // Notify landlord
                createNotification(
                    $property['landlord_id'],
                    'application_status',
                    'New Rental Application',
                    "A tenant has applied for {$property['title']}",
                    "applications.php"
                );
                
                $apply_success = "Application submitted successfully! The landlord will review your application.";
            } else {
                $apply_error = "Error submitting application";
            }
        }
    }
}
?>

<?php include 'header.php'; ?>

<div class="row">
    <div class="col-lg-8">
        <!-- Property Images -->
        <div class="card mb-4">
            <div id="propertyCarousel" class="carousel slide" data-bs-ride="carousel">
                <div class="carousel-inner">
                    <?php if (!empty($property['image_path']) && file_exists($property['image_path'])): ?>
                        <div class="carousel-item active">
                            <img src="<?php echo htmlspecialchars($property['image_path']); ?>" class="d-block w-100" style="height: 400px; object-fit: cover;" alt="<?php echo htmlspecialchars($property['title']); ?>">
                        </div>
                    <?php endif; ?>
                    
                    <?php foreach($additional_images as $index => $img): ?>
                        <div class="carousel-item <?php echo (!$property['image_path'] && $index == 0) ? 'active' : ''; ?>">
                            <img src="<?php echo htmlspecialchars($img['image_path']); ?>" class="d-block w-100" style="height: 400px; object-fit: cover;" alt="<?php echo htmlspecialchars($property['title']); ?>">
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if (empty($property['image_path']) && empty($additional_images)): ?>
                        <div class="carousel-item active">
                            <div class="bg-light d-flex align-items-center justify-content-center" style="height: 400px;">
                                <i class="bi bi-building display-1 text-muted"></i>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($property['image_path']) || !empty($additional_images)): ?>
                    <button class="carousel-control-prev" type="button" data-bs-target="#propertyCarousel" data-bs-slide="prev">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Previous</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#propertyCarousel" data-bs-slide="next">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Next</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Property Details -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h2 class="fw-bold"><?php echo htmlspecialchars($property['title']); ?></h2>
                        <p class="text-muted">
                            <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars($property['address']); ?>
                        </p>
                    </div>
                    <span class="badge bg-<?php 
                        echo $property['status'] == 'available' ? 'success' : 
                            ($property['status'] == 'occupied' ? 'warning' : 'secondary'); 
                    ?> p-3">
                        <?php echo ucfirst($property['status']); ?>
                    </span>
                </div>
                
                <div class="row text-center mb-4">
                    <div class="col-4">
                        <div class="bg-light p-3 rounded">
                            <i class="bi bi-door-open fs-3 text-primary"></i>
                            <h6 class="mt-2"><?php echo $property['bedrooms']; ?> Bedrooms</h6>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="bg-light p-3 rounded">
                            <i class="bi bi-droplet fs-3 text-primary"></i>
                            <h6 class="mt-2"><?php echo $property['bathrooms']; ?> Bathrooms</h6>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="bg-light p-3 rounded">
                            <i class="bi bi-rulers fs-3 text-primary"></i>
                            <h6 class="mt-2"><?php echo $property['size_sqft']; ?> sqft</h6>
                        </div>
                    </div>
                </div>
                
                <h5 class="fw-bold">Description</h5>
                <p class="mb-4"><?php echo nl2br(htmlspecialchars($property['description'])); ?></p>
                
                <h5 class="fw-bold">Amenities</h5>
                <div class="row mb-4">
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li><i class="bi bi-check-lg text-success"></i> 24/7 Security</li>
                            <li><i class="bi bi-check-lg text-success"></i> Parking Space</li>
                            <li><i class="bi bi-check-lg text-success"></i> Water Included</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li><i class="bi bi-check-lg text-success"></i> Garbage Collection</li>
                            <li><i class="bi bi-check-lg text-success"></i> Internet Ready</li>
                            <li><i class="bi bi-check-lg text-success"></i> Backup Generator</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="col-lg-4">
        <!-- Price Card -->
        <div class="card mb-4">
            <div class="card-body text-center">
                <h3 class="text-primary fw-bold mb-2">KSh <?php echo number_format($property['price']); ?></h3>
                <p class="text-muted">per month</p>
                
                <?php if ($property['status'] == 'available'): ?>
                    <?php if (isLoggedIn() && isTenant()): ?>
                        <?php if (hasActiveRental($_SESSION['user_id'])): ?>
                            <button class="btn btn-secondary w-100" disabled>
                                <i class="bi bi-exclamation-circle"></i> You already have an active rental
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-primary w-100 btn-lg" data-bs-toggle="modal" data-bs-target="#applyModal">
                                <i class="bi bi-file-text"></i> Apply to Rent
                            </button>
                        <?php endif; ?>
                    <?php elseif (!isLoggedIn()): ?>
                        <a href="login.php" class="btn btn-primary w-100 btn-lg">
                            <i class="bi bi-box-arrow-in-right"></i> Login to Apply
                        </a>
                    <?php elseif (isLandlord()): ?>
                        <a href="manage-properties.php?edit=<?php echo $property['id']; ?>" class="btn btn-outline-primary w-100">
                            <i class="bi bi-pencil"></i> Edit Property
                        </a>
                    <?php endif; ?>
                <?php else: ?>
                    <button class="btn btn-secondary w-100" disabled>
                        <i class="bi bi-clock"></i> Not Available
                    </button>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Landlord Info -->
        <div class="card mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0">Listed by</h5>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="bg-primary bg-opacity-10 rounded-circle p-3 me-3">
                        <?php if (!empty($property['landlord_image']) && file_exists($property['landlord_image'])): ?>
                            <img src="<?php echo htmlspecialchars($property['landlord_image']); ?>" class="rounded-circle" width="50" height="50" style="object-fit: cover;">
                        <?php else: ?>
                            <i class="bi bi-person-circle fs-3 text-primary"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($property['landlord_name']); ?></h6>
                        <p class="text-muted small mb-0">
                            <i class="bi bi-telephone"></i> <?php echo htmlspecialchars($property['landlord_phone']); ?>
                        </p>
                        <p class="text-muted small mb-0">
                            <i class="bi bi-envelope"></i> <?php echo htmlspecialchars($property['landlord_email']); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Similar Properties -->
        <?php if (!empty($similar_properties)): ?>
        <div class="card">
            <div class="card-header bg-white">
                <h5 class="mb-0">Similar Properties</h5>
            </div>
            <div class="card-body">
                <?php foreach($similar_properties as $sim): ?>
                <div class="d-flex mb-3">
                    <?php if (!empty($sim['image_path']) && file_exists($sim['image_path'])): ?>
                        <img src="<?php echo htmlspecialchars($sim['image_path']); ?>" style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px;" class="me-3">
                    <?php else: ?>
                        <div class="bg-light d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; border-radius: 8px;">
                            <i class="bi bi-building fs-2 text-muted"></i>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h6 class="mb-1"><?php echo htmlspecialchars($sim['title']); ?></h6>
                        <p class="text-primary fw-bold mb-1">KSh <?php echo number_format($sim['price']); ?></p>
                        <a href="property-details.php?id=<?php echo $sim['id']; ?>" class="small">View Details</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Application Modal -->
<div class="modal fade" id="applyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Apply for <?php echo htmlspecialchars($property['title']); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <?php if (isset($apply_error)): ?>
                        <div class="alert alert-danger"><?php echo $apply_error; ?></div>
                    <?php endif; ?>
                    
                    <?php if (isset($apply_success)): ?>
                        <div class="alert alert-success"><?php echo $apply_success; ?></div>
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label class="form-label">Message to Landlord (Optional)</label>
                        <textarea name="message" class="form-control" rows="4" placeholder="Tell the landlord about yourself, your occupation, why you're interested in this property..."></textarea>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        <strong>What happens next?</strong><br>
                        The landlord will review your application and contact you within 24-48 hours. If approved, you'll be able to make payments and move in.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="apply" class="btn btn-primary">Submit Application</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
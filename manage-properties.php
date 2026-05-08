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

// Handle Add Property
if (isset($_POST['add_property'])) {
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $address = sanitize($_POST['address']);
    $price = floatval($_POST['price']);
    $bedrooms = intval($_POST['bedrooms']);
    $bathrooms = intval($_POST['bathrooms']);
    $size_sqft = intval($_POST['size_sqft']);
    $status = sanitize($_POST['status']);
    
    // Handle image upload
    $image_path = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $filename = 'property_' . time() . '_' . uniqid() . '.' . $ext;
        $target = UPLOAD_PATH . $filename;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $image_path = 'uploads/' . $filename;
        }
    }
    
    $sql = "INSERT INTO properties (title, description, address, price, bedrooms, bathrooms, size_sqft, image_path, status, landlord_id) 
            VALUES ('$title', '$description', '$address', $price, $bedrooms, $bathrooms, $size_sqft, '$image_path', '$status', $landlord_id)";
    
    if ($conn->query($sql)) {
        $property_id = $conn->insert_id;
        
        // Handle multiple images upload
        if (isset($_FILES['additional_images']) && !empty($_FILES['additional_images']['name'][0])) {
            $files = $_FILES['additional_images'];
            for ($i = 0; $i < count($files['name']); $i++) {
                if ($files['error'][$i] == 0) {
                    $ext = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
                    $filename = 'property_' . $property_id . '_' . time() . '_' . $i . '.' . $ext;
                    $target = UPLOAD_PATH . $filename;
                    
                    if (move_uploaded_file($files['tmp_name'][$i], $target)) {
                        $is_primary = ($i == 0) ? 1 : 0;
                        $img_path = 'uploads/' . $filename;
                        $conn->query("INSERT INTO property_images (property_id, image_path, is_primary) VALUES ($property_id, '$img_path', $is_primary)");
                    }
                }
            }
        }
        
        $message = "Property added successfully";
    } else {
        $error = "Error adding property: " . $conn->error;
    }
}

// Handle Edit Property
if (isset($_POST['edit_property'])) {
    $property_id = intval($_POST['property_id']);
    $title = sanitize($_POST['title']);
    $description = sanitize($_POST['description']);
    $address = sanitize($_POST['address']);
    $price = floatval($_POST['price']);
    $bedrooms = intval($_POST['bedrooms']);
    $bathrooms = intval($_POST['bathrooms']);
    $size_sqft = intval($_POST['size_sqft']);
    $status = sanitize($_POST['status']);
    
    // Verify property belongs to landlord
    $property = getSingleRow("SELECT * FROM properties WHERE id = $property_id AND landlord_id = $landlord_id");
    if (!$property) {
        $error = "Property not found";
    } else {
        $sql = "UPDATE properties SET 
                title = '$title', 
                description = '$description', 
                address = '$address', 
                price = $price, 
                bedrooms = $bedrooms, 
                bathrooms = $bathrooms, 
                size_sqft = $size_sqft, 
                status = '$status' 
                WHERE id = $property_id AND landlord_id = $landlord_id";
        
        if ($conn->query($sql)) {
            // Handle new main image upload
            if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
                $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'property_' . time() . '_' . uniqid() . '.' . $ext;
                $target = UPLOAD_PATH . $filename;
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
                    $image_path = 'uploads/' . $filename;
                    $conn->query("UPDATE properties SET image_path = '$image_path' WHERE id = $property_id");
                }
            }
            
            $message = "Property updated successfully";
        } else {
            $error = "Error updating property: " . $conn->error;
        }
    }
}

// Handle Delete Property
if (isset($_GET['delete'])) {
    $property_id = intval($_GET['delete']);
    
    // Check if property has active tenants
    $has_tenant = getSingleRow("SELECT id FROM tenants WHERE property_id = $property_id");
    if ($has_tenant) {
        $error = "Cannot delete property with assigned tenants";
    } else {
        $sql = "DELETE FROM properties WHERE id = $property_id AND landlord_id = $landlord_id";
        if ($conn->query($sql)) {
            $message = "Property deleted successfully";
        } else {
            $error = "Error deleting property";
        }
    }
}

// Get property for editing
$edit_property = null;
if (isset($_GET['edit'])) {
    $property_id = intval($_GET['edit']);
    $edit_property = getSingleRow("SELECT * FROM properties WHERE id = $property_id AND landlord_id = $landlord_id");
}

// Get all properties for this landlord
$properties = getRows("SELECT * FROM properties WHERE landlord_id = $landlord_id ORDER BY created_at DESC");
?>

<?php include 'header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-gear"></i> Manage Properties</h2>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPropertyModal">
        <i class="bi bi-plus-circle"></i> Add New Property
    </button>
</div>

<?php if ($message): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo $error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Properties List -->
<div class="row">
    <?php if (!empty($properties)): ?>
        <?php foreach($properties as $property): ?>
            <div class="col-md-6 col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="position-relative">
                        <?php if (!empty($property['image_path']) && file_exists($property['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($property['image_path']); ?>" class="card-img-top" style="height: 200px; object-fit: cover;" alt="<?php echo htmlspecialchars($property['title']); ?>">
                        <?php else: ?>
                            <div class="bg-light text-center py-5" style="height: 200px;">
                                <i class="bi bi-building display-1 text-muted"></i>
                            </div>
                        <?php endif; ?>
                        <span class="price-tag">KSh <?php echo number_format($property['price']); ?>/mo</span>
                    </div>
                    
                    <div class="card-body">
                        <h5 class="card-title"><?php echo htmlspecialchars($property['title']); ?></h5>
                        <p class="card-text text-muted small">
                            <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars(substr($property['address'], 0, 50)); ?>...
                        </p>
                        
                        <div class="d-flex justify-content-between mb-3">
                            <span><i class="bi bi-door-open"></i> <?php echo $property['bedrooms']; ?> Beds</span>
                            <span><i class="bi bi-droplet"></i> <?php echo $property['bathrooms']; ?> Baths</span>
                            <span><i class="bi bi-rulers"></i> <?php echo $property['size_sqft']; ?> sqft</span>
                        </div>
                        
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="badge bg-<?php 
                                echo $property['status'] == 'available' ? 'success' : 
                                    ($property['status'] == 'occupied' ? 'warning' : 'secondary'); 
                            ?>">
                                <?php echo ucfirst($property['status']); ?>
                            </span>
                            
                            <div class="btn-group">
                                <a href="?edit=<?php echo $property['id']; ?>" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPropertyModal<?php echo $property['id']; ?>">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <a href="?delete=<?php echo $property['id']; ?>" 
                                   class="btn btn-sm btn-outline-danger"
                                   onclick="return confirm('Are you sure you want to delete this property? This action cannot be undone.')">
                                    <i class="bi bi-trash"></i>
                                </a>
                                <a href="property-details.php?id=<?php echo $property['id']; ?>" class="btn btn-sm btn-outline-info">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Property Modal for each property -->
            <div class="modal fade" id="editPropertyModal<?php echo $property['id']; ?>" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Property</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="property_id" value="<?php echo $property['id']; ?>">
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Property Title</label>
                                        <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($property['title']); ?>" required>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-select">
                                            <option value="available" <?php echo $property['status'] == 'available' ? 'selected' : ''; ?>>Available</option>
                                            <option value="occupied" <?php echo $property['status'] == 'occupied' ? 'selected' : ''; ?>>Occupied</option>
                                            <option value="maintenance" <?php echo $property['status'] == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Address</label>
                                    <textarea name="address" class="form-control" rows="2" required><?php echo htmlspecialchars($property['address']); ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Price (KSh)</label>
                                        <input type="number" name="price" class="form-control" value="<?php echo $property['price']; ?>" required>
                                    </div>
                                    
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Bedrooms</label>
                                        <input type="number" name="bedrooms" class="form-control" value="<?php echo $property['bedrooms']; ?>" required>
                                    </div>
                                    
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Bathrooms</label>
                                        <input type="number" name="bathrooms" class="form-control" value="<?php echo $property['bathrooms']; ?>" required>
                                    </div>
                                    
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">Size (sqft)</label>
                                        <input type="number" name="size_sqft" class="form-control" value="<?php echo $property['size_sqft']; ?>" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="4" required><?php echo htmlspecialchars($property['description']); ?></textarea>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Property Image (Leave empty to keep current)</label>
                                    <input type="file" name="image" class="form-control" accept="image/*">
                                    <?php if (!empty($property['image_path'])): ?>
                                        <small class="text-muted">Current image: <a href="<?php echo $property['image_path']; ?>" target="_blank">View</a></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="edit_property" class="btn btn-primary">Update Property</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info text-center">
                <i class="bi bi-info-circle"></i> You haven't added any properties yet. Click the "Add New Property" button to get started.
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Add Property Modal -->
<div class="modal fade" id="addPropertyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Property</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Property Title</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g., Modern 2-Bedroom Apartment" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="available">Available</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2" placeholder="e.g., Westlands, Nairobi" required></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Price (KSh)</label>
                            <input type="number" name="price" class="form-control" placeholder="35000" required>
                        </div>
                        
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Bedrooms</label>
                            <input type="number" name="bedrooms" class="form-control" placeholder="2" required>
                        </div>
                        
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Bathrooms</label>
                            <input type="number" name="bathrooms" class="form-control" placeholder="2" required>
                        </div>
                        
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Size (sqft)</label>
                            <input type="number" name="size_sqft" class="form-control" placeholder="850" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4" placeholder="Describe the property, amenities, nearby facilities..." required></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Main Property Image</label>
                        <input type="file" name="image" class="form-control" accept="image/*" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Additional Images (Optional)</label>
                        <input type="file" name="additional_images[]" class="form-control" accept="image/*" multiple>
                        <small class="text-muted">You can select multiple images</small>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> After adding the property, tenants will be able to view it and apply.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_property" class="btn btn-primary">Add Property</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- If editing, trigger the edit modal -->
<?php if ($edit_property): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var editModal = new bootstrap.Modal(document.getElementById('editPropertyModal<?php echo $edit_property['id']; ?>'));
        editModal.show();
    });
</script>
<?php endif; ?>

<?php include 'footer.php'; ?>
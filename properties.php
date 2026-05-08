<?php
require_once 'config.php';

// Build query based on filters
$where = ["status = 'available'"];

if (isset($_GET['location']) && !empty($_GET['location'])) {
    $location = sanitize($_GET['location']);
    $where[] = "address LIKE '%$location%'";
}

if (isset($_GET['bedrooms']) && !empty($_GET['bedrooms'])) {
    $bedrooms = intval($_GET['bedrooms']);
    $where[] = "bedrooms >= $bedrooms";
}

if (isset($_GET['price_range']) && !empty($_GET['price_range'])) {
    $range = $_GET['price_range'];
    if ($range == '0-15000') {
        $where[] = "price <= 15000";
    } elseif ($range == '15001-30000') {
        $where[] = "price BETWEEN 15001 AND 30000";
    } elseif ($range == '30001-50000') {
        $where[] = "price BETWEEN 30001 AND 50000";
    } elseif ($range == '50001+') {
        $where[] = "price >= 50001";
    }
}

$where_clause = implode(" AND ", $where);

// Get total count for pagination
$total_properties = getSingleRow("SELECT COUNT(*) as total FROM properties WHERE $where_clause");
$total = $total_properties['total'] ?? 0;

// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 9;
$offset = ($page - 1) * $limit;
$total_pages = ceil($total / $limit);

// Get properties
$properties = getRows("
    SELECT p.*, u.name as landlord_name 
    FROM properties p 
    JOIN users u ON p.landlord_id = u.id 
    WHERE $where_clause 
    ORDER BY p.created_at DESC 
    LIMIT $offset, $limit
");
?>

<?php include 'header.php'; ?>

<!-- Search Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <input type="text" name="location" class="form-control" placeholder="Location" value="<?php echo htmlspecialchars($_GET['location'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <select name="bedrooms" class="form-select">
                    <option value="">Bedrooms</option>
                    <option value="1" <?php echo (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '1') ? 'selected' : ''; ?>>1 Bedroom</option>
                    <option value="2" <?php echo (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '2') ? 'selected' : ''; ?>>2 Bedrooms</option>
                    <option value="3" <?php echo (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '3') ? 'selected' : ''; ?>>3 Bedrooms</option>
                    <option value="4" <?php echo (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '4') ? 'selected' : ''; ?>>4+ Bedrooms</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="price_range" class="form-select">
                    <option value="">Price Range</option>
                    <option value="0-15000" <?php echo (isset($_GET['price_range']) && $_GET['price_range'] == '0-15000') ? 'selected' : ''; ?>>Under 15,000</option>
                    <option value="15001-30000" <?php echo (isset($_GET['price_range']) && $_GET['price_range'] == '15001-30000') ? 'selected' : ''; ?>>15,000 - 30,000</option>
                    <option value="30001-50000" <?php echo (isset($_GET['price_range']) && $_GET['price_range'] == '30001-50000') ? 'selected' : ''; ?>>30,000 - 50,000</option>
                    <option value="50001+" <?php echo (isset($_GET['price_range']) && $_GET['price_range'] == '50001+') ? 'selected' : ''; ?>>Above 50,000</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i> Search
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Results Count -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2>Available Properties</h2>
    <p class="text-muted">Found <?php echo $total; ?> properties</p>
</div>

<!-- Properties Grid -->
<div class="row g-4">
    <?php if (!empty($properties)): ?>
        <?php foreach($properties as $property): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card property-card h-100">
                <div class="position-relative">
                    <?php if (!empty($property['image_path']) && file_exists($property['image_path'])): ?>
                        <img src="<?php echo htmlspecialchars($property['image_path']); ?>" class="card-img-top" alt="<?php echo htmlspecialchars($property['title']); ?>">
                    <?php else: ?>
                        <div class="bg-light text-center py-5">
                            <i class="bi bi-building display-1 text-muted"></i>
                        </div>
                    <?php endif; ?>
                    <span class="price-tag">KSh <?php echo number_format($property['price']); ?>/mo</span>
                </div>
                
                <div class="card-body">
                    <h5 class="card-title"><?php echo htmlspecialchars($property['title']); ?></h5>
                    <p class="card-text text-muted">
                        <i class="bi bi-geo-alt"></i> <?php echo htmlspecialchars(substr($property['address'], 0, 50)); ?>...
                    </p>
                    
                    <div class="d-flex justify-content-between mb-3">
                        <span><i class="bi bi-door-open"></i> <?php echo $property['bedrooms']; ?> Beds</span>
                        <span><i class="bi bi-droplet"></i> <?php echo $property['bathrooms']; ?> Baths</span>
                        <span><i class="bi bi-rulers"></i> <?php echo $property['size_sqft']; ?> sqft</span>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="badge bg-success">Available</span>
                        <a href="property-details.php?id=<?php echo $property['id']; ?>" class="btn btn-primary">
                            View Details <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="col-12">
            <nav aria-label="Page navigation">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">Previous</a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
        
    <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info text-center">
                <i class="bi bi-info-circle display-4 d-block mb-3"></i>
                <h4>No properties found</h4>
                <p>Try adjusting your search filters or check back later for new listings.</p>
                <a href="properties.php" class="btn btn-primary">Clear Filters</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include 'footer.php'; ?>
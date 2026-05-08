<?php require_once 'config.php'; ?>

<?php include 'header.php'; ?>

<!-- Hero Section -->
<section class="hero-section text-white text-center py-5" style="background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%); border-radius: 24px; margin-bottom: 3rem;">
    <div class="container py-5">
        <h1 class="display-4 fw-bold mb-4">Find Your Perfect Home</h1>
        <p class="lead mb-4">Discover amazing properties for rent across Kenya. Safe, secure, and easy payments with M-Pesa.</p>
        <form class="row g-3 justify-content-center" action="properties.php" method="GET">
            <div class="col-md-4">
                <input type="text" name="location" class="form-control form-control-lg" placeholder="Location (e.g., Nairobi)">
            </div>
            <div class="col-md-3">
                <select name="price_range" class="form-select form-select-lg">
                    <option value="">Price Range</option>
                    <option value="0-15000">Under 15,000</option>
                    <option value="15001-30000">15,000 - 30,000</option>
                    <option value="30001-50000">30,000 - 50,000</option>
                    <option value="50001+">Above 50,000</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-light btn-lg w-100">
                    <i class="bi bi-search"></i> Search
                </button>
            </div>
        </form>
    </div>
</section>

<!-- Featured Properties -->
<section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold">Featured Properties</h2>
        <a href="properties.php" class="btn btn-outline-primary">View All <i class="bi bi-arrow-right"></i></a>
    </div>
    
    <div class="row g-4">
        <?php
        $featured = getRows("
            SELECT p.*, u.name as landlord_name 
            FROM properties p 
            JOIN users u ON p.landlord_id = u.id 
            WHERE p.status = 'available' 
            ORDER BY p.created_at DESC 
            LIMIT 6
        ");
        
        foreach ($featured as $property):
        ?>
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
                        <span class="badge bg-success status-available">Available</span>
                        <a href="property-details.php?id=<?php echo $property['id']; ?>" class="btn btn-primary">
                            View Details <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- How It Works -->
<section class="py-5 bg-white rounded-4 shadow-sm mb-5">
    <div class="container">
        <h2 class="text-center fw-bold mb-5">How It Works</h2>
        <div class="row g-4">
            <div class="col-md-3 text-center">
                <div class="rounded-circle bg-primary bg-opacity-10 p-4 d-inline-block mb-3">
                    <i class="bi bi-search display-4 text-primary"></i>
                </div>
                <h5>1. Find Property</h5>
                <p class="text-muted">Browse through available properties and find your perfect match</p>
            </div>
            <div class="col-md-3 text-center">
                <div class="rounded-circle bg-success bg-opacity-10 p-4 d-inline-block mb-3">
                    <i class="bi bi-file-text display-4 text-success"></i>
                </div>
                <h5>2. Apply to Rent</h5>
                <p class="text-muted">Submit your application and wait for landlord verification</p>
            </div>
            <div class="col-md-3 text-center">
                <div class="rounded-circle bg-warning bg-opacity-10 p-4 d-inline-block mb-3">
                    <i class="bi bi-cash display-4 text-warning"></i>
                </div>
                <h5>3. Pay via M-Pesa</h5>
                <p class="text-muted">Make secure rent payments using M-Pesa paybill</p>
            </div>
            <div class="col-md-3 text-center">
                <div class="rounded-circle bg-info bg-opacity-10 p-4 d-inline-block mb-3">
                    <i class="bi bi-house-heart display-4 text-info"></i>
                </div>
                <h5>4. Move In & Report</h5>
                <p class="text-muted">Move in and report any maintenance issues easily</p>
            </div>
        </div>
    </div>
</section>

<!-- Call to Action -->
<?php if (!isLoggedIn()): ?>
<section class="text-center py-5 bg-primary text-white rounded-4">
    <div class="container">
        <h2 class="fw-bold mb-4">Ready to Get Started?</h2>
        <p class="lead mb-4">Join thousands of satisfied tenants and landlords using RentManager</p>
        <div class="row justify-content-center">
            <div class="col-md-3">
                <a href="register.php" class="btn btn-light btn-lg w-100 mb-2">Register Now</a>
            </div>
            <div class="col-md-3">
                <a href="login.php" class="btn btn-outline-light btn-lg w-100">Login</a>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<?php include 'footer.php'; ?>
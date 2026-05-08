    </div> <!-- Close main-content container -->
</div> <!-- Close main-content -->

<footer class="footer">
    <div class="container">
        <div class="row">
            <div class="col-md-4 mb-4">
                <h5><i class="bi bi-building"></i> <?php echo SITE_NAME; ?></h5>
                <p class="text-white-50">Your trusted partner for rental management with secure M-Pesa integration.</p>
                <div class="social-links">
                    <a href="#" class="me-2"><i class="bi bi-facebook fs-5"></i></a>
                    <a href="#" class="me-2"><i class="bi bi-twitter fs-5"></i></a>
                    <a href="#" class="me-2"><i class="bi bi-instagram fs-5"></i></a>
                    <a href="#"><i class="bi bi-linkedin fs-5"></i></a>
                </div>
            </div>
            
            <div class="col-md-2 mb-4">
                <h6>Quick Links</h6>
                <ul class="list-unstyled">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="properties.php">Properties</a></li>
                    <li><a href="about.php">About Us</a></li>
                    <li><a href="contact.php">Contact</a></li>
                </ul>
            </div>
            
            <div class="col-md-3 mb-4">
                <h6>For Landlords</h6>
                <ul class="list-unstyled">
                    <li><a href="register.php?type=landlord">List Property</a></li>
                    <li><a href="login.php?type=landlord">Manage Rentals</a></li>
                    <li><a href="pricing.php">Pricing</a></li>
                </ul>
            </div>
            
            <div class="col-md-3 mb-4">
                <h6>For Tenants</h6>
                <ul class="list-unstyled">
                    <li><a href="register.php?type=tenant">Find a Home</a></li>
                    <li><a href="login.php?type=tenant">Pay Rent</a></li>
                    <li><a href="maintenance.php">Report Issue</a></li>
                </ul>
            </div>
        </div>
        
        <hr class="bg-white opacity-25">
        
        <div class="row">
            <div class="col-md-6">
                <p class="mb-0 text-white-50">&copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
            </div>
            <div class="col-md-6 text-md-end">
                <a href="privacy.php" class="text-white-50 me-3">Privacy Policy</a>
                <a href="terms.php" class="text-white-50">Terms of Service</a>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        document.querySelectorAll('.alert').forEach(function(alert) {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 5000);
    
    // Mark notifications as read when clicked
    document.querySelectorAll('.dropdown-item[href]').forEach(function(item) {
        item.addEventListener('click', function() {
            // You can add AJAX call here to mark as read
        });
    });
</script>
</body>
</html>
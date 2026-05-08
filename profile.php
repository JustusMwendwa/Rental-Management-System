<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect($_SESSION['user_type'] == 'landlord' ? 'landlord-login.php' : 'tenant-login.php');
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$message = '';
$error = '';

// Get user data based on type
if ($user_type == 'landlord') {
    $user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();
} else {
    $user = $conn->query("SELECT * FROM tenants WHERE id = $user_id")->fetch_assoc();
}

// Handle profile update
if (isset($_POST['update_profile'])) {
    $name = sanitize($_POST['name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone']);
    
    if ($user_type == 'landlord') {
        $sql = "UPDATE users SET username = '$name', email = '$email', phone = '$phone' WHERE id = $user_id";
    } else {
        $sql = "UPDATE tenants SET name = '$name', email = '$email', phone = '$phone' WHERE id = $user_id";
    }
    
    if ($conn->query($sql)) {
        $_SESSION['user_name'] = $name;
        $message = "Profile updated successfully";
        // Refresh user data
        if ($user_type == 'landlord') {
            $user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();
        } else {
            $user = $conn->query("SELECT * FROM tenants WHERE id = $user_id")->fetch_assoc();
        }
    } else {
        $error = "Error updating profile";
    }
}

// Handle password change
if (isset($_POST['change_password'])) {
    $current = $_POST['current_password'];
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];
    
    if (password_verify($current, $user['password'])) {
        if ($new == $confirm) {
            $hashed = password_hash($new, PASSWORD_DEFAULT);
            
            if ($user_type == 'landlord') {
                $sql = "UPDATE users SET password = '$hashed' WHERE id = $user_id";
            } else {
                $sql = "UPDATE tenants SET password = '$hashed' WHERE id = $user_id";
            }
            
            if ($conn->query($sql)) {
                $message = "Password changed successfully";
            } else {
                $error = "Error changing password";
            }
        } else {
            $error = "New passwords do not match";
        }
    } else {
        $error = "Current password is incorrect";
    }
}
?>

<?php include 'header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="card shadow mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-person"></i> Profile Information</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="name" class="form-control" 
                               value="<?php echo $user_type == 'landlord' ? $user['username'] : $user['name']; ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" 
                               value="<?php echo $user['email']; ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone" class="form-control" 
                               value="<?php echo $user['phone']; ?>" required>
                    </div>
                    
                    <button type="submit" name="update_profile" class="btn btn-primary">
                        Update Profile
                    </button>
                </form>
            </div>
        </div>
        
        <div class="card shadow">
            <div class="card-header bg-warning">
                <h5 class="mb-0"><i class="bi bi-key"></i> Change Password</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    
                    <button type="submit" name="change_password" class="btn btn-warning">
                        Change Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
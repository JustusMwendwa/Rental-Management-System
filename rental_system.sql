-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 16, 2026 at 07:28 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `rental_system`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_get_overdue_payments` ()   BEGIN
    SELECT 
        p.*,
        t.name AS tenant_name,
        t.phone AS tenant_phone,
        t.email AS tenant_email,
        prop.name AS property_name,
        DATEDIFF(CURDATE(), p.due_date) AS days_overdue
    FROM payments p
    JOIN tenants t ON p.tenant_id = t.id
    JOIN properties prop ON p.property_id = prop.id
    WHERE p.status IN ('pending', 'overdue')
    AND p.due_date < CURDATE()
    ORDER BY days_overdue DESC;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_get_tenant_details` (IN `p_tenant_id` INT)   BEGIN
    SELECT 
        t.*,
        p.name AS property_name,
        p.address AS property_address,
        p.rent_amount,
        p.image_path AS property_image,
        p.type AS property_type,
        DATEDIFF(t.lease_end, CURDATE()) AS days_remaining
    FROM tenants t
    LEFT JOIN properties p ON t.property_id = p.id
    WHERE t.id = p_tenant_id;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_get_tenant_payments` (IN `p_tenant_id` INT)   BEGIN
    SELECT 
        p.*,
        prop.name AS property_name,
        DATEDIFF(p.due_date, p.payment_date) AS days_difference
    FROM payments p
    JOIN properties prop ON p.property_id = prop.id
    WHERE p.tenant_id = p_tenant_id
    ORDER BY p.payment_date DESC;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_record_mpesa_payment` (IN `p_tenant_id` INT, IN `p_property_id` INT, IN `p_amount` DECIMAL(10,2), IN `p_mpesa_code` VARCHAR(50), IN `p_phone` VARCHAR(20))   BEGIN
    DECLARE v_payment_id INT;
    
    -- Insert payment record
    INSERT INTO payments (
        tenant_id, property_id, amount, payment_date, 
        due_date, status, payment_method, mpesa_code, phone_number
    ) VALUES (
        p_tenant_id, p_property_id, p_amount, CURDATE(),
        DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'pending', 'M-Pesa',
        p_mpesa_code, p_phone
    );
    
    SET v_payment_id = LAST_INSERT_ID();
    
    -- Create notification for landlord
    INSERT INTO notifications (
        user_id, message, type
    ) 
    SELECT 
        p.landlord_id,
        CONCAT('New M-Pesa payment of KES ', p_amount, ' from tenant. Code: ', p_mpesa_code),
        'payment_reminder'
    FROM properties p
    WHERE p.id = p_property_id;
    
    SELECT v_payment_id AS payment_id;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_verify_payment` (IN `p_payment_id` INT, IN `p_landlord_id` INT)   BEGIN
    DECLARE v_tenant_id INT;
    
    -- Update payment status
    UPDATE payments 
    SET status = 'verified', 
        verified_by = p_landlord_id, 
        verified_at = NOW() 
    WHERE id = p_payment_id;
    
    -- Get tenant ID for notification
    SELECT tenant_id INTO v_tenant_id FROM payments WHERE id = p_payment_id;
    
    -- Notify tenant
    INSERT INTO notifications (tenant_id, message, type) 
    VALUES (v_tenant_id, 'Your payment has been verified. Thank you!', 'payment_reminder');
    
    SELECT 'Payment verified successfully' AS message;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `applications`
--

CREATE TABLE `applications` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `message` text DEFAULT NULL,
  `applied_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `applications`
--

INSERT INTO `applications` (`id`, `property_id`, `tenant_id`, `status`, `message`, `applied_date`, `reviewed_by`, `reviewed_at`) VALUES
(1, 1, 2, 'pending', 'i need it', '2026-03-16 17:03:40', NULL, NULL),
(2, 4, 2, 'approved', 'trttyyyyyuyuyuuuuuuuuuuuy', '2026-03-16 17:43:45', 3, '2026-03-16 17:44:31');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_requests`
--

CREATE TABLE `maintenance_requests` (
  `id` int(11) NOT NULL,
  `rental_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `category` enum('plumbing','electrical','appliance','structural','other') DEFAULT 'other',
  `priority` enum('low','medium','high','emergency') DEFAULT 'medium',
  `image_path` varchar(255) DEFAULT NULL,
  `status` enum('pending','in_progress','completed','rejected') DEFAULT 'pending',
  `assigned_to` int(11) DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` enum('payment_reminder','payment_verified','maintenance_update','application_status','general') DEFAULT 'general',
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `link` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `type`, `title`, `message`, `is_read`, `link`, `created_at`) VALUES
(1, 1, 'application_status', 'New Rental Application', 'A tenant has applied for Modern 2-Bedroom Apartment', 0, 'applications.php', '2026-03-16 17:03:40'),
(2, 2, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'tenant-dashboard.php', '2026-03-16 17:22:02'),
(3, 2, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'tenant-dashboard.php', '2026-03-16 17:32:03'),
(4, 3, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'dashboard.php', '2026-03-16 17:33:43'),
(5, 2, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'tenant-dashboard.php', '2026-03-16 17:43:23'),
(6, 3, 'application_status', 'New Rental Application', 'A tenant has applied for room', 0, 'applications.php', '2026-03-16 17:43:45'),
(7, 3, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'dashboard.php', '2026-03-16 17:44:14'),
(8, 2, 'application_status', 'Application Approved', 'Your application for room has been approved! You can now make payments.', 0, 'tenant-dashboard.php', '2026-03-16 17:44:31'),
(9, 2, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'tenant-dashboard.php', '2026-03-16 17:44:54'),
(10, 3, '', 'New Payment Submitted', 'Tenant tenant has submitted a payment of KSh 4,600.00 for 2026-03', 0, 'payments.php', '2026-03-16 17:52:24'),
(11, 2, '', 'Payment Submitted', 'Your payment of KSh 4,600.00 for 2026-03 has been submitted and is awaiting verification', 0, 'payment-history.php', '2026-03-16 17:52:24'),
(12, 3, 'general', 'Welcome Back!', 'You have successfully logged in.', 0, 'dashboard.php', '2026-03-16 17:56:29');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `rental_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `due_date` date NOT NULL,
  `month_year` varchar(7) NOT NULL,
  `status` enum('pending','verified','overdue','failed') DEFAULT 'pending',
  `mpesa_code` varchar(20) DEFAULT NULL,
  `phone_number` varchar(15) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `rental_id`, `amount`, `payment_date`, `due_date`, `month_year`, `status`, `mpesa_code`, `phone_number`, `verified_by`, `verified_at`, `created_at`) VALUES
(1, 1, 4600.00, '2026-03-16', '2026-03-16', '2026-03', 'pending', 'UXZUV458KJ', '0704304222', NULL, NULL, '2026-03-16 17:52:24');

-- --------------------------------------------------------

--
-- Table structure for table `properties`
--

CREATE TABLE `properties` (
  `id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` text NOT NULL,
  `address` text NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `bedrooms` int(11) DEFAULT 1,
  `bathrooms` int(11) DEFAULT 1,
  `size_sqft` int(11) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `status` enum('available','occupied','maintenance') DEFAULT 'available',
  `landlord_id` int(11) NOT NULL,
  `featured` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `properties`
--

INSERT INTO `properties` (`id`, `title`, `description`, `address`, `price`, `bedrooms`, `bathrooms`, `size_sqft`, `image_path`, `status`, `landlord_id`, `featured`, `created_at`) VALUES
(1, 'Modern 2-Bedroom Apartment', 'Spacious apartment with modern finishes, ample parking, and 24/7 security. Close to shopping centers and schools.', 'Westlands, Nairobi', 35000.00, 2, 2, 850, 'https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80', 'available', 1, 1, '2026-03-16 16:55:03'),
(2, 'Cozy 1-Bedroom Studio', 'Perfect for singles or couples. Fully furnished with kitchenette and high-speed internet.', 'Kilimani, Nairobi', 18000.00, 1, 1, 450, 'https://images.unsplash.com/photo-1502672260266-1c1ef2d93688?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80', 'available', 1, 1, '2026-03-16 16:55:03'),
(3, '3-Bedroom Family House', 'Spacious family home with compound, secure parking, and backup water. Garden area for kids.', 'Lavington, Nairobi', 55000.00, 3, 2, 1200, 'https://images.unsplash.com/photo-1580587771525-78b9dba3b914?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80', 'available', 1, 0, '2026-03-16 16:55:03'),
(4, 'room', 'ertrttyyyuyuyuuiuiuiuiui uiy fryuituiyoipo[ iouoiuoytu 3wse', 'westlands', 4600.00, 2, 2, 850, 'uploads/property_1773682964_69b841144a4db.jpg', 'occupied', 3, 0, '2026-03-16 17:42:44');

-- --------------------------------------------------------

--
-- Table structure for table `property_images`
--

CREATE TABLE `property_images` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_primary` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rentals`
--

CREATE TABLE `rentals` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` int(11) NOT NULL,
  `landlord_id` int(11) NOT NULL,
  `rent_amount` decimal(10,2) NOT NULL,
  `deposit_paid` tinyint(1) DEFAULT 0,
  `lease_start` date NOT NULL,
  `lease_end` date NOT NULL,
  `status` enum('active','expired','terminated') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rentals`
--

INSERT INTO `rentals` (`id`, `property_id`, `tenant_id`, `landlord_id`, `rent_amount`, `deposit_paid`, `lease_start`, `lease_end`, `status`, `created_at`) VALUES
(1, 4, 2, 3, 4600.00, 0, '2026-03-16', '2027-03-16', 'active', '2026-03-16 17:44:31');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `password` varchar(255) NOT NULL,
  `user_type` enum('landlord','tenant') DEFAULT 'tenant',
  `profile_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `password`, `user_type`, `profile_image`, `created_at`) VALUES
(1, 'John Mwangi', 'john@rentals.com', '0712345678', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'landlord', NULL, '2026-03-16 16:55:03'),
(2, 'tenant', 'tenant@gmail.com', '0704304222', '$2y$10$HdQBoajNd0aUzBWVGupT.u5oQpdK04H6q/05vdh9d8rlyaxC51KTC', 'tenant', '', '2026-03-16 16:57:32'),
(3, 'landlord', 'landlord@gmail.com', '0704304222', '$2y$10$8sqZ0TMDgnE9TzsyLj3kPO8/kcskNPlzByicalnOH2pHouUpcMdz.', 'landlord', '', '2026-03-16 17:05:40');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `applications`
--
ALTER TABLE `applications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `reviewed_by` (`reviewed_by`);

--
-- Indexes for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `rental_id` (`rental_id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `assigned_to` (`assigned_to`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `rental_id` (`rental_id`),
  ADD KEY `verified_by` (`verified_by`);

--
-- Indexes for table `properties`
--
ALTER TABLE `properties`
  ADD PRIMARY KEY (`id`),
  ADD KEY `landlord_id` (`landlord_id`);

--
-- Indexes for table `property_images`
--
ALTER TABLE `property_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `property_id` (`property_id`);

--
-- Indexes for table `rentals`
--
ALTER TABLE `rentals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `property_id` (`property_id`),
  ADD UNIQUE KEY `tenant_id` (`tenant_id`),
  ADD KEY `landlord_id` (`landlord_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `applications`
--
ALTER TABLE `applications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `property_images`
--
ALTER TABLE `property_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rentals`
--
ALTER TABLE `rentals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `applications`
--
ALTER TABLE `applications`
  ADD CONSTRAINT `applications_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applications_ibfk_2` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `applications_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD CONSTRAINT `maintenance_requests_ibfk_1` FOREIGN KEY (`rental_id`) REFERENCES `rentals` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `maintenance_requests_ibfk_2` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `maintenance_requests_ibfk_3` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`rental_id`) REFERENCES `rentals` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `properties`
--
ALTER TABLE `properties`
  ADD CONSTRAINT `properties_ibfk_1` FOREIGN KEY (`landlord_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `property_images`
--
ALTER TABLE `property_images`
  ADD CONSTRAINT `property_images_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `rentals`
--
ALTER TABLE `rentals`
  ADD CONSTRAINT `rentals_ibfk_1` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rentals_ibfk_2` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rentals_ibfk_3` FOREIGN KEY (`landlord_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

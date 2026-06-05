SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(128) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` (`id`, `full_name`, `email`, `password`) VALUES
(1, 'Hritik', 'ranaji@gmail.com', '123456');

CREATE TABLE `campaigns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `customer_type` varchar(50) NOT NULL,
  `min_order_amount` decimal(10,2) NOT NULL,
  `priority` int(11) NOT NULL,
  `discount_value` decimal(10,2) NOT NULL,
  `max_usage` int(11) NOT NULL,
  `current_usage` int(11) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `campaigns` (`name`, `customer_type`, `min_order_amount`, `priority`, `discount_value`, `max_usage`, `current_usage`, `status`) VALUES
('Premium Festival Offer', 'PREMIUM', 5000.00, 5, 20.00, 100, 0, 'ACTIVE'),
('VIP Bonus', 'VIP', 7000.00, 4, 15.00, 100, 0, 'ACTIVE'),
('Mega Sale', 'REGULAR', 3000.00, 3, 25.00, 50, 50, 'ACTIVE'),
('Regular Saver', 'REGULAR', 5000.00, 2, 10.00, 200, 0, 'ACTIVE');

CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_name` varchar(255) NOT NULL,
  `customer_type` varchar(50) NOT NULL,
  `order_amount` decimal(10,2) NOT NULL,
  `winning_campaign` varchar(255) DEFAULT NULL,
  `discount_applied` decimal(10,2) DEFAULT 0.00,
  `decision_reason` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `evaluation_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `campaign_name` varchar(255) DEFAULT NULL,
  `discount_applied` decimal(10,2) NOT NULL DEFAULT 0.00,
  `evaluation_timestamp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `allocation_reason` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;
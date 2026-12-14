-- ============================================================================
-- Digital Platform & Affiliate Directory Marketplace - Database Schema & Seed
-- Target Database: `am` (MySQL / MariaDB)
-- Language: English
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `am`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `am`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `conversions`;
DROP TABLE IF EXISTS `affiliate_clicks`;
DROP TABLE IF EXISTS `share_logs`;
DROP TABLE IF EXISTS `affiliate_links`;
DROP TABLE IF EXISTS `agent_listing_commissions`;
DROP TABLE IF EXISTS `listings`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `banners`;
DROP TABLE IF EXISTS `site_settings`;
DROP TABLE IF EXISTS `agents`;
DROP TABLE IF EXISTS `admins`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Admins (accessed exclusively via dedicated secret admin login URL)
-- ----------------------------------------------------------------------------
CREATE TABLE `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `username` VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_email` (`email`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Agents (self-registered start as `pending`; admin-created start `active`)
-- ----------------------------------------------------------------------------
CREATE TABLE `agents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agent_code` VARCHAR(32) NOT NULL,
  `full_name` VARCHAR(140) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `company_name` VARCHAR(160) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('pending','active','rejected','suspended') NOT NULL DEFAULT 'pending',
  `commission_override_type` ENUM('default','percentage','fixed') NOT NULL DEFAULT 'default',
  `commission_override_value` DECIMAL(10,2) DEFAULT NULL,
  `created_by_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `approved_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agents_code` (`agent_code`),
  UNIQUE KEY `uq_agents_email` (`email`),
  KEY `idx_agents_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(140) NOT NULL,
  `icon_class` VARCHAR(80) NOT NULL DEFAULT 'bi-grid',
  `description` VARCHAR(255) DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_slug` (`slug`),
  KEY `idx_categories_sort` (`sort_order`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Listed Websites & Digital/Business Solutions
-- ----------------------------------------------------------------------------
CREATE TABLE `listings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `slug` VARCHAR(200) NOT NULL,
  `short_description` VARCHAR(300) NOT NULL,
  `description` TEXT NOT NULL,
  `image_url` VARCHAR(500) DEFAULT NULL,
  `badge_text` VARCHAR(60) DEFAULT NULL,
  `learn_more_url` VARCHAR(500) NOT NULL,
  `buy_now_url` VARCHAR(500) NOT NULL,
  `buy_now_context` VARCHAR(120) DEFAULT 'Direct Purchase / Plans',
  `default_price` DECIMAL(10,2) NOT NULL DEFAULT 499.00,
  `commission_type` ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `commission_value` DECIMAL(10,2) NOT NULL DEFAULT 15.00,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_listings_slug` (`slug`),
  KEY `idx_listings_category` (`category_id`),
  KEY `idx_listings_sort` (`sort_order`, `is_active`),
  CONSTRAINT `fk_listings_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Per-Agent + Per-Listing Commission Overrides
-- ----------------------------------------------------------------------------
CREATE TABLE `agent_listing_commissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agent_id` INT UNSIGNED NOT NULL,
  `listing_id` INT UNSIGNED NOT NULL,
  `commission_type` ENUM('percentage','fixed') NOT NULL,
  `commission_value` DECIMAL(10,2) NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_agent_listing` (`agent_id`, `listing_id`),
  CONSTRAINT `fk_alc_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_alc_listing` FOREIGN KEY (`listing_id`) REFERENCES `listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Personalized Affiliate Links (one unique link per agent & listing)
-- ----------------------------------------------------------------------------
CREATE TABLE `affiliate_links` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agent_id` INT UNSIGNED NOT NULL,
  `listing_id` INT UNSIGNED NOT NULL,
  `share_token` VARCHAR(64) NOT NULL,
  `share_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_shared_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aff_agent_listing` (`agent_id`, `listing_id`),
  UNIQUE KEY `uq_aff_share_token` (`share_token`),
  CONSTRAINT `fk_aff_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_aff_listing` FOREIGN KEY (`listing_id`) REFERENCES `listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Share Logs (exact tracking of every share event per agent & website)
-- ----------------------------------------------------------------------------
CREATE TABLE `share_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `affiliate_link_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `listing_id` INT UNSIGNED NOT NULL,
  `channel` VARCHAR(40) NOT NULL DEFAULT 'copy',
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `shared_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_share_agent_listing` (`agent_id`, `listing_id`),
  KEY `idx_share_time` (`shared_at`),
  CONSTRAINT `fk_share_link` FOREIGN KEY (`affiliate_link_id`) REFERENCES `affiliate_links` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_share_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_share_listing` FOREIGN KEY (`listing_id`) REFERENCES `listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Affiliate Clicks
-- ----------------------------------------------------------------------------
CREATE TABLE `affiliate_clicks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `affiliate_link_id` INT UNSIGNED NOT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `listing_id` INT UNSIGNED NOT NULL,
  `click_token` VARCHAR(64) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(255) DEFAULT NULL,
  `referrer` VARCHAR(500) DEFAULT NULL,
  `clicked_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_click_token` (`click_token`),
  KEY `idx_clicks_agent` (`agent_id`, `listing_id`),
  KEY `idx_clicks_time` (`clicked_at`),
  CONSTRAINT `fk_click_link` FOREIGN KEY (`affiliate_link_id`) REFERENCES `affiliate_links` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_click_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_click_listing` FOREIGN KEY (`listing_id`) REFERENCES `listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Conversions & Commission Earnings
-- ----------------------------------------------------------------------------
CREATE TABLE `conversions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `click_id` BIGINT UNSIGNED DEFAULT NULL,
  `agent_id` INT UNSIGNED NOT NULL,
  `listing_id` INT UNSIGNED NOT NULL,
  `external_order_id` VARCHAR(100) DEFAULT NULL,
  `order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `commission_type` ENUM('percentage','fixed') NOT NULL,
  `commission_rate` DECIMAL(10,2) NOT NULL,
  `commission_amount` DECIMAL(10,2) NOT NULL,
  `status` ENUM('approved','paid','pending','cancelled') NOT NULL DEFAULT 'approved',
  `notes` VARCHAR(255) DEFAULT NULL,
  `converted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conv_agent_date` (`agent_id`, `converted_at`),
  KEY `idx_conv_listing` (`listing_id`),
  KEY `idx_conv_status` (`status`),
  CONSTRAINT `fk_conv_click` FOREIGN KEY (`click_id`) REFERENCES `affiliate_clicks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_conv_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conv_listing` FOREIGN KEY (`listing_id`) REFERENCES `listings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Hero & Promo Banners (managed live by Admin)
-- ----------------------------------------------------------------------------
CREATE TABLE `banners` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(180) NOT NULL,
  `subtitle` VARCHAR(350) NOT NULL,
  `cta_text` VARCHAR(80) DEFAULT 'Explore Directory',
  `cta_url` VARCHAR(400) DEFAULT '#listings-section',
  `badge_text` VARCHAR(80) DEFAULT 'Partner Network',
  `image_url` VARCHAR(500) DEFAULT NULL,
  `bg_gradient` VARCHAR(160) NOT NULL DEFAULT 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 55%, #0284c7 100%)',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_banners_sort` (`sort_order`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Site Settings (live configuration)
-- ----------------------------------------------------------------------------
CREATE TABLE `site_settings` (
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- ============================================================================

-- Default Admin Account: username `admin` / password `Admin@12345`
INSERT INTO `admins` (`name`, `email`, `username`, `password_hash`) VALUES
('Master Administrator', 'admin@nexusdirectory.local', 'admin', '$2y$10$JM9xx4tZQ2TqCeSa5tcySele7GHYEpNQev6PK6L5S.UhWxZObb9Se');

-- Sample Agents:
-- 1) Active agent (admin-created): alex@partnerhub.test / Agent@12345
-- 2) Active agent (approved):      priya@partnerhub.test / Agent@12345
-- 3) Pending agent (self-reg):     maya@partnerhub.test / Agent@12345
INSERT INTO `agents` (`agent_code`, `full_name`, `email`, `phone`, `company_name`, `password_hash`, `status`, `commission_override_type`, `commission_override_value`, `created_by_admin`, `approved_at`) VALUES
('AGT1001', 'Alex Rivera', 'alex@partnerhub.test', '+1-555-0142', 'Rivera Digital Growth', '$2y$10$7dZq7VR6qaJw/4Q37eUaaOC.tTnDbbmiIUuPwNZYB.G/p1Oh2S2ze', 'active', 'default', NULL, 1, NOW()),
('AGT1002', 'Priya Nair', 'priya@partnerhub.test', '+1-555-0198', 'Apex Affiliate Media', '$2y$10$7dZq7VR6qaJw/4Q37eUaaOC.tTnDbbmiIUuPwNZYB.G/p1Oh2S2ze', 'active', 'percentage', 20.00, 0, DATE_SUB(NOW(), INTERVAL 15 DAY)),
('AGT1003', 'Maya Lin', 'maya@partnerhub.test', '+1-555-0167', 'SparkReach Creators', '$2y$10$7dZq7VR6qaJw/4Q37eUaaOC.tTnDbbmiIUuPwNZYB.G/p1Oh2S2ze', 'pending', 'default', NULL, 0, NULL);

-- Categories
INSERT INTO `categories` (`id`, `name`, `slug`, `icon_class`, `description`, `sort_order`, `is_active`) VALUES
(1, 'Education Portals', 'education-portals', 'bi-mortarboard-fill', 'Online learning platforms, cohort bootcamps, and certification subscriptions.', 1, 1),
(2, 'Restaurant & Food Ordering', 'restaurant-ordering', 'bi-shop-window', 'Direct restaurant websites, digital menus, table booking, and food delivery portals.', 2, 1),
(3, 'Product & E-Commerce Stores', 'ecommerce-stores', 'bi-bag-check-fill', 'Curated retail brands, electronics, lifestyle goods, and direct-to-consumer stores.', 3, 1),
(4, 'Business & SaaS Platforms', 'business-saas', 'bi-briefcase-fill', 'Cloud software, CRM tools, booking engines, and digital service platforms.', 4, 1);

-- Dynamic Listed Websites & Digital Solutions
-- Note: learn_more_url and buy_now_url point to interactive local showcase/order pages out-of-the-box
-- so every flow works seamlessly on localhost, and Admin can change them to any external URL live!
INSERT INTO `listings` (`id`, `category_id`, `title`, `slug`, `short_description`, `description`, `image_url`, `badge_text`, `learn_more_url`, `buy_now_url`, `buy_now_context`, `default_price`, `commission_type`, `commission_value`, `sort_order`, `is_featured`, `is_active`) VALUES
(1, 1, 'EduSphere Academy', 'edusphere-academy',
 'Interactive STEM, coding, and executive certification portal with live mentor cohorts.',
 'EduSphere Academy delivers industry-recognized tech, business, and design learning tracks. Visitors can explore course syllabi on the main portal or jump straight to flexible monthly and annual Pro Subscription Plans.',
 'assets/img/listings/edusphere.svg', 'Top Partner',
 'showcase.php?slug=edusphere-academy&mode=learn',
 'showcase.php?slug=edusphere-academy&mode=buy',
 'Subscription Plans', 1299.00, 'percentage', 20.00, 1, 1, 1),

(2, 2, 'Saffron & Spice Kitchen', 'saffron-spice-kitchen',
 'Artisanal dining brand featuring live chef specials, express pickup, and online menu ordering.',
 'Saffron & Spice Kitchen connects food lovers directly to freshly prepared meals without third-party aggregator markups. Explore their culinary story or place an instant food order from their online menu.',
 'assets/img/listings/saffron.svg', 'Popular',
 'showcase.php?slug=saffron-spice-kitchen&mode=learn',
 'showcase.php?slug=saffron-spice-kitchen&mode=buy',
 'Order Menu', 499.00, 'fixed', 80.00, 2, 1, 1),

(3, 3, 'NovaGear Smart Store', 'novagear-smart-store',
 'Direct-to-consumer workspace hardware, ergonomic accessories, and smart travel gear.',
 'NovaGear engineers minimalist desk setups, USB-C docks, and smart accessories backed by a 2-year warranty. Browse product specs or head directly to the flagship checkout store.',
 'assets/img/listings/novagear.svg', 'High Ticket',
 'showcase.php?slug=novagear-smart-store&mode=learn',
 'showcase.php?slug=novagear-smart-store&mode=buy',
 'Product Store', 2499.00, 'percentage', 12.00, 3, 1, 1),

(4, 4, 'CloudDesk CRM Suite', 'clouddesk-crm-suite',
 'All-in-one client pipeline, invoicing, and automated appointment platform for growing teams.',
 'CloudDesk replaces fragmented spreadsheets with unified deal tracking, automated client follow-ups, and team analytics. Learn about integrations or activate a Business Workspace plan directly.',
 'assets/img/listings/clouddesk.svg', 'SaaS Recurring',
 'showcase.php?slug=clouddesk-crm-suite&mode=learn',
 'showcase.php?slug=clouddesk-crm-suite&mode=buy',
 'Team Pricing', 1999.00, 'percentage', 25.00, 4, 1, 1),

(5, 1, 'LinguaBridge Live', 'linguabridge-live',
 '1-on-1 certified language tutoring and IELTS/TOEFL prep memberships for global learners.',
 'LinguaBridge pairs students with certified language coaches via interactive video classrooms. View curriculum details or select a tutoring bundle on the subscription page.',
 'assets/img/listings/linguabridge.svg', 'New',
 'showcase.php?slug=linguabridge-live&mode=learn',
 'showcase.php?slug=linguabridge-live&mode=buy',
 'Tutoring Plans', 999.00, 'percentage', 18.00, 5, 0, 1),

(6, 2, 'UrbanCrust Artisan Bakery', 'urbancrust-bakery',
 'Sourdough loaves, corporate brunch boxes, and same-day pastry ordering portal.',
 'UrbanCrust bakes small-batch artisan breads and gourmet catering trays daily. Discover their ingredients or order freshly baked boxes directly from the online bakery menu.',
 'assets/img/listings/urbancrust.svg', 'Local Favorite',
 'showcase.php?slug=urbancrust-bakery&mode=learn',
 'showcase.php?slug=urbancrust-bakery&mode=buy',
 'Bakery Menu', 399.00, 'fixed', 65.00, 6, 0, 1);

-- Per-agent + per-listing custom commission override example
INSERT INTO `agent_listing_commissions` (`agent_id`, `listing_id`, `commission_type`, `commission_value`) VALUES
(1, 4, 'percentage', 30.00);

-- Sample Affiliate Links & Share Logs for Alex (agent_id=1) and Priya (agent_id=2)
INSERT INTO `affiliate_links` (`id`, `agent_id`, `listing_id`, `share_token`, `share_count`, `last_shared_at`) VALUES
(1, 1, 1, 'AGT1001-L1', 5, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 1, 2, 'AGT1001-L2', 3, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 1, 3, 'AGT1001-L3', 2, DATE_SUB(NOW(), INTERVAL 12 DAY)),
(4, 1, 4, 'AGT1001-L4', 4, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(5, 2, 1, 'AGT1002-L1', 6, DATE_SUB(NOW(), INTERVAL 5 HOUR));

INSERT INTO `share_logs` (`affiliate_link_id`, `agent_id`, `listing_id`, `channel`, `ip_address`, `shared_at`) VALUES
(1, 1, 1, 'whatsapp', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(1, 1, 1, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 10 DAY)),
(1, 1, 1, 'web_share', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(1, 1, 1, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 6 HOUR)),
(1, 1, 1, 'whatsapp', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 1, 2, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 18 DAY)),
(2, 1, 2, 'twitter', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 9 DAY)),
(2, 1, 2, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 1, 3, 'email', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 25 DAY)),
(3, 1, 3, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 12 DAY)),
(4, 1, 4, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 40 DAY)),
(4, 1, 4, 'whatsapp', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 15 DAY)),
(4, 1, 4, 'copy', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(4, 1, 4, 'web_share', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(5, 2, 1, 'whatsapp', '127.0.0.1', DATE_SUB(NOW(), INTERVAL 5 HOUR));

INSERT INTO `affiliate_clicks` (`id`, `affiliate_link_id`, `agent_id`, `listing_id`, `click_token`, `ip_address`, `referrer`, `clicked_at`) VALUES
(1, 1, 1, 1, 'clk_demo_1001', '127.0.0.1', 'https://whatsapp.com', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(2, 4, 1, 4, 'clk_demo_1002', '127.0.0.1', 'https://linkedin.com', DATE_SUB(NOW(), INTERVAL 12 DAY)),
(3, 3, 1, 3, 'clk_demo_1003', '127.0.0.1', 'https://google.com', DATE_SUB(NOW(), INTERVAL 95 DAY)),
(4, 2, 1, 2, 'clk_demo_1004', '127.0.0.1', 'https://x.com', DATE_SUB(NOW(), INTERVAL 410 DAY)),
(5, 5, 2, 1, 'clk_demo_2001', '127.0.0.1', 'https://whatsapp.com', DATE_SUB(NOW(), INTERVAL 4 HOUR));

-- Sample Conversions spanning Last Day, Last Month, Last Year, and >1 Year (From Beginning)
INSERT INTO `conversions` (`click_id`, `agent_id`, `listing_id`, `external_order_id`, `order_amount`, `commission_type`, `commission_rate`, `commission_amount`, `status`, `notes`, `converted_at`) VALUES
(1, 1, 1, 'ORD-EDU-9041', 1299.00, 'percentage', 20.00, 259.80, 'approved', 'Annual Pro Plan purchase', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 1, 4, 'ORD-CRM-7712', 3998.00, 'percentage', 30.00, 1199.40, 'approved', 'Team Workspace 2 seats', DATE_SUB(NOW(), INTERVAL 11 DAY)),
(3, 1, 3, 'ORD-NOV-5503', 2499.00, 'percentage', 12.00, 299.88, 'paid', 'NovaGear Dock Bundle', DATE_SUB(NOW(), INTERVAL 94 DAY)),
(4, 1, 2, 'ORD-SAF-3108', 499.00, 'fixed', 80.00, 80.00, 'paid', 'Chef Tasting Box Order', DATE_SUB(NOW(), INTERVAL 405 DAY)),
(5, 2, 1, 'ORD-EDU-9088', 1299.00, 'percentage', 20.00, 259.80, 'approved', 'Student Annual Subscription', DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- Homepage Hero Banners
INSERT INTO `banners` (`title`, `subtitle`, `cta_text`, `cta_url`, `badge_text`, `bg_gradient`, `sort_order`, `is_active`) VALUES
('Curated Digital Platforms & Partner Marketplace',
 'Discover verified education portals, direct restaurant ordering sites, e-commerce brands, and SaaS tools. Explore, buy directly, or share as an approved partner agent.',
 'Browse Platforms', '#listings-section', 'Live Partner Directory',
 'linear-gradient(135deg, #132644 0%, #00A8D6 60%, #22C55E 100%)', 1, 1),

('Earn Recurring & Direct Affiliate Commissions',
 'Approved partner agents generate personalized tracking links for any listed website, monitor exact share counts, and track earnings across day, month, year, and all-time.',
 'Join Partner Program', 'agent-register.php', 'Up to 30% Commission',
 'linear-gradient(135deg, #132644 0%, #00A8D6 55%, #22C55E 100%)', 2, 1);

-- Site Settings
INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES
('site_name', 'AffiliateHub'),
('site_tagline', 'CONNECT • SHARE • EARN'),
('hero_eyebrow', 'Verified Digital Solutions'),
('footer_text', 'AffiliateHub — Connect, share, and earn with verified digital platforms and partner programs.'),
('support_email', 'support@affiliatehub.local'),
('currency_symbol', '₹'),
('webhook_secret', 'affiliatehub_wh_secret_2026');

# Real-Time Promotional Ticket Allocation System

An automated, high-concurrency backend solution built to match, validate, and allocate targeted discount campaigns to customer orders in real time. This system features fully integrated **User Authentication**, a dynamic **Customer Portal**, and a comprehensive **Admin Dashboard** to streamline campaign management and order processing.

---

## 🚀 Overview

In modern e-commerce and ticketing platforms, distributing promotional discounts efficiently without causing race conditions or over-allocating limited vouchers is a significant engineering challenge. 

This project implements an intelligent, automated backend evaluation engine using **PHP & MySQL**. It dynamically processes incoming customer orders against active marketing campaigns based on priority tiers, strict usage limits, and spending thresholds, ensuring optimal business revenue and an exploit-free user experience.

---

## ✨ Key Features

### 🔐 Robust Security & Authentication
* **User Management:** Secure user registration (`registration.php`) and login system (`login.php`) with password hashing and session management (`logout.php`).
* **Role-Based Access Control (RBAC):** Distinct interfaces and permission layers for **Customers** and **Administrators** to prevent unauthorized data access.

### 🎯 Real-Time Promotion Engine (`promo_scheduler.php`)
* **Priority Tiering:** Evaluates multiple overlapping campaigns and intelligently matches customers with the highest-value eligible tier.
* **Dynamic Validation:** Automatically checks business constraints in real time before applying any discount:
    * **Spending Minimums:** Ensures the order total meets the baseline campaign criteria.
    * **Usage Limits:** Keeps track of global counter limits to guarantee a campaign halts immediately once promotional inventory is exhausted.
    * **Expiration Tracking:** Screens timestamps to ensure only live campaigns are triggered.

### 📊 Campaign Administration & Infrastructure
* **Admin Control Panel:** Dedicated workspace to initialize, pause, and monitor campaigns (`initiate-campaign.php`).
* **Flexible Schema:** Supports both relational storage (`login_register.sql`, `database.php`) and fast-access static configuration structures via JSON (`campaigns.json`).
* **Lightweight API Layer:** Clean endpoint integration (`api.php`) to easily connect asynchronous frontend elements or external services.

---

## 🛠️ Tech Stack

* **Backend:** PHP 8.x (Procedural/Object-Oriented hybrid architecture)
* **Database:** MySQL (Relational data modeling, transactional safety)
* **Configuration:** JSON (For highly mutable campaign configuration management)
* **Frontend:** HTML5, CSS3 (`style.css`), Vanilla JavaScript for asynchronous API polling

---

## 📁 Repository Structure

```text
├── api.php                  # Central API gateway for processing allocation requests
├── campaigns.json           # Real-time state configuration for active/paused promos
├── database.php             # PDO/MySQLi database connector and lifecycle manager
├── index.php                # System landing page and routing hub
├── initiate-campaign.php    # Admin portal interface to spin up new promotional rules
├── login.php                # Authentication gateway for users and admins
├── login_register.sql       # Database schema initialization script
├── logout.php               # Session destruction handler
├── promo_scheduler.php      # Core logic engine handling matching and eligibility rules
├── registration.php         # New user onboarding processing system
├── style.css                # Global application stylesheet and UI design
└── README.md                # System documentation


⚙️ Installation & Setup
Prerequisites
A local PHP environment (e.g., XAMPP, WAMP, Local Laragon, or a native LAMP stack)

PHP 7.4 or higher (PHP 8.x highly recommended)

MySQL Server

Step-by-Step Configuration
Clone the Repository:

Bash
git clone [https://github.com/Hritik530/Real-Time-Promotional-Ticket-Allocation.git](https://github.com/Hritik530/Real-Time-Promotional-Ticket-Allocation.git)
cd Real-Time-Promotional-Ticket-Allocation
Database Setup:

Open your MySQL administration tool (like phpMyAdmin).

Create a new database named ticket_allocation (or your preferred name).

Import the login_register.sql file to set up the necessary tables:

Bash
mysql -u your_username -p ticket_allocation < login_register.sql
Configure Environment Details:

Open database.php and update your database connection settings if necessary:

PHP
$host = "localhost";
$db_user = "your_username";
$db_pass = "your_password";
$db_name = "ticket_allocation";
Launch the System:

Move the project directory to your web root folder (e.g., htdocs or var/www/html).

Navigate to http://localhost/Real-Time-Promotional-Ticket-Allocation/index.php in your web browser.

🔄 Core Allocation Workflow
Order Placement: A user initiates an order or ticket purchase via the Customer Portal.

Payload Dispatch: The client pushes the cart context (items, value, user profile) to api.php.

Engine Evaluation: promo_scheduler.php intercepts the request, reads active configurations from campaigns.json, and parses them through a validation pipeline:

Check Status (Active)⟶Check Temporal Validity⟶Verify Minimum Spend⟶Verify Inventory Count
Database Isolation: If valid, the campaign allocation counter increments atomically in the database to prevent duplicate ticket claims (race conditions).

Response Delivery: The final discounted order structure is sent back to the client interface for immediate rendering.

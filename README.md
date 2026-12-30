# Divine Catering — Stock Management System

A complete PHP + MySQL stock management system for **Divine Catering** with role-based dashboards.

## Features
- 🔐 Admin self-registration & role-based access
- 👥 Admin creates departments and registers staff / stock managers
- 📦 Stock list with automatic red-flag when a product reaches half its quantity
- 📝 Staff request many products across categories in one request
- ✅ Stock manager approves or rejects requests; stock auto-decreases on approval
- 📥 Stock manager requests new stock from admin; receives it and stock auto-updates
- 📊 Stock movement log (IN / OUT) visible to admin & manager
- ⏰ Staff check-in / check-out attendance tracking
- 📈 Daily reports for admin and stock manager — with **print** and **CSV export**

## Tech Stack
- PHP 7.4+ with PDO (prepared statements)
- MySQL (database: `stock`)
- Pure HTML / CSS / JavaScript (Chart.js for graphical reports)

## Setup
1. Clone this repo into `C:\xampp\htdocs\stock\`
2. Create `config.php` with your DB credentials:
   ```php
   <?php
   $host='localhost'; $dbname='stock'; $user='root'; $pass='';
   try {
     $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
     $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
     $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
   } catch (PDOException $e) { die("DB failed: ".$e->getMessage()); }
   if (session_status() === PHP_SESSION_NONE) session_start();

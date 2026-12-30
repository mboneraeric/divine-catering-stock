<?php
require_once __DIR__ . '/config.php';

if (!function_exists('e')) {
    function e($str) { return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('redirect')) {
    function redirect($path) {
        header('Location: /stock/' . ltrim($path, '/'));
        exit;
    }
}

if (!function_exists('isLoggedIn')) {
    function isLoggedIn() { return isset($_SESSION['user_id']); }
}

if (!function_exists('requireRole')) {
    function requireRole($roles) {
        if (!isLoggedIn()) {
            header('Location: /stock/login.php');
            exit;
        }
        if (!in_array($_SESSION['role'], (array)$roles)) {
            header('Location: /stock/login.php');
            exit;
        }
    }
}

if (!function_exists('flash')) {
    function flash($key, $msg = null) {
        if ($msg !== null) { $_SESSION['flash'][$key] = $msg; return null; }
        if (isset($_SESSION['flash'][$key])) {
            $v = $_SESSION['flash'][$key];
            unset($_SESSION['flash'][$key]);
            return $v;
        }
        return null;
    }
}

if (!function_exists('notify')) {
    function notify($pdo, $userId, $message) {
        $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
            ->execute([$userId, $message]);
    }
}

if (!function_exists('notifyAdmins')) {
    function notifyAdmins($pdo, $message) {
        foreach ($pdo->query("SELECT id FROM users WHERE role='admin'")->fetchAll() as $a)
            notify($pdo, $a['id'], $message);
    }
}

if (!function_exists('notifyManagers')) {
    function notifyManagers($pdo, $message) {
        foreach ($pdo->query("SELECT id FROM users WHERE role='stock_manager'")->fetchAll() as $m)
            notify($pdo, $m['id'], $message);
    }
}

if (!function_exists('isLowStock')) {
    function isLowStock($quantity, $initial) {
        return $initial > 0 && $quantity <= ($initial / 2);
    }
}

if (!function_exists('unreadNotifications')) {
    function unreadNotifications($pdo, $userId) {
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? AND is_read=0 ORDER BY created_at DESC LIMIT 10");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}

if (!function_exists('markNotificationsRead')) {
    function markNotificationsRead($pdo, $userId) {
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE user_id=?")->execute([$userId]);
    }
}
<?php
require_once __DIR__ . '/config.php';
$email = 'admin@example.com';
$password = 'admin123';
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
$stmt->execute([$email]);
if ($stmt->fetch()) {
    $pdo->prepare("UPDATE users SET password=? WHERE email=?")->execute([$hash, $email]);
    echo "Admin password reset. Email: $email | Password: $password";
} else {
    $pdo->prepare("INSERT INTO users (full_name,email,password,role) VALUES (?,?,?,'admin')")
        ->execute(['System Administrator', $email, $hash]);
    echo "Admin created. Email: $email | Password: $password";
}
echo "<br><br>⚠️ DELETE this file after use!";
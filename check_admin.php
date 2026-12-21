<?php
/**
 * Admin Account Diagnostic Script
 * 
 * This script checks the database for admin users and tests password verification
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/Database.php';

// Security check - only allow on localhost
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost'])) {
    die('Access denied. This script can only be run from localhost.');
}

$db = Database::getInstance();

echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>Admin Diagnostic</title>
    <style>
        body { font-family: monospace; padding: 20px; background: #1e1e1e; color: #d4d4d4; }
        .box { background: #252526; border: 1px solid #3e3e42; padding: 15px; margin: 10px 0; border-radius: 5px; }
        .success { color: #4ec9b0; }
        .error { color: #f48771; }
        .warning { color: #dcdcaa; }
        h2 { color: #569cd6; border-bottom: 1px solid #3e3e42; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #3e3e42; }
        th { color: #569cd6; }
        .btn { display: inline-block; padding: 10px 20px; background: #0e639c; color: white; 
               text-decoration: none; border-radius: 4px; margin: 10px 5px 0 0; }
        .btn:hover { background: #1177bb; }
    </style>
</head>
<body>";

echo "<h1>🔍 Admin Account Diagnostics</h1>";

// Check database connection
echo "<div class='box'>";
echo "<h2>Database Connection</h2>";
try {
    $db->getConnection();
    echo "<p class='success'>✅ Database connected successfully</p>";
    echo "<p>Database: <strong>" . DB_NAME . "</strong></p>";
    echo "<p>Prefix: <strong>" . (DB_PREFIX ?: '(none)') . "</strong></p>";
} catch (Exception $e) {
    echo "<p class='error'>❌ Database connection failed: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div></body></html>";
    exit;
}
echo "</div>";

// Check if users table exists
echo "<div class='box'>";
echo "<h2>Users Table Check</h2>";
try {
    $tableCheck = $db->fetchColumn("SHOW TABLES LIKE '" . DB_PREFIX . "users'");
    if ($tableCheck) {
        echo "<p class='success'>✅ Users table exists: <strong>" . DB_PREFIX . "users</strong></p>";
    } else {
        echo "<p class='error'>❌ Users table NOT found. Expected: <strong>" . DB_PREFIX . "users</strong></p>";
        echo "<p class='warning'>⚠️ You may need to run the database installation script.</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>❌ Error checking table: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// List all users
echo "<div class='box'>";
echo "<h2>All Users in Database</h2>";
try {
    $users = $db->fetchAll("SELECT id, username, email, full_name, role, created_at FROM users ORDER BY id");
    
    if (empty($users)) {
        echo "<p class='warning'>⚠️ No users found in database!</p>";
        echo "<p>This means you need to create an admin user.</p>";
    } else {
        echo "<p class='success'>Found " . count($users) . " user(s):</p>";
        echo "<table>";
        echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Full Name</th><th>Role</th><th>Created</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($user['id']) . "</td>";
            echo "<td><strong>" . htmlspecialchars($user['username']) . "</strong></td>";
            echo "<td>" . htmlspecialchars($user['email']) . "</td>";
            echo "<td>" . htmlspecialchars($user['full_name']) . "</td>";
            echo "<td>" . htmlspecialchars($user['role']) . "</td>";
            echo "<td>" . htmlspecialchars($user['created_at']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} catch (Exception $e) {
    echo "<p class='error'>❌ Error fetching users: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// Test password for 'admin' user
echo "<div class='box'>";
echo "<h2>Password Test for 'admin' User</h2>";
try {
    $adminUser = $db->fetch("SELECT id, username, password FROM users WHERE username = ?", ['admin']);
    
    if ($adminUser) {
        echo "<p class='success'>✅ Found user 'admin' (ID: {$adminUser['id']})</p>";
        
        $testPassword = 'admin123';
        $storedHash = $adminUser['password'];
        
        echo "<p>Stored password hash: <code>" . htmlspecialchars(substr($storedHash, 0, 60)) . "...</code></p>";
        echo "<p>Hash length: " . strlen($storedHash) . " characters</p>";
        
        if (password_verify($testPassword, $storedHash)) {
            echo "<p class='success'>✅ Password 'admin123' VERIFIED successfully!</p>";
            echo "<p class='warning'>⚠️ The password should work. Check if sessions are working properly.</p>";
        } else {
            echo "<p class='error'>❌ Password 'admin123' does NOT match the stored hash</p>";
            echo "<p class='warning'>⚠️ The password in database is different. Need to reset.</p>";
        }
    } else {
        echo "<p class='warning'>⚠️ User 'admin' not found in database</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>❌ Error testing password: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// Session info
echo "<div class='box'>";
echo "<h2>PHP Session Info</h2>";
echo "<p>Session status: <strong>" . (session_status() === PHP_SESSION_ACTIVE ? 'Active' : 'Inactive') . "</strong></p>";
echo "<p>Session save path: <strong>" . session_save_path() . "</strong></p>";
echo "<p>Session name: <strong>" . session_name() . "</strong></p>";
if (session_status() === PHP_SESSION_ACTIVE) {
    echo "<p class='success'>✅ Sessions are working</p>";
} else {
    echo "<p class='warning'>⚠️ Session not started</p>";
}
echo "</div>";

echo "<div class='box'>";
echo "<h2>Actions</h2>";
echo "<a href='reset_admin.php' class='btn'>Reset Admin Password</a>";
echo "<a href='login' class='btn'>Go to Login</a>";
echo "<a href='" . $_SERVER['PHP_SELF'] . "' class='btn'>Refresh</a>";
echo "</div>";

echo "</body></html>";

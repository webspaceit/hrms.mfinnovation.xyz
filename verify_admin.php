<?php
/**
 * Verify Admin Account - Deep Database Check
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/Database.php';

// Security check - only allow on localhost
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost'])) {
    die('Access denied. This script can only be run from localhost.');
}

$db = Database::getInstance();

echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Verify Admin</title>";
echo "<style>
    body { font-family: monospace; padding: 20px; background: #1e1e1e; color: #d4d4d4; }
    .box { background: #252526; border: 1px solid #3e3e42; padding: 15px; margin: 10px 0; border-radius: 5px; }
    .success { color: #4ec9b0; }
    .error { color: #f48771; }
    .warning { color: #dcdcaa; }
    h2 { color: #569cd6; }
    pre { background: #1e1e1e; padding: 10px; border-radius: 3px; overflow-x: auto; }
    .btn { display: inline-block; padding: 10px 20px; background: #0e639c; color: white; 
           text-decoration: none; border-radius: 4px; margin: 10px 5px 0 0; }
</style></head><body>";

echo "<h1>🔍 Deep Admin Verification</h1>";

// 1. Check the prefixed table name
echo "<div class='box'><h2>1. Table Prefix Check</h2>";
$prefix = DB_PREFIX;
$tableName = $prefix . 'users';
echo "<p>Expected table name: <strong>$tableName</strong></p>";

try {
    $conn = $db->getConnection();
    
    // Check raw table without prefix
    $rawCheck = $conn->query("SHOW TABLES LIKE '$tableName'")->fetchColumn();
    if ($rawCheck) {
        echo "<p class='success'>✅ Table exists: $tableName</p>";
    } else {
        echo "<p class='error'>❌ Table NOT found: $tableName</p>";
        
        // List all tables
        $allTables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo "<p>Available tables:</p><pre>" . implode("\n", $allTables) . "</pre>";
    }
} catch (Exception $e) {
    echo "<p class='error'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// 2. Query with Database class prefix method
echo "<div class='box'><h2>2. Query Through Database Class (with prefix)</h2>";
try {
    $sql = "SELECT * FROM users WHERE username = 'admin'";
    echo "<p>SQL before prefix: <code>$sql</code></p>";
    
    $prefixedSql = Database::prefix($sql);
    echo "<p>SQL after prefix: <code>$prefixedSql</code></p>";
    
    $adminUser = $db->fetch($sql, []);
    
    if ($adminUser) {
        echo "<p class='success'>✅ Found 'admin' user via Database class</p>";
        echo "<pre>" . print_r($adminUser, true) . "</pre>";
        
        // Test password
        $testPass = 'admin123';
        $storedHash = $adminUser['password'];
        
        echo "<p>Testing password 'admin123' against stored hash...</p>";
        echo "<p>Hash: <code>" . htmlspecialchars(substr($storedHash, 0, 60)) . "...</code></p>";
        
        if (password_verify($testPass, $storedHash)) {
            echo "<p class='success'>✅ Password MATCHES!</p>";
        } else {
            echo "<p class='error'>❌ Password does NOT match!</p>";
            
            // Create new hash and show it
            $newHash = password_hash($testPass, PASSWORD_DEFAULT);
            echo "<p>New hash for 'admin123': <code>" . htmlspecialchars(substr($newHash, 0, 60)) . "...</code></p>";
        }
    } else {
        echo "<p class='error'>❌ User 'admin' NOT found via Database class</p>";
    }
} catch (Exception $e) {
    echo "<p class='error'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// 3. Direct PDO query (bypass Database class)
echo "<div class='box'><h2>3. Direct PDO Query (bypass Database class)</h2>";
try {
    $conn = $db->getConnection();
    $stmt = $conn->prepare("SELECT * FROM {$tableName} WHERE username = ?");
    $stmt->execute(['admin']);
    $directUser = $stmt->fetch();
    
    if ($directUser) {
        echo "<p class='success'>✅ Found 'admin' via direct PDO</p>";
        echo "<pre>" . print_r($directUser, true) . "</pre>";
    } else {
        echo "<p class='error'>❌ User 'admin' NOT found via direct PDO</p>";
        
        // Count total users
        $count = $conn->query("SELECT COUNT(*) FROM {$tableName}")->fetchColumn();
        echo "<p>Total users in table: <strong>$count</strong></p>";
        
        // List all usernames
        $allUsers = $conn->query("SELECT id, username, email, role FROM {$tableName}")->fetchAll();
        echo "<p>All users:</p><pre>" . print_r($allUsers, true) . "</pre>";
    }
} catch (Exception $e) {
    echo "<p class='error'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

// 4. Try to INSERT admin if not exists
echo "<div class='box'><h2>4. Force Create Admin User</h2>";
try {
    $conn = $db->getConnection();
    
    // Check if exists
    $exists = $conn->prepare("SELECT id FROM {$tableName} WHERE username = ?");
    $exists->execute(['admin']);
    $existing = $exists->fetch();
    
    if ($existing) {
        echo "<p class='warning'>⚠️ User 'admin' already exists (ID: {$existing['id']})</p>";
        
        // Update password
        $newHash = password_hash('admin123', PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE {$tableName} SET password = ?, email = ?, full_name = ?, role = 'admin' WHERE username = ?");
        $update->execute([$newHash, 'admin@example.com', 'System Administrator', 'admin']);
        
        echo "<p class='success'>✅ Updated admin password</p>";
        
        // Verify update
        $verify = $conn->prepare("SELECT password FROM {$tableName} WHERE username = ?");
        $verify->execute(['admin']);
        $verifyUser = $verify->fetch();
        
        if (password_verify('admin123', $verifyUser['password'])) {
            echo "<p class='success'>✅ Password verified after update!</p>";
        } else {
            echo "<p class='error'>❌ Password verification FAILED after update!</p>";
        }
    } else {
        echo "<p class='warning'>⚠️ User 'admin' does not exist, creating...</p>";
        
        $newHash = password_hash('admin123', PASSWORD_DEFAULT);
        $insert = $conn->prepare("INSERT INTO {$tableName} (username, email, password, full_name, role) VALUES (?, ?, ?, ?, ?)");
        $result = $insert->execute(['admin', 'admin@example.com', $newHash, 'System Administrator', 'admin']);
        
        if ($result) {
            $newId = $conn->lastInsertId();
            echo "<p class='success'>✅ Created admin user (ID: $newId)</p>";
            
            // Verify
            $verify = $conn->prepare("SELECT * FROM {$tableName} WHERE id = ?");
            $verify->execute([$newId]);
            $newUser = $verify->fetch();
            
            if ($newUser && password_verify('admin123', $newUser['password'])) {
                echo "<p class='success'>✅ New user verified successfully!</p>";
            } else {
                echo "<p class='error'>❌ Verification failed!</p>";
            }
        } else {
            echo "<p class='error'>❌ Failed to create user</p>";
        }
    }
} catch (Exception $e) {
    echo "<p class='error'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}
echo "</div>";

echo "<div class='box'>";
echo "<a href='test_login.php' class='btn'>Test Login Again</a>";
echo "<a href='check_admin.php' class='btn'>Diagnostics</a>";
echo "<a href='login' class='btn'>Go to Login</a>";
echo "</div>";

echo "</body></html>";

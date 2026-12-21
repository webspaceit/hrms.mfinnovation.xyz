<?php
/**
 * Emergency Admin Password Reset Script
 * 
 * Usage: Access via browser at http://localhost/oop-rms/reset_admin.php
 * 
 * This script will reset the admin account to default credentials:
 * Username: admin
 * Password: admin123
 * 
 * DELETE THIS FILE AFTER USE FOR SECURITY!
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/Database.php';

// Security check - only allow on localhost
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost'])) {
    die('Access denied. This script can only be run from localhost.');
}

$db = Database::getInstance();
$success = false;
$message = '';
$createdNew = false;

try {
    // Default credentials
    $username = 'admin';
    $newPassword = 'admin123';
    $email = 'admin@example.com';
    $fullName = 'System Administrator';
    
    // Hash the password
    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    
    // Check if admin user exists
    $existingUser = $db->fetch(
        "SELECT id, username FROM users WHERE username = ?",
        [$username]
    );
    
    if ($existingUser) {
        // Update existing admin
        $result = $db->execute(
            "UPDATE users SET password = ?, email = ?, full_name = ?, role = 'admin' WHERE id = ?",
            [$passwordHash, $email, $fullName, $existingUser['id']]
        );
        $message = "Admin user (ID: {$existingUser['id']}) password has been reset successfully!";
        $success = true;
    } else {
        // Create new admin user
        $result = $db->execute(
            "INSERT INTO users (username, email, password, full_name, role) VALUES (?, ?, ?, ?, 'admin')",
            [$username, $email, $passwordHash, $fullName]
        );
        $newId = $db->lastInsertId();
        $message = "New admin user has been created successfully! (ID: $newId)";
        $success = true;
        $createdNew = true;
    }
    
    // Verify it was created/updated
    $verify = $db->fetch("SELECT id, username, role FROM users WHERE username = ?", [$username]);
    if (!$verify) {
        $success = false;
        $message = "Error: User was not saved to database. Check table prefix (current: " . DB_PREFIX . ")";
    } else if (!password_verify($newPassword, $db->fetchColumn("SELECT password FROM users WHERE username = ?", [$username]))) {
        $success = false;
        $message = "Error: Password was not saved correctly!";
    }
    
} catch (Exception $e) {
    $message = "Error: " . $e->getMessage();
    error_log("Admin reset error: " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Password Reset</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            padding: 40px;
            max-width: 500px;
            width: 100%;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        .subtitle {
            color: #666;
            margin-bottom: 30px;
            font-size: 14px;
        }
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-size: 15px;
            line-height: 1.5;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .credentials {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }
        .credentials h2 {
            font-size: 16px;
            color: #333;
            margin-bottom: 15px;
            font-weight: 600;
        }
        .cred-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #dee2e6;
        }
        .cred-row:last-child {
            border-bottom: none;
        }
        .cred-label {
            font-weight: 600;
            color: #666;
        }
        .cred-value {
            font-family: 'Courier New', monospace;
            color: #333;
            background: white;
            padding: 4px 10px;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 600;
            transition: background 0.3s;
            border: none;
            cursor: pointer;
            font-size: 15px;
        }
        .btn:hover {
            background: #5568d3;
        }
        .btn-secondary {
            background: #6c757d;
            margin-left: 10px;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            color: #856404;
            padding: 15px;
            border-radius: 8px;
            margin-top: 25px;
            font-size: 14px;
        }
        .warning strong {
            display: block;
            margin-bottom: 8px;
            font-size: 15px;
        }
        .actions {
            margin-top: 30px;
            display: flex;
            align-items: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔐 Admin Password Reset</h1>
        <p class="subtitle">Emergency password recovery for OOP-RMS</p>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                ✅ <?php echo htmlspecialchars($message); ?>
            </div>
            
            <div class="credentials">
                <h2>Login Credentials</h2>
                <div class="cred-row">
                    <span class="cred-label">Login URL:</span>
                    <span class="cred-value">http://localhost/oop-rms/login</span>
                </div>
                <div class="cred-row">
                    <span class="cred-label">Username:</span>
                    <span class="cred-value">admin</span>
                </div>
                <div class="cred-row">
                    <span class="cred-label">Password:</span>
                    <span class="cred-value">admin123</span>
                </div>
            </div>
            
            <?php if ($createdNew): ?>
            <div class="alert alert-success" style="margin-top: 15px; background: #e8f5e9; border-color: #4caf50;">
                ✨ A new admin account has been created. You can now login!
            </div>
            <?php endif; ?>
            
            <div class="warning">
                <strong>⚠️ Security Notice</strong>
                Please delete this file (reset_admin.php) immediately after logging in and change your password!
            </div>
            
            <div class="actions">
                <a href="<?php echo BASE_URL; ?>login" class="btn">Go to Login</a>
                <a href="<?php echo BASE_URL; ?>settings" class="btn btn-secondary">Change Password</a>
            </div>
            
        <?php else: ?>
            <div class="alert alert-danger">
                ❌ <?php echo htmlspecialchars($message); ?>
            </div>
            
            <div class="actions">
                <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="btn">Try Again</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>

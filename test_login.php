<?php
/**
 * Direct Login Test - bypasses CSRF to test credentials
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Session.php';
require_once __DIR__ . '/classes/Auth.php';

// Security check - only allow on localhost
if (!in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost'])) {
    die('Access denied. This script can only be run from localhost.');
}

$testResult = '';
$loginSuccess = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    $auth = new Auth();
    $result = $auth->login($username, $password);
    
    $testResult = $result;
    $loginSuccess = $result['success'];
    
    if ($loginSuccess) {
        // Show session data
        Session::start();
        $sessionData = [
            'user_id' => Session::get('user_id'),
            'username' => Session::get('username'),
            'full_name' => Session::get('full_name'),
            'role' => Session::get('role'),
            'logged_in' => Session::get('logged_in')
        ];
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Direct Login Test</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            padding: 40px; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .container {
            background: white;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 500px;
            width: 100%;
        }
        h1 { color: #333; margin-bottom: 20px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 5px; font-weight: 600; color: #555; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 15px;
            box-sizing: border-box;
        }
        button {
            width: 100%;
            padding: 12px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover { background: #5568d3; }
        .result {
            margin-top: 20px;
            padding: 15px;
            border-radius: 6px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        pre {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 6px;
            overflow-x: auto;
            margin-top: 15px;
        }
        .btn-link {
            display: inline-block;
            margin-top: 20px;
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }
        .btn-link:hover { text-decoration: underline; }
        .info {
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧪 Direct Login Test</h1>
        
        <div class="info">
            <strong>ℹ️ Testing Mode</strong><br>
            This bypasses CSRF validation to test if credentials work at the Auth class level.
        </div>
        
        <?php if ($testResult): ?>
            <div class="result <?php echo $loginSuccess ? 'success' : 'error'; ?>">
                <?php if ($loginSuccess): ?>
                    <strong>✅ Login Successful!</strong>
                    <pre><?php echo htmlspecialchars(json_encode($sessionData, JSON_PRETTY_PRINT)); ?></pre>
                    <a href="<?php echo BASE_URL; ?>dashboard" class="btn-link">→ Go to Dashboard</a>
                <?php else: ?>
                    <strong>❌ Login Failed</strong>
                    <p><?php echo htmlspecialchars($testResult['message']); ?></p>
                    <pre><?php echo htmlspecialchars(json_encode($testResult, JSON_PRETTY_PRINT)); ?></pre>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" value="admin" required>
            </div>
            
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" value="admin123" required>
            </div>
            
            <button type="submit">Test Login</button>
        </form>
        
        <a href="check_admin.php" class="btn-link">← Back to Diagnostics</a>
    </div>
</body>
</html>

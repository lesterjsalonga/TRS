<?php
require_once 'session_check.php';
requireLogin();

$sessionInfo = getSessionInfo();

// For IT department users with access level > 30, get count of approved tickets awaiting processing
$newRequestsCount = 0;
if (($sessionInfo['department'] === 'IT Administration' || $sessionInfo['department'] === 'IT Department' || $sessionInfo['department'] === 'IT') && $sessionInfo['access_level'] > 30) {
    try {
        // Database configuration
        $host = 'localhost';
        $dbname = 'hrsystem1_db';
        $username = 'root';
        $password = '';
        
        $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Count approved tickets not yet received by IT
        $stmt = $pdo->query("
            SELECT COUNT(*) 
            FROM tickets_tbl t 
            LEFT JOIN srf_tbl s ON t.control_number = s.control_number 
            WHERE t.status = 'approved' AND s.srf_id IS NULL
        ");
        $newRequestsCount = $stmt->fetchColumn();
    } catch (PDOException $e) {
        // Silently handle error - don't break the dashboard
        $newRequestsCount = 0;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR System Dashboard</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 1.5rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .logout-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .logout-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .welcome-card {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .info-card {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .info-card h3 {
            color: #333;
            margin-bottom: 0.5rem;
        }
        
        .info-card p {
            color: #666;
        }
        
        .access-level {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .access-36 { background: #e8f5e8; color: #2d5a2d; }
        .access-35 { background: #e8f0ff; color: #1a4480; }
        .access-34 { background: #fff3e0; color: #8b4513; }
        .access-33 { background: #f0e8ff; color: #4b0082; }
        .access-32 { background: #ffe8f0; color: #8b0040; }
        .access-31 { background: #f0f8ff; color: #2f4f4f; }
        .access-20 { background: #f5f5f5; color: #333; }
        
        .navigation {
            background: white;
            padding: 1rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        
        .nav-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
        }
        
        .nav-link {
            padding: 0.5rem 1rem;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background 0.3s;
            display: inline-block;
        }
        
        .nav-link:hover {
            background: #5a6fd8;
        }
        
        .notification-badge {
            position: relative;
            display: inline-block;
        }
        
        .notification-badge .nav-link {
            position: relative;
        }
        
        .notification-badge .badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            padding: 0.2rem 0.4rem;
            font-size: 0.7rem;
            font-weight: bold;
            min-width: 18px;
            text-align: center;
            line-height: 1;
            z-index: 1;
        }
        
        .nav-link.has-notification {
            position: relative;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>HR System Dashboard</h1>
        <div class="user-info">
            <span>Welcome, <?php echo htmlspecialchars($sessionInfo['username']); ?></span>
            <a href="?logout=1" class="logout-btn">Logout</a>
        </div>
    </div>
    
    <div class="container">
        <div class="welcome-card">
            <h2>Welcome to HR System</h2>
            <p>You are successfully logged in to the HR management system.</p>
        </div>
        
        <div class="navigation">
            <h3>Quick Navigation</h3>
            <div class="nav-links">
                <!-- Ticketing System - Available to non-IT users -->
                <?php if ($sessionInfo['department'] !== 'IT Administration' && $sessionInfo['department'] !== 'IT Department' && $sessionInfo['department'] !== 'IT'): ?>
                    <a href="tickets.php" class="nav-link">
                        <?php if ($sessionInfo['access_level'] > 30): ?>
                            Ticketing System (Submit & Approve)
                        <?php else: ?>
                            Submit Ticket
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                
                <!-- IT Department specific -->
                <?php if ($sessionInfo['department'] === 'IT Administration' || $sessionInfo['department'] === 'IT Department' || $sessionInfo['department'] === 'IT'): ?>
                    <?php if ($sessionInfo['access_level'] > 30): ?>
                        <!-- IT Supervisors/Managers: Review Tickets and My Assigned Tickets -->
                        <div class="notification-badge">
                            <a href="it_srf.php" class="nav-link <?php echo ($newRequestsCount > 0) ? 'has-notification' : ''; ?>">
                                Review Tickets
                                <?php if ($newRequestsCount > 0): ?>
                                    <span class="badge"><?php echo $newRequestsCount; ?></span>
                                <?php endif; ?>
                            </a>
                        </div>
                        <a href="it_srf.php?tab=assigned" class="nav-link">My Assigned Tickets</a>
                    <?php else: ?>
                        <!-- IT Staff: Only My Assigned Tickets -->
                        <a href="it_srf.php?tab=assigned" class="nav-link">My Assigned Tickets</a>
                    <?php endif; ?>
                <?php endif; ?>
                
                <!-- Admin functions - only for admin users -->
                <?php if ($sessionInfo['access_level'] >= 100): ?>
                    <a href="add_user.php" class="nav-link">Add User</a>
                    <a href="manage_users.php" class="nav-link">Manage Users</a>
                <?php endif; ?>
                
                <!-- Common navigation for all users -->
                <a href="#" class="nav-link" onclick="alert('My Profile - Coming Soon')">My Profile</a>
                <a href="#" class="nav-link" onclick="alert('Help - Coming Soon')">Help</a>
            </div>
        </div>
        
        <div class="info-grid">
            <div class="info-card">
                <h3>User Information</h3>
                <p><strong>Username:</strong> <?php echo htmlspecialchars($sessionInfo['username']); ?></p>
                <p><strong>User ID:</strong> <?php echo htmlspecialchars($sessionInfo['user_id']); ?></p>
                <p><strong>Department:</strong> <?php echo htmlspecialchars($sessionInfo['department']); ?></p>
            </div>
            
            <div class="info-card">
                <h3>Access Information</h3>
                <p><strong>Role:</strong> <?php echo htmlspecialchars($sessionInfo['role']); ?></p>
                <p><strong>Access Level:</strong> 
                    <span class="access-level access-<?php echo $sessionInfo['access_level']; ?>">
                        Level <?php echo $sessionInfo['access_level']; ?>
                    </span>
                </p>
            </div>
            
            <div class="info-card">
                <h3>Session Information</h3>
                <p><strong>Login Time:</strong> <?php echo date('M d, Y H:i:s', strtotime($sessionInfo['login_time'])); ?></p>
                <p><strong>Session Status:</strong> <span style="color: green;">Active</span></p>
            </div>
        </div>
    </div>
</body>
</html>
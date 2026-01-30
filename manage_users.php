<?php
require_once 'session_check.php';
requireAccessLevel(100); // Only Super Admin can manage users

// Database configuration
$host = 'localhost';
$dbname = 'hrsystem1_db';
$username = 'root';
$password = '';

$users = [];
$error_message = '';

// Access levels array
$access_levels = [
    20 => 'Employee',
    31 => 'Supervisor',
    32 => 'Manager',
    33 => 'Branch Manager',
    34 => 'Division Chief',
    35 => 'COO',
    36 => 'CEO',
    100 => 'Super Admin'
];

try {
    // Create PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Fetch all users
    $stmt = $pdo->prepare("SELECT emipd, username, accesslevel, department, datetimecreate, createdby, status FROM userlogin_tbl_portal ORDER BY datetimecreate DESC");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $error_message = 'Database error: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - HR System</title>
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
        
        .header-actions {
            display: flex;
            gap: 1rem;
        }
        
        .btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .btn-primary {
            background: #28a745;
        }
        
        .btn-primary:hover {
            background: #218838;
        }
        
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .users-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .users-header {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid #e1e1e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .users-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .users-table th,
        .users-table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e1e1e1;
        }
        
        .users-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }
        
        .users-table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .access-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .access-20 { background: #e3f2fd; color: #1565c0; }
        .access-31 { background: #f3e5f5; color: #7b1fa2; }
        .access-32 { background: #fff3e0; color: #ef6c00; }
        .access-33 { background: #e8f5e8; color: #2e7d32; }
        .access-34 { background: #fce4ec; color: #c2185b; }
        .access-35 { background: #fff8e1; color: #f57f17; }
        .access-36 { background: #ffebee; color: #d32f2f; }
        .access-100 { background: #e1f5fe; color: #0277bd; }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
            border-left: 4px solid #dc3545;
        }
        
        .no-users {
            text-align: center;
            padding: 3rem;
            color: #666;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Manage Users</h1>
        <div class="header-actions">
            <a href="add_user.php" class="btn btn-primary">+ Add New User</a>
            <a href="dashboard.php" class="btn">← Back to Dashboard</a>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($error_message)): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <div class="users-container">
            <div class="users-header">
                <h2>All Users</h2>
                <span><?php echo count($users); ?> total users</span>
            </div>
            
            <?php if (empty($users)): ?>
                <div class="no-users">
                    <h3>No users found</h3>
                    <p>Start by adding your first user.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="users-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Access Level</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Created By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($user['emipd']); ?></td>
                                    <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                    <td>
                                        <span class="access-badge access-<?php echo $user['accesslevel']; ?>">
                                            <?php echo isset($access_levels[$user['accesslevel']]) ? $access_levels[$user['accesslevel']] : 'Unknown'; ?>
                                            (<?php echo $user['accesslevel']; ?>)
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['department']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $user['status']; ?>">
                                            <?php echo ucfirst($user['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y H:i', strtotime($user['datetimecreate'])); ?></td>
                                    <td><?php echo htmlspecialchars($user['createdby']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
<?php
require_once 'session_check.php';
requireAccessLevel(100); // Only Super Admin can add users

// Database configuration
$host = 'localhost';
$dbname = 'hrsystem1_db';
$username = 'root';
$password = '';

$success_message = '';
$error_message = '';

// Access levels array
$access_levels = [
    20 => 'Employee',
    31 => 'Supervisor',
    32 => 'Manager',
    33 => 'Branch Manager',
    34 => 'Division Chief',
    35 => 'COO',
    36 => 'CEO'
];

// Departments array
$departments = [
    'IT', 'HR', 'BUNLO', 'ACCOUNTING', 'LRM', 'ASC', 'CAO', 
    'MEYCAUAYAN', 'GUIGUINTO', 'POBLACION', 'CREDIT', 
    'PULONG BUHANGIN', 'OFFICE OF THE CEO', 'SAN MIGUEL', 
    'SENIOR MANAGEMENT', 'TREASURY', 'BALIUAG', 'GUIMBA', 
    'TAAL', 'STA.MARIA', 'IAD', 'ORANI', 'MARKETING', 
    'MUZON', 'CABANATUAN'
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $new_username = trim($_POST['username']);
    $new_password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    $access_level = intval($_POST['access_level']);
    $department = trim($_POST['department']);
    
    // Validation
    if (empty($new_username) || empty($new_password) || empty($confirm_password) || empty($department)) {
        $error_message = 'All fields are required.';
    } elseif ($new_password !== $confirm_password) {
        $error_message = 'Passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $error_message = 'Password must be at least 6 characters long.';
    } elseif (!array_key_exists($access_level, $access_levels)) {
        $error_message = 'Invalid access level selected.';
    } elseif (!in_array($department, $departments)) {
        $error_message = 'Invalid department selected.';
    } else {
        try {
            // Create PDO connection
            $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // Check if username already exists
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM userlogin_tbl_portal WHERE username = ?");
            $check_stmt->execute([$new_username]);
            
            if ($check_stmt->fetchColumn() > 0) {
                $error_message = 'Username already exists. Please choose a different username.';
            } else {
                // Insert new user
                $insert_stmt = $pdo->prepare("
                    INSERT INTO userlogin_tbl_portal 
                    (username, password, confirm_password, accesslevel, department, datetimecreate, createdby, datetimeupdated, updatedby, status) 
                    VALUES (?, ?, ?, ?, ?, NOW(), ?, NOW(), ?, 'active')
                ");
                
                $current_user = $_SESSION['username'];
                $insert_stmt->execute([
                    $new_username, 
                    $new_password, 
                    $confirm_password, 
                    $access_level, 
                    $department, 
                    $current_user, 
                    $current_user
                ]);
                
                $success_message = 'User created successfully!';
                
                // Clear form data
                $_POST = [];
            }
        } catch (PDOException $e) {
            $error_message = 'Database error: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add User - HR System</title>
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
        
        .back-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .form-container {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e1e1e1;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            font-size: 1rem;
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
        }
        
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 0.75rem;
            border-radius: 5px;
            margin-bottom: 1rem;
            border-left: 4px solid #28a745;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 0.75rem;
            border-radius: 5px;
            margin-bottom: 1rem;
            border-left: 4px solid #dc3545;
        }
        
        .required {
            color: #dc3545;
        }
        
        .access-level-info {
            font-size: 0.9rem;
            color: #666;
            margin-top: 0.25rem;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Add New User</h1>
        <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
    </div>
    
    <div class="container">
        <div class="form-container">
            <h2>Create New User Account</h2>
            <p style="color: #666; margin-bottom: 2rem;">Fill in the details below to create a new user account.</p>
            
            <?php if (!empty($success_message)): ?>
                <div class="success-message">
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="username">Username <span class="required">*</span></label>
                        <input type="text" id="username" name="username" required 
                               value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="access_level">Access Level <span class="required">*</span></label>
                        <select id="access_level" name="access_level" required>
                            <option value="">Select Access Level</option>
                            <?php foreach ($access_levels as $level => $name): ?>
                                <option value="<?php echo $level; ?>" 
                                        <?php echo (isset($_POST['access_level']) && $_POST['access_level'] == $level) ? 'selected' : ''; ?>>
                                    <?php echo $name; ?> (Level <?php echo $level; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="access-level-info">Select the appropriate access level for the user</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password <span class="required">*</span></label>
                        <input type="password" id="password" name="password" required minlength="6">
                        <div class="access-level-info">Minimum 6 characters</div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="department">Department <span class="required">*</span></label>
                        <select id="department" name="department" required>
                            <option value="">Select Department</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept; ?>" 
                                        <?php echo (isset($_POST['department']) && $_POST['department'] == $dept) ? 'selected' : ''; ?>>
                                    <?php echo $dept; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div style="margin-top: 2rem;">
                    <button type="submit" class="submit-btn">Create User</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (password !== confirmPassword) {
                this.setCustomValidity('Passwords do not match');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // Real-time password match indicator
        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (confirmPassword.length > 0) {
                if (password === confirmPassword) {
                    document.getElementById('confirm_password').style.borderColor = '#28a745';
                } else {
                    document.getElementById('confirm_password').style.borderColor = '#dc3545';
                }
            }
        }
        
        document.getElementById('password').addEventListener('input', checkPasswordMatch);
        document.getElementById('confirm_password').addEventListener('input', checkPasswordMatch);
    </script>
</body>
</html>
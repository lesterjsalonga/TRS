<?php
require_once 'session_check.php';
requireLogin();

// Database configuration
$host = 'localhost';
$dbname = 'hrsystem1_db';
$username = 'root';
$password = '';

$sessionInfo = getSessionInfo();
$message = '';
$error = '';

// Create PDO connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['submit_ticket'])) {
        // Submit new ticket
        $description = trim($_POST['description']);
        
        if (!empty($description)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO tickets_tbl (description, requested_by, requester_id, requester_department, requester_access_level) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([
                    $description,
                    $sessionInfo['username'],
                    $sessionInfo['user_id'],
                    $sessionInfo['department'],
                    $sessionInfo['access_level']
                ]);
                $message = 'Ticket submitted successfully!';
            } catch (PDOException $e) {
                $error = 'Error submitting ticket: ' . $e->getMessage();
            }
        } else {
            $error = 'Please provide a description for your ticket.';
        }
    } elseif (isset($_POST['approve_ticket']) || isset($_POST['reject_ticket'])) {
        // Approve or reject ticket
        $ticket_id = $_POST['ticket_id'];
        $remarks = trim($_POST['remarks']);
        $action = isset($_POST['approve_ticket']) ? 'approved' : 'rejected';
        
        try {
            $stmt = $pdo->prepare("UPDATE tickets_tbl SET status = ?, approved_by = ?, approver_id = ?, approver_department = ?, approver_access_level = ?, date_approved = NOW(), remarks = ? WHERE control_number = ?");
            $stmt->execute([
                $action,
                $sessionInfo['username'],
                $sessionInfo['user_id'],
                $sessionInfo['department'],
                $sessionInfo['access_level'],
                $remarks,
                $ticket_id
            ]);
            $message = 'Ticket ' . $action . ' successfully!';
        } catch (PDOException $e) {
            $error = 'Error updating ticket: ' . $e->getMessage();
        }
    }
}

// Function to check if user can approve tickets from specific access level
function canApproveFromLevel($userLevel, $requesterLevel) {
    // Can approve if user level is exactly 1 or 2 levels higher
    return ($userLevel > 30 && $userLevel > $requesterLevel && $userLevel <= $requesterLevel + 2);
}

// Get tickets for approval (only for users with access level > 30)
$approvalTickets = [];
if ($sessionInfo['access_level'] > 30) {
    try {
        $stmt = $pdo->prepare("
            SELECT t.*, u.username as requester_username 
            FROM tickets_tbl t 
            JOIN userlogin_tbl_portal u ON t.requester_id = u.emipd 
            WHERE t.status = 'pending' 
            AND t.requester_department = ? 
            AND t.requester_access_level < ? 
            AND t.requester_access_level >= ? 
            ORDER BY t.date_submitted ASC
        ");
        
        // Calculate the range of access levels this user can approve
        // Supervisors and managers should be able to approve employee tickets (level 20)
        if ($sessionInfo['access_level'] >= 31 && $sessionInfo['access_level'] <= 32) {
            // Supervisors (31) and Managers (32) can approve employee tickets (20)
            $minLevel = 20;
            $maxLevel = $sessionInfo['access_level'] - 1;
        } else {
            // For higher levels, use the original logic
            $minLevel = max(20, $sessionInfo['access_level'] - 2);
            $maxLevel = $sessionInfo['access_level'] - 1;
        }
        
        $stmt->execute([$sessionInfo['department'], $maxLevel + 1, $minLevel]);
        $approvalTickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = 'Error fetching tickets for approval: ' . $e->getMessage();
    }
}

// Get user's own tickets with SRF details if available
$myTickets = [];
try {
    $stmt = $pdo->prepare("
        SELECT t.*, s.service_type, s.findings, s.serviced_by, s.start_date, s.end_date 
        FROM tickets_tbl t 
        LEFT JOIN srf_tbl s ON t.control_number = s.control_number 
        WHERE t.requester_id = ? 
        ORDER BY t.date_submitted DESC
    ");
    $stmt->execute([$sessionInfo['user_id']]);
    $myTickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = 'Error fetching your tickets: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticketing System - HR System</title>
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
        
        .back-btn, .logout-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .back-btn:hover, .logout-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .card {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }
        
        .form-group textarea, .form-group input {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e1e1e1;
            border-radius: 5px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }
        
        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .form-group textarea:focus, .form-group input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            cursor: pointer;
            transition: background 0.3s;
            margin-right: 0.5rem;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5a6fd8;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .ticket-item {
            border: 1px solid #e1e1e1;
            border-radius: 5px;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .ticket-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }
        
        .ticket-id {
            font-weight: bold;
            color: #667eea;
        }
        
        .ticket-status {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-approved {
            background: #d4edda;
            color: #155724;
        }
        
        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-processed {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .status-completed {
            background: #d4edda;
            color: #155724;
        }
        
        .ticket-meta {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 0.5rem;
        }
        
        .ticket-description {
            margin-bottom: 1rem;
            line-height: 1.5;
        }
        
        .approval-form {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 5px;
            margin-top: 1rem;
        }
        
        .tabs {
            display: flex;
            border-bottom: 2px solid #e1e1e1;
            margin-bottom: 2rem;
        }
        
        .tab {
            padding: 1rem 2rem;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            color: #666;
            border-bottom: 2px solid transparent;
        }
        
        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Ticketing System</h1>
        <div class="user-info">
            <a href="dashboard.php" class="back-btn">← Dashboard</a>
            <span><?php echo htmlspecialchars($sessionInfo['username']); ?> (<?php echo htmlspecialchars($sessionInfo['role']); ?>)</span>
            <a href="?logout=1" class="logout-btn">Logout</a>
        </div>
    </div>
    
    <div class="container">
        <?php if (!empty($message)): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <div class="tabs">
            <button class="tab active" onclick="showTab('submit')">Submit Ticket</button>
            <button class="tab" onclick="showTab('my-tickets')">My Tickets</button>
            <?php if ($sessionInfo['access_level'] > 30): ?>
                <button class="tab" onclick="showTab('approve')">Approve Tickets</button>
            <?php endif; ?>
        </div>
        
        <!-- Submit Ticket Tab -->
        <div id="submit" class="tab-content active">
            <div class="card">
                <h2>Submit New Ticket</h2>
                <form method="POST">
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" placeholder="Please write the details of your concern or request" required></textarea>
                    </div>
                    <button type="submit" name="submit_ticket" class="btn btn-primary">Submit Ticket</button>
                </form>
            </div>
        </div>
        
        <!-- My Tickets Tab -->
        <div id="my-tickets" class="tab-content">
            <div class="card">
                <h2>My Tickets</h2>
                <?php if (empty($myTickets)): ?>
                    <p>You haven't submitted any tickets yet.</p>
                <?php else: ?>
                    <?php foreach ($myTickets as $ticket): ?>
                        <div class="ticket-item">
                            <div class="ticket-header">
                                <span class="ticket-id">Ticket #<?php echo $ticket['control_number']; ?></span>
                                <span class="ticket-status status-<?php echo $ticket['status']; ?>">
                                    <?php echo ucfirst($ticket['status']); ?>
                                </span>
                            </div>
                            <div class="ticket-meta">
                                Submitted: <?php echo date('M d, Y H:i', strtotime($ticket['date_submitted'])); ?>
                                <?php if ($ticket['date_approved']): ?>
                                    | <?php echo ucfirst($ticket['status']); ?> on: <?php echo date('M d, Y H:i', strtotime($ticket['date_approved'])); ?>
                                    | By: <?php echo htmlspecialchars($ticket['approved_by']); ?>
                                <?php endif; ?>
                                <?php if ($ticket['status'] == 'completed'): ?>
                                    | <strong>Status: Work Completed by IT Department</strong>
                                <?php endif; ?>
                            </div>
                            <div class="ticket-description">
                                <?php echo nl2br(htmlspecialchars($ticket['description'])); ?>
                            </div>
                            <?php if ($ticket['remarks']): ?>
                                <div style="background: #f8f9fa; padding: 0.5rem; border-radius: 3px; margin-top: 0.5rem;">
                                    <strong>Remarks:</strong> <?php echo nl2br(htmlspecialchars($ticket['remarks'])); ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($ticket['status'] == 'completed' && $ticket['service_type']): ?>
                                <div style="background: #e8f5e8; padding: 0.75rem; border-radius: 5px; margin-top: 0.5rem; border-left: 4px solid #28a745;">
                                    <h4 style="color: #155724; margin-bottom: 0.5rem;">Service Completion Details</h4>
                                    <div style="margin-bottom: 0.25rem;"><strong>Service Type:</strong> <?php echo htmlspecialchars($ticket['service_type']); ?></div>
                                    <?php if ($ticket['serviced_by']): ?>
                                        <div style="margin-bottom: 0.25rem;"><strong>Serviced By:</strong> <?php echo htmlspecialchars($ticket['serviced_by']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($ticket['start_date'] && $ticket['end_date']): ?>
                                        <div style="margin-bottom: 0.25rem;">
                                            <strong>Service Period:</strong> 
                                            <?php echo date('M d, Y H:i', strtotime($ticket['start_date'])); ?> - 
                                            <?php echo date('M d, Y H:i', strtotime($ticket['end_date'])); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($ticket['findings']): ?>
                                        <div style="margin-top: 0.5rem;">
                                            <strong>Findings/Actions Taken:</strong><br>
                                            <?php echo nl2br(htmlspecialchars($ticket['findings'])); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Approve Tickets Tab -->
        <?php if ($sessionInfo['access_level'] > 30): ?>
            <div id="approve" class="tab-content">
                <div class="card">
                    <h2>Tickets for Approval</h2>
                    <?php 
                    // Calculate display range
                    if ($sessionInfo['access_level'] >= 31 && $sessionInfo['access_level'] <= 32) {
                        $displayMinLevel = 20;
                        $displayMaxLevel = $sessionInfo['access_level'] - 1;
                    } else {
                        $displayMinLevel = max(20, $sessionInfo['access_level'] - 2);
                        $displayMaxLevel = $sessionInfo['access_level'] - 1;
                    }
                    ?>
                    <p>You can approve tickets from employees in your department with access levels between <?php echo $displayMinLevel; ?> and <?php echo $displayMaxLevel; ?>.</p>
                    
                    <?php if (empty($approvalTickets)): ?>
                        <p>No tickets pending your approval.</p>
                    <?php else: ?>
                        <?php foreach ($approvalTickets as $ticket): ?>
                            <div class="ticket-item">
                                <div class="ticket-header">
                                    <span class="ticket-id">Ticket #<?php echo $ticket['control_number']; ?></span>
                                    <span class="ticket-status status-<?php echo $ticket['status']; ?>">
                                        <?php echo ucfirst($ticket['status']); ?>
                                    </span>
                                </div>
                                <div class="ticket-meta">
                                    Submitted by: <?php echo htmlspecialchars($ticket['requester_username']); ?> 
                                    (<?php echo htmlspecialchars($ticket['requester_department']); ?>, Level <?php echo $ticket['requester_access_level']; ?>)
                                    | Date: <?php echo date('M d, Y H:i', strtotime($ticket['date_submitted'])); ?>
                                </div>
                                <div class="ticket-description">
                                    <?php echo nl2br(htmlspecialchars($ticket['description'])); ?>
                                </div>
                                
                                <div class="approval-form">
                                    <form method="POST">
                                        <input type="hidden" name="ticket_id" value="<?php echo $ticket['control_number']; ?>">
                                        <div class="form-group">
                                            <label for="remarks_<?php echo $ticket['control_number']; ?>">Remarks (optional)</label>
                                            <textarea id="remarks_<?php echo $ticket['control_number']; ?>" name="remarks" placeholder="Add any comments or remarks"></textarea>
                                        </div>
                                        <button type="submit" name="approve_ticket" class="btn btn-success">Approve</button>
                                        <button type="submit" name="reject_ticket" class="btn btn-danger">Reject</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function showTab(tabName) {
            // Hide all tab contents
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(content => content.classList.remove('active'));
            
            // Remove active class from all tabs
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }
    </script>
</body>
</html>
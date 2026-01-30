<?php
require_once 'session_check.php';
requireLogin();

// Only IT department can access this page
$sessionInfo = getSessionInfo();
if ($sessionInfo['department'] !== 'IT Administration' && $sessionInfo['department'] !== 'IT Department' && $sessionInfo['department'] !== 'IT') {
    header('Location: unauthorized.php');
    exit();
}

// Check if user can receive tickets (access level > 30)
$canReceiveTickets = $sessionInfo['access_level'] > 30;

// Get the active tab from URL parameter
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : ($canReceiveTickets ? 'review' : 'assigned');

// Validate tab parameter
$validTabs = $canReceiveTickets ? ['review', 'assigned', 'manage'] : ['assigned'];
if (!in_array($activeTab, $validTabs)) {
    $activeTab = $canReceiveTickets ? 'review' : 'assigned';
}

// Database configuration
$host = 'localhost';
$dbname = 'hrsystem1_db';
$username = 'root';
$password = '';

$message = '';
$error = '';

// Service type options
$service_types = [
    'Adhoc Report',
    'Backup Restoration',
    'Cancelled',
    'Computer Maintenance (Software)',
    'File Maintenance',
    'File Transfer',
    'File Transfer-ASAP',
    'Computer Maintenance (Hardware)',
    'Program Maintenance',
    'User Access Maintenance',
    'SL Subsidiary',
    'System Parameter',
    'Additional Module',
    'Program Enhancements',
    'Program Deployment',
    'System Maintenance',
    'Various Request',
    'Menu Access Maintenance'
];

// Create PDO connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['receive_ticket']) && $canReceiveTickets) {
        // Receive approved ticket (only for IT supervisors/managers)
        $control_number = $_POST['control_number'];
        
        try {
            // Check if already received
            $checkStmt = $pdo->prepare("SELECT srf_id FROM srf_tbl WHERE control_number = ?");
            $checkStmt->execute([$control_number]);
            
            if (!$checkStmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO srf_tbl (control_number, received_by, receiver_id) VALUES (?, ?, ?)");
                $stmt->execute([$control_number, $sessionInfo['username'], $sessionInfo['user_id']]);
                
                // Update ticket status to processed
                $updateStmt = $pdo->prepare("UPDATE tickets_tbl SET status = 'processed' WHERE control_number = ?");
                $updateStmt->execute([$control_number]);
                
                $message = 'Ticket received successfully!';
            } else {
                $error = 'This ticket has already been received.';
            }
        } catch (PDOException $e) {
            $error = 'Error receiving ticket: ' . $e->getMessage();
        }
    } elseif (isset($_POST['update_srf'])) {
        // Update SRF details
        $srf_id = $_POST['srf_id'];
        $service_type = trim($_POST['service_type']);
        $assigned_to = isset($_POST['assigned_to']) ? trim($_POST['assigned_to']) : null;
        $findings = trim($_POST['findings']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $serviced_by = trim($_POST['serviced_by']);
        $status = $_POST['status'];
        
        try {
            // Start transaction to ensure both updates happen together
            $pdo->beginTransaction();
            
            // Handle assignment if provided and user has permission
            $assigned_to_id = null;
            if ($canReceiveTickets && !empty($assigned_to)) {
                $userStmt = $pdo->prepare("SELECT emipd FROM userlogin_tbl_portal WHERE username = ? AND (department = 'IT Administration' OR department = 'IT Department' OR department = 'IT')");
                $userStmt->execute([$assigned_to]);
                $assigned_to_id = $userStmt->fetchColumn();
                
                if (!$assigned_to_id) {
                    throw new Exception('Invalid IT personnel selected.');
                }
            }
            
            // Update SRF record
            if ($canReceiveTickets) {
                // Supervisors/Managers can update assignment
                $stmt = $pdo->prepare("UPDATE srf_tbl SET service_type = ?, assigned_to = ?, assigned_to_id = ?, findings = ?, start_date = ?, end_date = ?, serviced_by = ?, servicer_id = ?, status = ? WHERE srf_id = ?");
                $stmt->execute([
                    $service_type,
                    $assigned_to,
                    $assigned_to_id,
                    $findings,
                    $start_date ?: null,
                    $end_date ?: null,
                    $serviced_by,
                    $sessionInfo['user_id'],
                    $status,
                    $srf_id
                ]);
            } else {
                // Regular IT staff cannot change assignment
                $stmt = $pdo->prepare("UPDATE srf_tbl SET service_type = ?, findings = ?, start_date = ?, end_date = ?, serviced_by = ?, servicer_id = ?, status = ? WHERE srf_id = ?");
                $stmt->execute([
                    $service_type,
                    $findings,
                    $start_date ?: null,
                    $end_date ?: null,
                    $serviced_by,
                    $sessionInfo['user_id'],
                    $status,
                    $srf_id
                ]);
            }
            
            // If SRF status is completed, update the original ticket status to completed
            if ($status === 'completed') {
                // Get the control number for this SRF
                $getControlStmt = $pdo->prepare("SELECT control_number FROM srf_tbl WHERE srf_id = ?");
                $getControlStmt->execute([$srf_id]);
                $control_number = $getControlStmt->fetchColumn();
                
                if ($control_number) {
                    // Update the original ticket status to completed
                    $updateTicketStmt = $pdo->prepare("UPDATE tickets_tbl SET status = 'completed' WHERE control_number = ?");
                    $updateTicketStmt->execute([$control_number]);
                }
            }
            
            // Commit the transaction
            $pdo->commit();
            $message = 'SRF updated successfully!' . ($status === 'completed' ? ' The original ticket has been marked as completed.' : '');
        } catch (PDOException $e) {
            // Rollback the transaction on error
            $pdo->rollback();
            $error = 'Error updating SRF: ' . $e->getMessage();
        }
    } elseif (isset($_POST['assign_ticket']) && $canReceiveTickets) {
        // Assign ticket to IT staff
        $srf_id = $_POST['srf_id'];
        $assigned_to = trim($_POST['assigned_to']);
        
        try {
            // Get the assigned user's ID
            $userStmt = $pdo->prepare("SELECT emipd FROM userlogin_tbl_portal WHERE username = ? AND (department = 'IT Administration' OR department = 'IT Department' OR department = 'IT')");
            $userStmt->execute([$assigned_to]);
            $assigned_to_id = $userStmt->fetchColumn();
            
            if ($assigned_to_id) {
                $stmt = $pdo->prepare("UPDATE srf_tbl SET assigned_to = ?, assigned_to_id = ?, date_assigned = NOW(), status = 'assigned' WHERE srf_id = ?");
                $stmt->execute([$assigned_to, $assigned_to_id, $srf_id]);
                $message = 'Ticket assigned successfully to ' . htmlspecialchars($assigned_to) . '!';
            } else {
                $error = 'Invalid IT staff member selected.';
            }
        } catch (PDOException $e) {
            $error = 'Error assigning ticket: ' . $e->getMessage();
        }
    }
}

// Get IT staff for assignment dropdown (only for supervisors/managers)
$itStaff = [];
if ($canReceiveTickets) {
    try {
        $stmt = $pdo->query("
            SELECT username, emipd 
            FROM userlogin_tbl_portal 
            WHERE (department = 'IT Administration' OR department = 'IT Department' OR department = 'IT') 
            AND status = 'active' 
            ORDER BY username
        ");
        $itStaff = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Handle error silently
    }
}

// Get approved tickets not yet received by IT (only visible to supervisors/managers)
$approvedTickets = [];
if ($canReceiveTickets) {
    try {
        $stmt = $pdo->query("
            SELECT t.*, u.username as requester_username 
            FROM tickets_tbl t 
            JOIN userlogin_tbl_portal u ON t.requester_id = u.emipd 
            LEFT JOIN srf_tbl s ON t.control_number = s.control_number 
            WHERE t.status = 'approved' AND s.srf_id IS NULL 
            ORDER BY t.date_approved ASC
        ");
        $approvedTickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = 'Error fetching approved tickets: ' . $e->getMessage();
    }
}

// Get SRF records - show different views based on access level and tab
$srfRecords = [];
$myAssignedRecords = [];

try {
    if ($canReceiveTickets) {
        // For supervisors/managers, get all SRF records for the "Review Tickets" tab
        $stmt = $pdo->query("
            SELECT s.*, t.description, t.requested_by, t.requester_department, t.date_submitted, t.date_approved 
            FROM srf_tbl s 
            JOIN tickets_tbl t ON s.control_number = t.control_number 
            ORDER BY s.date_created DESC
        ");
        $srfRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Also get tickets specifically assigned to them for the "Assigned Tickets" tab
        $stmt = $pdo->prepare("
            SELECT s.*, t.description, t.requested_by, t.requester_department, t.date_submitted, t.date_approved 
            FROM srf_tbl s 
            JOIN tickets_tbl t ON s.control_number = t.control_number 
            WHERE s.assigned_to_id = ?
            ORDER BY s.date_created DESC
        ");
        $stmt->execute([$sessionInfo['user_id']]);
        $myAssignedRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // Regular IT staff only see tickets assigned to them or unassigned tickets they can work on
        $stmt = $pdo->prepare("
            SELECT s.*, t.description, t.requested_by, t.requester_department, t.date_submitted, t.date_approved 
            FROM srf_tbl s 
            JOIN tickets_tbl t ON s.control_number = t.control_number 
            WHERE s.assigned_to_id = ? OR (s.assigned_to_id IS NULL AND s.status = 'received')
            ORDER BY s.date_created DESC
        ");
        $stmt->execute([$sessionInfo['user_id']]);
        $srfRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $myAssignedRecords = $srfRecords; // Same data for regular staff
    }
    
    // Ensure all records have the assigned_to field (for compatibility with existing databases)
    foreach ($srfRecords as &$record) {
        if (!isset($record['assigned_to'])) {
            $record['assigned_to'] = null;
        }
        if (!isset($record['assigned_to_id'])) {
            $record['assigned_to_id'] = null;
        }
        if (!isset($record['date_assigned'])) {
            $record['date_assigned'] = null;
        }
    }
    
    foreach ($myAssignedRecords as &$record) {
        if (!isset($record['assigned_to'])) {
            $record['assigned_to'] = null;
        }
        if (!isset($record['assigned_to_id'])) {
            $record['assigned_to_id'] = null;
        }
        if (!isset($record['date_assigned'])) {
            $record['date_assigned'] = null;
        }
    }
} catch (PDOException $e) {
    $error = 'Error fetching SRF records: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Service Management - HR System</title>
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
            max-width: 100%;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .card {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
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
        
        .btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9rem;
            margin-right: 0.5rem;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        
        .form-group input, .form-group textarea, .form-group select {
            width: 100%;
            padding: 0.5rem;
            border: 1px solid #ddd;
            border-radius: 3px;
        }
        
        .form-group textarea {
            min-height: 80px;
            resize: vertical;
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
        
        .srf-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            min-width: 1000px;
        }
        
        .srf-table th,
        .srf-table td {
            padding: 0.5rem;
            text-align: left;
            border-bottom: 1px solid #ddd;
            vertical-align: top;
            font-size: 0.85rem;
        }
        
        .srf-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: #495057;
            border-top: 2px solid #667eea;
            white-space: nowrap;
        }
        
        .srf-table tr:hover {
            background-color: #f8f9fa;
        }
        
        .srf-table .description-cell {
            max-width: 150px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        .srf-table .findings-cell {
            max-width: 120px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        
        .btn-edit {
            background: #17a2b8;
            color: white;
            padding: 0.25rem 0.5rem;
            font-size: 0.8rem;
            border-radius: 3px;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-edit:hover {
            background: #138496;
            color: white;
        }
        
        .edit-form-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .edit-form-content {
            background-color: white;
            margin: 5% auto;
            padding: 2rem;
            border-radius: 10px;
            width: 80%;
            max-width: 800px;
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .close-modal {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        
        .close-modal:hover {
            color: #000;
        }
        
        .status-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 3px;
            font-size: 0.8rem;
            font-weight: bold;
        }
        
        .status-received { background: #fff3cd; color: #856404; }
        .status-assigned { background: #d1ecf1; color: #0c5460; }
        .status-in_progress { background: #cce5ff; color: #004085; }
        .status-completed { background: #d4edda; color: #155724; }
    </style>
</head>
<body>
    <div class="header">
        <h1>IT Service Management</h1>
        <div class="user-info">
            <a href="dashboard.php" class="back-btn">← Dashboard</a>
            <span><?php echo htmlspecialchars($sessionInfo['username']); ?> (IT Department)</span>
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
            <?php if ($canReceiveTickets): ?>
                <button class="tab <?php echo ($activeTab === 'review') ? 'active' : ''; ?>" onclick="showTab('review')">Review Tickets</button>
                <button class="tab <?php echo ($activeTab === 'assigned') ? 'active' : ''; ?>" onclick="showTab('assigned')">My Assigned Tickets</button>
                <button class="tab <?php echo ($activeTab === 'manage') ? 'active' : ''; ?>" onclick="showTab('manage')">Manage All Tickets</button>
            <?php else: ?>
                <button class="tab active" onclick="showTab('assigned')">My Assigned Tickets</button>
            <?php endif; ?>
        </div>
        
        <!-- Review Tickets Tab (Only for IT Supervisors/Managers) -->
        <?php if ($canReceiveTickets): ?>
            <div id="review" class="tab-content <?php echo ($activeTab === 'review') ? 'active' : ''; ?>">
                <div class="card">
                    <h2>Review Approved Tickets</h2>
                    <p><em>Only IT Supervisors/Managers (Access Level > 30) can receive and assign tickets.</em></p>
                    <?php if (empty($approvedTickets)): ?>
                        <p>No approved tickets awaiting processing.</p>
                    <?php else: ?>
                        <?php foreach ($approvedTickets as $ticket): ?>
                            <div class="ticket-item">
                                <div class="ticket-header">
                                    <span class="ticket-id">Ticket #<?php echo $ticket['control_number']; ?></span>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="control_number" value="<?php echo $ticket['control_number']; ?>">
                                        <button type="submit" name="receive_ticket" class="btn btn-primary">Receive Ticket</button>
                                    </form>
                                </div>
                                <div style="font-size: 0.9rem; color: #666; margin-bottom: 0.5rem;">
                                    Requested by: <?php echo htmlspecialchars($ticket['requester_username']); ?> 
                                    (<?php echo htmlspecialchars($ticket['requester_department']); ?>)
                                    | Approved: <?php echo date('M d, Y H:i', strtotime($ticket['date_approved'])); ?>
                                    | Approved by: <?php echo htmlspecialchars($ticket['approved_by']); ?>
                                </div>
                                <div style="margin-bottom: 1rem;">
                                    <strong>Description:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($ticket['description'])); ?>
                                </div>
                                <?php if ($ticket['remarks']): ?>
                                    <div style="background: #f8f9fa; padding: 0.5rem; border-radius: 3px;">
                                        <strong>Approval Remarks:</strong> <?php echo nl2br(htmlspecialchars($ticket['remarks'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Assigned Tickets Tab (For all IT personnel) -->
        <div id="assigned" class="tab-content <?php echo ($activeTab === 'assigned') ? 'active' : ''; ?>">
            <div class="card">
                <?php if ($canReceiveTickets): ?>
                    <h2>My Assigned Tickets</h2>
                    <p><em>Tickets specifically assigned to you.</em></p>
                <?php else: ?>
                    <h2>My Assigned Tickets</h2>
                    <p><em>Tickets assigned to you or available for you to work on.</em></p>
                <?php endif; ?>
                
                <?php if (empty($myAssignedRecords)): ?>
                    <?php if ($canReceiveTickets): ?>
                        <p>No tickets assigned to you.</p>
                    <?php else: ?>
                        <p>No tickets assigned to you or available for processing.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <table class="srf-table">
                        <thead>
                            <tr>
                                <th>Control Number</th>
                                <th>Requested By</th>
                                <th>Department</th>
                                <th>Service Type</th>
                                <th>Description</th>
                                <th>Status</th>
                                <?php if (!$canReceiveTickets): ?>
                                    <th>Received By</th>
                                <?php endif; ?>
                                <th>IT Personnel</th>
                                <?php if (!$canReceiveTickets): ?>
                                    <th>Serviced By</th>
                                <?php endif; ?>
                                <th>Date Created</th>
                                <th>Findings</th>
                                <th>Command</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myAssignedRecords as $srf): ?>
                                <tr>
                                    <td><?php echo $srf['control_number']; ?></td>
                                    <td><?php echo htmlspecialchars($srf['requested_by']); ?></td>
                                    <td><?php echo htmlspecialchars($srf['requester_department']); ?></td>
                                    <td><?php echo htmlspecialchars($srf['service_type'] ?? 'Not Set'); ?></td>
                                    <td class="description-cell"><?php echo htmlspecialchars(substr($srf['description'], 0, 100)) . (strlen($srf['description']) > 100 ? '...' : ''); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $srf['status']; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $srf['status'])); ?>
                                        </span>
                                    </td>
                                    <?php if (!$canReceiveTickets): ?>
                                        <td><?php echo htmlspecialchars($srf['received_by']); ?></td>
                                    <?php endif; ?>
                                    <td><?php echo htmlspecialchars($srf['assigned_to'] ?? 'Unassigned'); ?></td>
                                    <?php if (!$canReceiveTickets): ?>
                                        <td><?php echo htmlspecialchars($srf['serviced_by'] ?? 'Not Assigned'); ?></td>
                                    <?php endif; ?>
                                    <td><?php echo date('M d, Y H:i', strtotime($srf['date_created'])); ?></td>
                                    <td class="findings-cell"><?php echo htmlspecialchars(substr($srf['findings'] ?? '', 0, 50)) . (strlen($srf['findings'] ?? '') > 50 ? '...' : ''); ?></td>
                                    <td>
                                        <a href="#" class="btn-edit" onclick="openEditModal(<?php echo $srf['srf_id']; ?>)">Edit</a>">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Manage All Tickets Tab (Only for IT Supervisors/Managers) -->
        <?php if ($canReceiveTickets): ?>
            <div id="manage" class="tab-content <?php echo ($activeTab === 'manage') ? 'active' : ''; ?>">
                <div class="card">
                    <h2>Manage All Service Request Form Records</h2>
                    <p><em>View all SRF records and assign tickets to IT personnel.</em></p>
                    
                    <?php if (empty($srfRecords)): ?>
                        <p>No SRF records found.</p>
                    <?php else: ?>
                        <table class="srf-table">
                            <thead>
                                <tr>
                                    <th>Control Number</th>
                                    <th>Requested By</th>
                                    <th>Department</th>
                                    <th>Service Type</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>Received By</th>
                                    <th>IT Personnel</th>
                                    <th>Serviced By</th>
                                    <th>Date Created</th>
                                    <th>Findings</th>
                                    <th>Command</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($srfRecords as $srf): ?>
                                    <tr>
                                        <td><?php echo $srf['control_number']; ?></td>
                                        <td><?php echo htmlspecialchars($srf['requested_by']); ?></td>
                                        <td><?php echo htmlspecialchars($srf['requester_department']); ?></td>
                                        <td><?php echo htmlspecialchars($srf['service_type'] ?? 'Not Set'); ?></td>
                                        <td class="description-cell"><?php echo htmlspecialchars(substr($srf['description'], 0, 100)) . (strlen($srf['description']) > 100 ? '...' : ''); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $srf['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $srf['status'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($srf['received_by']); ?></td>
                                        <td>
                                            <?php if ($srf['status'] == 'received' && empty($srf['assigned_to'])): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="srf_id" value="<?php echo $srf['srf_id']; ?>">
                                                    <select name="assigned_to" style="font-size: 0.8rem; padding: 0.2rem;">
                                                        <option value="">Assign IT Personnel...</option>
                                                        <?php foreach ($itStaff as $staff): ?>
                                                            <option value="<?php echo htmlspecialchars($staff['username']); ?>">
                                                                <?php echo htmlspecialchars($staff['username']); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" name="assign_ticket" class="btn" style="background: #28a745; color: white; font-size: 0.7rem; padding: 0.2rem 0.4rem;">Assign</button>
                                                </form>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($srf['assigned_to'] ?? 'Unassigned'); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($srf['serviced_by'] ?? 'Not Assigned'); ?></td>
                                        <td><?php echo date('M d, Y H:i', strtotime($srf['date_created'])); ?></td>
                                        <td class="findings-cell"><?php echo htmlspecialchars(substr($srf['findings'] ?? '', 0, 50)) . (strlen($srf['findings'] ?? '') > 50 ? '...' : ''); ?></td>
                                        <td>
                                            <a href="#" class="btn-edit" onclick="openEditModal(<?php echo $srf['srf_id']; ?>)">Edit</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Edit SRF Modal -->
    <div id="editModal" class="edit-form-modal">
        <div class="edit-form-content">
            <span class="close-modal" onclick="closeEditModal()">&times;</span>
            <h2>Edit SRF Record</h2>
            <form method="POST" id="editSrfForm">
                <input type="hidden" name="srf_id" id="edit_srf_id">
                
                <div class="form-group">
                    <label>Service Type</label>
                    <select name="service_type" id="edit_service_type" required>
                        <option value="">Select Service Type</option>
                        <?php foreach ($service_types as $type): ?>
                            <option value="<?php echo htmlspecialchars($type); ?>">
                                <?php echo htmlspecialchars($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($canReceiveTickets): ?>
                    <div class="form-group">
                        <label>IT Personnel</label>
                        <select name="assigned_to" id="edit_assigned_to">
                            <option value="">Select IT Personnel...</option>
                            <?php foreach ($itStaff as $staff): ?>
                                <option value="<?php echo htmlspecialchars($staff['username']); ?>">
                                    <?php echo htmlspecialchars($staff['username']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Start Date</label>
                        <input type="datetime-local" name="start_date" id="edit_start_date">
                    </div>
                    <div class="form-group">
                        <label>End Date</label>
                        <input type="datetime-local" name="end_date" id="edit_end_date">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Findings</label>
                    <textarea name="findings" id="edit_findings" placeholder="Describe the findings and actions taken" rows="4"></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label>Serviced By</label>
                        <input type="text" name="serviced_by" id="edit_serviced_by">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="edit_status">
                            <option value="received">Received</option>
                            <option value="assigned">Assigned</option>
                            <option value="in_progress">In Progress</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>
                
                <div style="margin-top: 1.5rem;">
                    <button type="submit" name="update_srf" class="btn btn-success">Update SRF</button>
                    <button type="button" onclick="closeEditModal()" class="btn" style="background: #6c757d; color: white; margin-left: 0.5rem;">Cancel</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // SRF data for JavaScript access
        const srfData = <?php echo json_encode($srfRecords); ?>;
        const myAssignedData = <?php echo json_encode($myAssignedRecords); ?>;
        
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
            
            // Update URL parameter
            const url = new URL(window.location);
            url.searchParams.set('tab', tabName);
            window.history.pushState({}, '', url);
        }
        
        function openEditModal(srfId) {
            // Determine which dataset to use based on current active tab
            const activeTab = document.querySelector('.tab-content.active').id;
            let srf;
            
            if (activeTab === 'assigned') {
                srf = myAssignedData.find(record => record.srf_id == srfId);
            } else {
                srf = srfData.find(record => record.srf_id == srfId);
            }
            
            if (srf) {
                // Populate the form fields
                document.getElementById('edit_srf_id').value = srf.srf_id;
                document.getElementById('edit_service_type').value = srf.service_type || '';
                
                // Only populate assigned_to if the field exists (for supervisors/managers)
                const assignedToField = document.getElementById('edit_assigned_to');
                if (assignedToField) {
                    assignedToField.value = srf.assigned_to || '';
                }
                
                document.getElementById('edit_start_date').value = srf.start_date ? formatDateForInput(srf.start_date) : '';
                document.getElementById('edit_end_date').value = srf.end_date ? formatDateForInput(srf.end_date) : '';
                document.getElementById('edit_findings').value = srf.findings || '';
                document.getElementById('edit_serviced_by').value = srf.serviced_by || '<?php echo $sessionInfo['username']; ?>';
                document.getElementById('edit_status').value = srf.status;
                
                // Show the modal
                document.getElementById('editModal').style.display = 'block';
            }
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }
        
        function formatDateForInput(dateString) {
            if (!dateString) return '';
            const date = new Date(dateString);
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            const hours = String(date.getHours()).padStart(2, '0');
            const minutes = String(date.getMinutes()).padStart(2, '0');
            return `${year}-${month}-${day}T${hours}:${minutes}`;
        }
        
        // Close modal when clicking outside of it
        window.onclick = function(event) {
            const modal = document.getElementById('editModal');
            if (event.target == modal) {
                closeEditModal();
            }
        }
    </script>
</body>
</html>
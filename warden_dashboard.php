<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['email']) || $_SESSION['email'] !== 'warden@example.com') {
    header("Location: login.php");
    exit();
}

// Handle single approve/reject
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $action = $_GET['action'];
    $status = $action === 'approve' ? 'Approved' : 'Rejected';
    
    $stmt = $conn->prepare("UPDATE outpass_requests SET status=?, approved_by=?, approved_at=NOW() WHERE id=?");
    $warden_id = $_SESSION['user_id'] ?? 1;
    $stmt->bind_param("sii", $status, $warden_id, $id);
    $stmt->execute();
    $stmt->close();
    
    // Send notification (simplified - in production use actual email)
    $notifStmt = $conn->prepare("INSERT INTO notifications (user_id, outpass_id, message) SELECT user_id, id, CONCAT('Your outpass request #', id, ' has been ', ?) FROM outpass_requests WHERE id=?");
    $notifStmt->bind_param("si", $status, $id);
    $notifStmt->execute();
    $notifStmt->close();
    
    $_SESSION['message'] = "Outpass " . ($action === 'approve' ? 'approved' : 'rejected') . " successfully!";
    header("Location: warden_dashboard.php");
    exit();
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $action = $_POST['bulk_action'];
    $ids = $_POST['selected_ids'] ?? [];
    
    if (!empty($ids)) {
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        
        $stmt = $conn->prepare("UPDATE outpass_requests SET status=?, approved_at=NOW() WHERE id IN ($placeholders)");
        $stmt->bind_param("s" . $types, $status, ...$ids);
        $stmt->execute();
        $stmt->close();
        
        $_SESSION['message'] = count($ids) . " requests " . ($action === 'approve' ? 'approved' : 'rejected') . "!";
    }
    
    header("Location: warden_dashboard.php");
    exit();
}

// Fetch statistics
$statsQuery = $conn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN pass_type = 'day_pass' THEN 1 ELSE 0 END) as day_passes,
        SUM(CASE WHEN pass_type = 'home_pass' THEN 1 ELSE 0 END) as home_passes,
        SUM(CASE WHEN is_overdue = 1 THEN 1 ELSE 0 END) as overdue
    FROM outpass_requests
    WHERE MONTH(created_at) = MONTH(CURRENT_DATE())
");
$stats = $statsQuery->fetch_assoc();

// Fetch pending requests
$filter = $_GET['filter'] ?? 'Pending';
$search = $_GET['search'] ?? '';

$query = "SELECT o.*, u.email FROM outpass_requests o JOIN users u ON o.user_id = u.id WHERE 1=1";
if ($filter != 'All') {
    $query .= " AND o.status = '$filter'";
}
if (!empty($search)) {
    $query .= " AND (o.name LIKE '%$search%' OR o.rollno LIKE '%$search%' OR o.destination LIKE '%$search%')";
}
$query .= " ORDER BY o.created_at DESC LIMIT 50";

$result = $conn->query($query);

// Get top destinations
$destinationsQuery = $conn->query("
    SELECT destination, COUNT(*) as count 
    FROM outpass_requests 
    WHERE status = 'Approved' 
    GROUP BY destination 
    ORDER BY count DESC 
    LIMIT 5
");
$topDestinations = $destinationsQuery->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Warden Dashboard - Outpass Manager</title>
<link rel="icon" href="https://cdn-icons-png.flaticon.com/512/10799/10799971.png">
<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    background: #f5f7fa;
}

.header {
    background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
    color: white;
    padding: 20px 40px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.header h1 {
    font-size: 24px;
}

.header-right {
    display: flex;
    gap: 15px;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    display: inline-block;
    transition: all 0.3s;
}

.btn-white {
    background: white;
    color: #2c3e50;
}

.btn-white:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
}

.btn-danger {
    background: #dc3545;
    color: white;
}

.container {
    max-width: 1400px;
    margin: 30px auto;
    padding: 0 20px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border-left: 4px solid;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-3px);
}

.stat-card h3 {
    font-size: 32px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #666;
    font-size: 13px;
}

.stat-total { border-left-color: #3498db; }
.stat-pending { border-left-color: #f39c12; }
.stat-approved { border-left-color: #27ae60; }
.stat-rejected { border-left-color: #e74c3c; }
.stat-day { border-left-color: #9b59b6; }
.stat-home { border-left-color: #1abc9c; }
.stat-overdue { border-left-color: #e67e22; }

.dashboard-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

.section {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.section-header h2 {
    font-size: 18px;
    color: #333;
}

.search-bar {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search-bar input {
    flex: 1;
    padding: 10px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
}

.search-bar select {
    padding: 10px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
}

.filter-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.filter-tab {
    padding: 8px 16px;
    border: 2px solid #e0e0e0;
    background: white;
    border-radius: 20px;
    cursor: pointer;
    font-size: 13px;
    text-decoration: none;
    color: #666;
    transition: all 0.3s;
}

.filter-tab.active {
    background: #2c3e50;
    color: white;
    border-color: #2c3e50;
}

.bulk-actions {
    display: flex;
    gap: 10px;
    margin-bottom: 15px;
}

.btn-success {
    background: #27ae60;
    color: white;
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 13px;
}

.btn-reject {
    background: #e74c3c;
    color: white;
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 13px;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #f0f0f0;
    font-size: 13px;
}

th {
    background: #f8f9fa;
    color: #555;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 12px;
}

.badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
}

.badge-pending { background: #fff3cd; color: #856404; }
.badge-approved { background: #d4edda; color: #155724; }
.badge-rejected { background: #f8d7da; color: #721c24; }
.badge-day { background: #e7f3ff; color: #004085; }
.badge-home { background: #e8daff; color: #5a1f7d; }

.action-btns {
    display: flex;
    gap: 5px;
}

.btn-sm {
    padding: 5px 10px;
    font-size: 12px;
    border: none;
    border-radius: 5px;
    cursor: pointer;
}

.btn-approve {
    background: #27ae60;
    color: white;
}

.btn-decline {
    background: #e74c3c;
    color: white;
}

.message {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #27ae60;
}

.top-list {
    list-style: none;
}

.top-list li {
    padding: 12px 0;
    border-bottom: 1px solid #f0f0f0;
    display: flex;
    justify-content: space-between;
}

.top-list li:last-child {
    border-bottom: none;
}

.count-badge {
    background: #e7f3ff;
    color: #004085;
    padding: 3px 10px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 600;
}

@media (max-width: 1024px) {
    .dashboard-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .header {
        flex-direction: column;
        gap: 15px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
</head>
<body>

<div class="header">
    <h1>🛡️ Warden Dashboard</h1>
    <div class="header-right">
        <a href="analytics.php" class="btn btn-white">Analytics</a>
        <a href="admin_page.php" class="btn btn-white">Student Logs</a>
        <a href="logout.php" class="btn btn-danger">Logout</a>
    </div>
</div>

<div class="container">
    <?php if (isset($_SESSION['message'])): ?>
        <div class="message"><?php echo $_SESSION['message']; unset($_SESSION['message']); ?></div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card stat-total">
            <h3><?php echo $stats['total']; ?></h3>
            <p>Total (This Month)</p>
        </div>
        <div class="stat-card stat-pending">
            <h3><?php echo $stats['pending']; ?></h3>
            <p>Pending Requests</p>
        </div>
        <div class="stat-card stat-approved">
            <h3><?php echo $stats['approved']; ?></h3>
            <p>Approved</p>
        </div>
        <div class="stat-card stat-rejected">
            <h3><?php echo $stats['rejected']; ?></h3>
            <p>Rejected</p>
        </div>
        <div class="stat-card stat-day">
            <h3><?php echo $stats['day_passes']; ?></h3>
            <p>Day Passes</p>
        </div>
        <div class="stat-card stat-home">
            <h3><?php echo $stats['home_passes']; ?></h3>
            <p>Home Passes</p>
        </div>
        <?php if ($stats['overdue'] > 0): ?>
        <div class="stat-card stat-overdue">
            <h3><?php echo $stats['overdue']; ?></h3>
            <p>⚠️ Overdue Returns</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Main Dashboard -->
    <div class="dashboard-grid">
        <!-- Requests Section -->
        <div class="section">
            <div class="section-header">
                <h2>Outpass Requests</h2>
            </div>

            <!-- Search and Filter -->
            <form method="GET" class="search-bar">
                <input type="text" name="search" placeholder="Search by name, roll no, or destination..." value="<?php echo htmlspecialchars($search); ?>">
                <select name="filter" onchange="this.form.submit()">
                    <option value="All" <?php echo $filter == 'All' ? 'selected' : ''; ?>>All Status</option>
                    <option value="Pending" <?php echo $filter == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Approved" <?php echo $filter == 'Approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="Rejected" <?php echo $filter == 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </form>

            <!-- Bulk Actions -->
            <form method="POST" id="bulkForm">
                <div class="bulk-actions">
                    <button type="submit" name="bulk_action" value="approve" class="btn-success">Approve Selected</button>
                    <button type="submit" name="bulk_action" value="reject" class="btn-reject">Reject Selected</button>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll"></th>
                            <th>ID</th>
                            <th>Student</th>
                            <th>Roll No</th>
                            <th>Type</th>
                            <th>Destination</th>
                            <th>From</th>
                            <th>To</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><input type="checkbox" name="selected_ids[]" value="<?php echo $row['id']; ?>" class="select-item"></td>
                                <td>#<?php echo $row['id']; ?></td>
                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                <td><?php echo htmlspecialchars($row['rollno']); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo $row['pass_type'] == 'day_pass' ? 'day' : 'home'; ?>">
                                        <?php echo $row['pass_type'] == 'day_pass' ? 'Day' : 'Home'; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($row['destination']); ?></td>
                                <td><?php echo date('M d, h:i A', strtotime($row['from_date'])); ?></td>
                                <td><?php echo date('M d, h:i A', strtotime($row['to_date'])); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower($row['status']); ?>">
                                        <?php echo $row['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($row['status'] == 'Pending'): ?>
                                        <div class="action-btns">
                                            <a href="?action=approve&id=<?php echo $row['id']; ?>" class="btn-sm btn-approve">✓</a>
                                            <a href="?action=reject&id=<?php echo $row['id']; ?>" class="btn-sm btn-decline">✗</a>
                                        </div>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="10" style="text-align:center; padding: 40px;">No requests found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </form>
        </div>

        <!-- Insights Section -->
        <div>
            <div class="section" style="margin-bottom: 20px;">
                <div class="section-header">
                    <h2>📍 Top Destinations</h2>
                </div>
                <ul class="top-list">
                    <?php if (!empty($topDestinations)): ?>
                        <?php foreach ($topDestinations as $dest): ?>
                            <li>
                                <span><?php echo htmlspecialchars($dest['destination']); ?></span>
                                <span class="count-badge"><?php echo $dest['count']; ?> visits</span>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li>No data available</li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="section">
                <div class="section-header">
                    <h2>⚡ Quick Actions</h2>
                </div>
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <a href="export_report.php" class="btn btn-white" style="text-align: center;">Export Monthly Report</a>
                    <a href="settings.php" class="btn btn-white" style="text-align: center;">System Settings</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Select all checkbox
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.select-item');
    checkboxes.forEach(cb => cb.checked = this.checked);
});
</script>

</body>
</html>
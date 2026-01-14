<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$username = $_SESSION['username'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_outpass'])) {
    $destination = $_POST['destination'];
    $reason = $_POST['reason'];
    $from_date = $_POST['from_date'];
    $to_date = $_POST['to_date'];
    $transport_mode = $_POST['transport'];
    $pass_type = $_POST['pass_type'];

    // Get student details from students table
    $studentStmt = $conn->prepare("SELECT rollno, block_no, guardian_email, guardian_phone FROM students WHERE user_id = ?");
    $studentStmt->bind_param("i", $user_id);
    $studentStmt->execute();
    $studentData = $studentStmt->get_result()->fetch_assoc();
    $studentStmt->close();

    // Use fetched data or defaults if not available
    $rollno = $studentData['rollno'] ?? 'N/A';
    $blockno = $studentData['block_no'] ?? 'N/A';
    $parent_email = $studentData['guardian_email'] ?? '';
    $parent_phone = $studentData['guardian_phone'] ?? '';

    // Generate unique QR code data
    $qr_data = "OPM-" . $user_id . "-" . time();

    $stmt = $conn->prepare(
        "INSERT INTO outpass_requests 
        (user_id, name, rollno, blockno, destination, reason, from_date, to_date, transport_mode, pass_type, qr_code, parent_email, parent_phone, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
    );

    $stmt->bind_param(
        "issssssssssss",
        $user_id, $username, $rollno, $blockno, $destination, $reason, 
        $from_date, $to_date, $transport_mode, $pass_type, $qr_data, 
        $parent_email, $parent_phone
    );

    if ($stmt->execute()) {
        $_SESSION['success_message'] = "Outpass request submitted successfully!";
    } else {
        $_SESSION['error_message'] = "Error submitting request: " . $stmt->error;
    }
    $stmt->close();
    header("Location: student_dashboard.php");
    exit();
}

// Fetch student statistics
$statsQuery = $conn->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN is_overdue = 1 THEN 1 ELSE 0 END) as overdue
    FROM outpass_requests WHERE user_id = ?
");
$statsQuery->bind_param("i", $user_id);
$statsQuery->execute();
$stats = $statsQuery->get_result()->fetch_assoc();
$statsQuery->close();

// Fetch outpasses with filter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$query = "SELECT * FROM outpass_requests WHERE user_id = ?";
if ($filter != 'all') {
    $query .= " AND status = ?";
}
$query .= " ORDER BY created_at DESC LIMIT 20";

$stmt = $conn->prepare($query);
if ($filter != 'all') {
    $stmt->bind_param("is", $user_id, $filter);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Dashboard - Outpass Manager</title>
<link rel="icon" href="https://cdn-icons-png.flaticon.com/512/10799/10799971.png">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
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
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px 40px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.header-left h1 {
    font-size: 24px;
    margin-bottom: 5px;
}

.header-left p {
    font-size: 14px;
    opacity: 0.9;
}

.header-right {
    display: flex;
    gap: 15px;
    align-items: center;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: all 0.3s;
    text-decoration: none;
    display: inline-block;
}

.btn-white {
    background: white;
    color: #667eea;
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
    max-width: 1200px;
    margin: 30px auto;
    padding: 0 20px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border-left: 4px solid;
}

.stat-card h3 {
    font-size: 32px;
    margin-bottom: 5px;
}

.stat-card p {
    color: #666;
    font-size: 14px;
}

.stat-total { border-left-color: #667eea; }
.stat-approved { border-left-color: #28a745; }
.stat-pending { border-left-color: #ffc107; }
.stat-rejected { border-left-color: #dc3545; }
.stat-overdue { border-left-color: #ff6b6b; }

.section {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    margin-bottom: 30px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.section-header h2 {
    color: #333;
    font-size: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group.full-width {
    grid-column: 1 / -1;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #555;
    font-weight: 600;
    font-size: 14px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
    transition: border 0.3s;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: #667eea;
}

textarea {
    resize: vertical;
    min-height: 80px;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 14px 30px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.2s;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
}

.filter-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.filter-btn {
    padding: 8px 16px;
    border: 2px solid #e0e0e0;
    background: white;
    border-radius: 20px;
    cursor: pointer;
    font-size: 13px;
    transition: all 0.3s;
    text-decoration: none;
    color: #333;
}

.filter-btn.active {
    background: #667eea;
    color: white;
    border-color: #667eea;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 15px;
    text-align: left;
    border-bottom: 1px solid #f0f0f0;
}

th {
    background: #f8f9fa;
    color: #555;
    font-weight: 600;
    font-size: 13px;
    text-transform: uppercase;
}

.badge {
    padding: 5px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
}

.badge-pending { background: #fff3cd; color: #856404; }
.badge-approved { background: #d4edda; color: #155724; }
.badge-rejected { background: #f8d7da; color: #721c24; }
.badge-day { background: #e7f3ff; color: #004085; }
.badge-home { background: #e8daff; color: #5a1f7d; }

.message {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #d4edda;
    color: #155724;
    border-left: 4px solid #28a745;
}

.error {
    background: #f8d7da;
    color: #721c24;
    border-left: 4px solid #dc3545;
}

.download-btn {
    padding: 6px 12px;
    background: #667eea;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 12px;
    cursor: pointer;
}

.download-btn:hover {
    background: #5568d3;
}

@media (max-width: 768px) {
    .form-grid {
        grid-template-columns: 1fr;
    }
    
    .header {
        flex-direction: column;
        text-align: center;
    }
    
    .header-right {
        margin-top: 15px;
    }
}
</style>
</head>
<body>

<div class="header">
    <div class="header-left">
        <h1>Welcome, <?php echo htmlspecialchars($username); ?>! 👋</h1>
        <p>Manage your outpass requests easily</p>
    </div>
    <div class="header-right">
        <a href="student_profile.php" class="btn btn-white">My Profile</a>
        <a href="logout.php" class="btn btn-danger">Logout</a>
    </div>
</div>

<div class="container">
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card stat-total">
            <h3><?php echo $stats['total']; ?></h3>
            <p>Total Requests</p>
        </div>
        <div class="stat-card stat-approved">
            <h3><?php echo $stats['approved']; ?></h3>
            <p>Approved</p>
        </div>
        <div class="stat-card stat-pending">
            <h3><?php echo $stats['pending']; ?></h3>
            <p>Pending</p>
        </div>
        <div class="stat-card stat-rejected">
            <h3><?php echo $stats['rejected']; ?></h3>
            <p>Rejected</p>
        </div>
        <?php if ($stats['overdue'] > 0): ?>
        <div class="stat-card stat-overdue">
            <h3><?php echo $stats['overdue']; ?></h3>
            <p>Overdue Returns</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Request Form -->
    <div class="section">
        <div class="section-header">
            <h2>Request New Outpass</h2>
        </div>
        <form method="POST" action="">
            <div class="form-grid">
                <div class="form-group">
                    <label>Pass Type *</label>
                    <select name="pass_type" required>
                        <option value="day_pass">Day Pass (Same day return)</option>
                        <option value="home_pass">Home Pass (Multi-day)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Destination *</label>
                    <input type="text" name="destination" placeholder="Where are you going?" required>
                </div>
                <div class="form-group full-width">
                    <label>Reason *</label>
                    <textarea name="reason" placeholder="Explain why you need this outpass" required></textarea>
                </div>
                <div class="form-group">
                    <label>From Date & Time *</label>
                    <input type="datetime-local" name="from_date" required>
                </div>
                <div class="form-group">
                    <label>To Date & Time *</label>
                    <input type="datetime-local" name="to_date" required>
                </div>
                <div class="form-group">
                    <label>Mode of Transport *</label>
                    <select name="transport" required>
                        <option value="Bus">Bus</option>
                        <option value="Train">Train</option>
                        <option value="Car">Car/Bike</option>
                        <option value="Walking">Walking</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
            <button type="submit" name="submit_outpass" class="btn-primary">Submit Request</button>
        </form>
    </div>

    <!-- Request History -->
    <div class="section">
        <div class="section-header">
            <h2>My Outpass History</h2>
            <div class="filter-buttons">
                <a href="?filter=all" class="filter-btn <?php echo $filter == 'all' ? 'active' : ''; ?>">All</a>
                <a href="?filter=Pending" class="filter-btn <?php echo $filter == 'Pending' ? 'active' : ''; ?>">Pending</a>
                <a href="?filter=Approved" class="filter-btn <?php echo $filter == 'Approved' ? 'active' : ''; ?>">Approved</a>
                <a href="?filter=Rejected" class="filter-btn <?php echo $filter == 'Rejected' ? 'active' : ''; ?>">Rejected</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Type</th>
                    <th>Destination</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td>#<?php echo $row['id']; ?></td>
                        <td>
                            <span class="badge badge-<?php echo $row['pass_type'] == 'day_pass' ? 'day' : 'home'; ?>">
                                <?php echo $row['pass_type'] == 'day_pass' ? 'Day Pass' : 'Home Pass'; ?>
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
                            <?php if ($row['status'] == 'Approved'): ?>
                                <button class="download-btn" onclick="downloadPass(<?php echo htmlspecialchars(json_encode($row)); ?>)">
                                    Download Pass
                                </button>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center; padding: 40px;">No outpass requests found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function downloadPass(data) {
    const { jsPDF } = window.jspdf;
    const pdf = new jsPDF();
    
    // Header
    pdf.setFontSize(20);
    pdf.setFont(undefined, 'bold');
    pdf.text('OUTPASS GATE PASS', 105, 20, { align: 'center' });
    
    // QR Code section
    const qrDiv = document.createElement('div');
    qrDiv.id = 'qrcode-temp';
    document.body.appendChild(qrDiv);
    
    new QRCode(qrDiv, {
        text: data.qr_code,
        width: 128,
        height: 128
    });
    
    setTimeout(() => {
        const qrCanvas = qrDiv.querySelector('canvas');
        const qrImage = qrCanvas.toDataURL('image/png');
        pdf.addImage(qrImage, 'PNG', 150, 30, 40, 40);
        document.body.removeChild(qrDiv);
        
        // Details
        pdf.setFontSize(12);
        pdf.setFont(undefined, 'normal');
        let y = 40;
        
        pdf.text(`Pass ID: #${data.id}`, 20, y); y += 10;
        pdf.text(`Student: ${data.name}`, 20, y); y += 10;
        pdf.text(`Roll No: ${data.rollno}`, 20, y); y += 10;
        pdf.text(`Block: ${data.blockno}`, 20, y); y += 10;
        pdf.text(`Type: ${data.pass_type === 'day_pass' ? 'Day Pass' : 'Home Pass'}`, 20, y); y += 15;
        
        pdf.setFont(undefined, 'bold');
        pdf.text('Outpass Details:', 20, y); y += 10;
        pdf.setFont(undefined, 'normal');
        pdf.text(`Destination: ${data.destination}`, 20, y); y += 10;
        pdf.text(`Reason: ${data.reason}`, 20, y); y += 10;
        pdf.text(`From: ${data.from_date}`, 20, y); y += 10;
        pdf.text(`To: ${data.to_date}`, 20, y); y += 10;
        pdf.text(`Transport: ${data.transport_mode}`, 20, y); y += 15;
        
        pdf.setFontSize(10);
        pdf.text('Scan QR code at gate for verification', 20, y);
        
        pdf.save(`Outpass_${data.id}.pdf`);
    }, 500);
}
</script>

</body>
</html>
<?php
session_start();
include("db_connect.php");

// Allow only warden access
if (!isset($_SESSION['email']) || $_SESSION['email'] !== 'warden@example.com') {
    header("Location: login.php");
    exit();
}

// Handle deletion request
if (isset($_GET['delete_email'])) {
    $delete_email = $_GET['delete_email'];

    // Delete from users_log
    $stmt1 = $conn->prepare("DELETE FROM users_log WHERE email = ?");
    $stmt1->bind_param("s", $delete_email);
    $stmt1->execute();
    $stmt1->close();

    // Delete from users table
    $stmt2 = $conn->prepare("DELETE FROM users WHERE email = ?");
    $stmt2->bind_param("s", $delete_email);
    $stmt2->execute();
    $stmt2->close();

    // Redirect after deletion
    header("Location: admin_page.php");
    exit();
}

// Fetch login logs
$sql = "SELECT email, login_time FROM users_log ORDER BY login_time DESC";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Admin - Login Logs</title>
    <style>
        body { 
            font-family: Arial; 
            background: #f4f6f9; 
            padding: 20px; 
        }
        h2 { 
            color: #333; 
            text-align: center;
        }
        table { 
            width: 90%; 
            margin: auto; 
            border-collapse: collapse; 
            background: white; 
            box-shadow: 0 2px 6px rgba(0,0,0,0.1); 
        }
        th, td { 
            padding: 12px; 
            border-bottom: 1px solid #ddd; 
            text-align: left; 
        }
        th { 
            background-color: #333; 
            color: white; 
        }
        button {
            background-color: #d9534f;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
        }
        button:hover {
            background-color: #c9302c;
        }
    </style>
    <script>
        function confirmDelete(email) {
            if (confirm("Do you want to delete this student?")) {
                window.location.href = "admin_page.php?delete_email=" + encodeURIComponent(email);
            }
        }
    </script>
</head>
<body>
    <h2>Login History</h2>
    <table>
        <tr><th>Email</th><th>Login Time</th><th>Action</th></tr>
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                    <td><?php echo htmlspecialchars($row['login_time']); ?></td>
                    <td>
                        <button onclick="confirmDelete('<?php echo $row['email']; ?>')">Delete</button>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="3">No login records found.</td></tr>
        <?php endif; ?>
    </table>
</body>
</html>

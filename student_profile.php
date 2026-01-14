<?php
session_start();
include("db_connect.php");

/* ---------- AUTH CHECK ---------- */
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

/* ---------- UPDATE PROFILE ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $room_no         = $_POST['room_no'] ?? '';
    $dob             = $_POST['dob'] ?? '';
    $gender          = $_POST['gender'] ?? '';
    $guardian_name   = $_POST['guardian_name'] ?? '';
    $guardian_phone  = $_POST['guardian_phone'] ?? '';
    $address         = $_POST['address'] ?? '';

    $check = $conn->prepare(
        "SELECT id FROM user_profiles WHERE user_id = ?"
    );
    $check->bind_param("i", $user_id);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        $stmt = $conn->prepare(
            "UPDATE user_profiles
             SET room_no=?, dob=?, gender=?, guardian_name=?, guardian_phone=?, address=?
             WHERE user_id=?"
        );
        $stmt->bind_param(
            "ssssssi",
            $room_no,
            $dob,
            $gender,
            $guardian_name,
            $guardian_phone,
            $address,
            $user_id
        );
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO user_profiles
             (user_id, room_no, dob, gender, guardian_name, guardian_phone, address)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "issssss",
            $user_id,
            $room_no,
            $dob,
            $gender,
            $guardian_name,
            $guardian_phone,
            $address
        );
    }

    $stmt->execute();
    $stmt->close();
    $check->close();

    $message = "Profile updated successfully!";
}

/* ---------- FETCH USER DATA ---------- */
$userQuery = $conn->prepare(
    "SELECT u.name, u.email, s.phone
     FROM users u
     LEFT JOIN students s ON u.id = s.user_id
     WHERE u.id = ?"
);
$userQuery->bind_param("i", $user_id);
$userQuery->execute();
$user = $userQuery->get_result()->fetch_assoc();

if (!$user) {
    die("User data not found");
}

/* ---------- FETCH PROFILE DATA ---------- */
$profileQuery = $conn->prepare(
    "SELECT * FROM user_profiles WHERE user_id = ?"
);
$profileQuery->bind_param("i", $user_id);
$profileQuery->execute();
$profile = $profileQuery->get_result()->fetch_assoc();

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Profile</title>
    <style>
        body {
            font-family: Arial;
            background: #f5f7fa;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 700px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
        }

        h2 {
            color: #1e3a8a;
        }

        label {
            display: block;
            margin-top: 15px;
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            margin-top: 5px;
            border-radius: 6px;
            border: 1px solid #ccc;
        }

        button {
            background: #1e3a8a;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 6px;
            margin-top: 20px;
            cursor: pointer;
        }

        button:hover {
            background: #274ecf;
        }

        .message {
            margin-top: 15px;
            color: green;
        }
    </style>
</head>
<body>

<div class="container">
    <h2>My Profile</h2>

    <?php if (isset($message)): ?>
        <p class="message"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <form method="POST">

        <label>Full Name</label>
        <input type="text"
               value="<?= htmlspecialchars($user['name'] ?? '') ?>"
               readonly>

        <label>Email</label>
        <input type="email"
               value="<?= htmlspecialchars($user['email'] ?? '') ?>"
               readonly>

        <label>Phone</label>
        <input type="text"
               value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
               readonly>

        <label>Room No</label>
        <input type="text" name="room_no"
               value="<?= htmlspecialchars($profile['room_no'] ?? '') ?>">

        <label>Date of Birth</label>
        <input type="date" name="dob"
               value="<?= htmlspecialchars($profile['dob'] ?? '') ?>">

        <label>Gender</label>
        <select name="gender">
            <option value="">-- Select --</option>
            <?php
            $genders = ["Male", "Female", "Other"];
            foreach ($genders as $g) {
                $selected = (($profile['gender'] ?? '') === $g) ? 'selected' : '';
                echo "<option value='$g' $selected>$g</option>";
            }
            ?>
        </select>

        <label>Guardian's Name</label>
        <input type="text" name="guardian_name"
               value="<?= htmlspecialchars($profile['guardian_name'] ?? '') ?>">

        <label>Guardian's Phone</label>
        <input type="text" name="guardian_phone"
               value="<?= htmlspecialchars($profile['guardian_phone'] ?? '') ?>">

        <label>Address</label>
        <textarea name="address"><?= htmlspecialchars($profile['address'] ?? '') ?></textarea>

        <button type="submit">Update Profile</button>

    </form>
</div>

</body>
</html>

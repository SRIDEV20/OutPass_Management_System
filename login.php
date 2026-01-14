<?php
session_start();
include('db_connect.php');

$emailRegex = "/^[a-zA-Z0-9_@.]{3,50}$/";
$passwordRegex = "/^[a-zA-Z0-9!@#$%^&*]{6,20}$/";

/* INITIALIZE VARIABLES */
$email = "";
$password = "";
$emailErr = "";
$passwordErr = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = $_POST['email'];
    $password = $_POST['password'];

    // Validate email
    if (!preg_match($emailRegex, $email)) {
        $emailErr = "Invalid email.";
    }

    // Validate password
    if (!preg_match($passwordRegex, $password)) {
        $passwordErr = "Invalid password.";
    }

    if (empty($emailErr) && empty($passwordErr)) {

        /* USERS TABLE ONLY */
        $stmt = $conn->prepare("SELECT id, name, password, role FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {

            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {

                /* SESSION */
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['name'];
                $_SESSION['email'] = $email;
                $_SESSION['role'] = $user['role'];

                /* LOG FIRST STUDENT LOGIN */
                if ($user['role'] === 'student') {
                    $checkStmt = $conn->prepare("SELECT id FROM users_log WHERE email = ?");
                    $checkStmt->bind_param("s", $email);
                    $checkStmt->execute();
                    $checkStmt->store_result();

                    if ($checkStmt->num_rows === 0) {
                        $logStmt = $conn->prepare("INSERT INTO users_log (email) VALUES (?)");
                        $logStmt->bind_param("s", $email);
                        $logStmt->execute();
                        $logStmt->close();
                    }
                    $checkStmt->close();
                }
                /* ROLE BASED REDIRECT */
                if ($user['role'] === 'warden') {
                    header("Location: warden_dashboard.php");
                    } else {
                        header("Location: student_dashboard.php");
                    }
                exit();

            } else {
                echo "<script>alert('Incorrect password.');</script>";
            }

        } else {
            echo "<script>alert('No matching user found.');</script>";
        }

        $stmt->close();
    }
}
?>

<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/10799/10799971.png">
    <link href="https://fonts.googleapis.com/css2?family=Poetsen+One&family=Lilita+One&family=Special+Gothic+Expanded+One&family=Winky+Rough:wght@400&family=Pacifico&family=Lato:wght@400&display=swap" rel="stylesheet">
    <style>
        *{
            margin: 0;
        }

        /*animations*/
        @keyframes appear{
            from{
                opacity: 0;
                scale: 0.5;
            }
            to{
                opacity: 1;
                scale: 1;
            }
        }

        @keyframes slide_left{
            from{
                opacity: 0;
                transform: translateX(-100px);
            }
            to{
                opacity: 1;
                transform: translateX(0px);
            }
        }

        footer{
            animation: appear linear;
            animation-timeline: view();
            animation-range: entry 0 cover 20%;
        }

        #credential{
            animation: slide_left 0.5s ease-in-out;
        }

        html {
            scroll-behavior: smooth;
        }

        a{
            text-decoration: none;
            color: inherit;
        }

        #wrapper{
            display: flex;
            flex-direction: column;
        }

        /*header*/
        header{
            display: flex;
            flex-direction: row;
            justify-content: space-between;
            align-items: center;
            background-color: #161B22;
            border-bottom-left-radius: 10px;
            border-bottom-right-radius: 10px;
            top: 0;
        }

        #logo{
            display: flex;
            flex-direction: row;
            font-size: 40px;
            font-family: 'Winky Rough', cursive;
            margin: 20px;
            color: rgb(255, 255, 255);
        }

        #weblogo{
            background: url("https://cdn-icons-png.flaticon.com/512/10799/10799971.png");
            background-size: contain;
            width: 40px;
            height: 40px;
            margin-right: 10px;
        }

        nav{
            display: flex;
            flex-direction: row;
            justify-content: flex-end;
            align-items: flex-end;
            color: white;
            margin: 10px;
        }

        nav ul{
            display: flex;
            flex-direction: row;
            font-size: 20px;
            font-family: 'Special Gothic Expanded One', cursive;
        }

        ul li{
            color: #C9D1D9;
            list-style: none;
            padding: 10px;
        }

        .page:hover{
            scale: 1.2;
            transition: 0.4s ease-in-out;
            background-color: #58A6FF;
            color: #0D1117;
            border-radius: 15px;
        }

        #contacts{
            cursor: pointer;
        }

        body{ 
            background-color: #0D1117;
            color: #C9D1D9;
        }

        section{
            display: flex;
            flex-direction: column;
            align-items: center;
            margin: 60px;
        }

        #credential{
            display:flex;
            flex-direction: column;
            align-items: center;
            background-color: #21262D;
            border-radius: 15px;
            width: 800px;
            height: 450px;
        }

        #login{
            font-family: 'Special Gothic Expanded One', cursive;
            font-size: 50px;
            font-weight: bold;
            margin: 30px;
            margin-bottom: 10px;
        }

        form{
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .cred{
            display: flex;
            flex-direction: row;
            font-family: 'Lilita One', cursive;
            margin: 15px;
            align-items: center;
            justify-content: flex-start;
            width: 500px;
        }

        label{
            border-radius: 10px;
            text-align: left;
            align-self: center;
            padding: 10px;
            font-size: 20px;
            width: 200px;
            font-weight: bold;
        }

        input, select {
            flex: 2;
            padding: 10px;
            border-radius: 10px;
            border: none;
            width: 100%;
            font-size: 16px;
        }

        #submit{
            align-self: center;
            font-size: 30px;
            font-weight: bold;
            width: 150px;
            margin: 10px;
            padding: 20px;
            border-radius: 15px;
            cursor: pointer;
            background-color: #238636;
            color: white;
            transition: background-color 0.3s ease-in-out;
        }

        #submit:hover{
            scale: 1.2;
            transition: 0.4s ease-in-out;
            background-color: rgb(4, 146, 42);
            color: white;
        }

        #new{
            text-decoration: underline;
            font-family: 'Poetsen One', cursive;
            font-size: 10px;
            align-self: center;
            text-decoration: rgb(51, 51, 169);
            margin: 10px;
        }

        #new:hover{
            color: rgb(91, 91, 222);
            scale: 1.2;
            transition: 0.3s ease-in-out;
        }

        footer{
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            background-color: rgb(46, 53, 62);
            color: white;
            border-radius: 15px;
            margin: 50px;
        }

        #made_by{
            display: flex;
            flex-direction: row;
            font-size: 40px;
            font-family: 'Pacifico', cursive;
        }

        .founders{
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
            font-size: 25px;
            font-family: 'Lato',cursive;
        }

        .links{
            display: flex;
            flex-direction: row;
            align-items: center;
            justify-content: center;
        }

        .links img {
            width: 40px; 
            height: auto; 
        }
    </style>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            document.getElementById("contacts").addEventListener("click", () => {
                document.querySelector("footer").scrollIntoView({ behavior: "smooth" });
            });

            document.getElementById("login_form").addEventListener("submit", function (e) {
                const email = document.querySelector('input[name="email"]').value.trim();
                const password = document.querySelector('input[name="password"]').value.trim();

                if (!(email && password)) {
                    e.preventDefault();
                    alert("Fill in all the details.");
                }
            });
        });
    </script>
</head>
<body>
    <div id="wrapper">
        <header>
            <div id="logo"><div id="weblogo"></div>OUTPASS MANAGER</div>
            <nav>
                <ul>
                    <li class="page"><a href="homepage.php">Home</a></li>
                    <li class="page"><a href="signup.php">Sign-Up</a></li>
                    <li class="page"><a href="login.php">Login</a></li>
                    <li class="page" id="contacts">Contacts</li>
                </ul>
            </nav>
        </header>

        <section>
            <div id="credential">
                <div id="login">LOGIN</div>
                <form id="login_form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                    <div class="cred">
                        <label>Enter your Email</label>
                        <input type="email" name="email" placeholder="Email" value="<?php echo htmlspecialchars($email); ?>" required>
                        <span class="error"><?php echo $emailErr; ?></span>
                    </div>
                    <div class="cred">
                        <label>Enter password</label>
                        <input type="password" name="password" placeholder="Password" required>
                        <span class="error"><?php echo $passwordErr; ?></span>
                    </div>
                    <button id="submit" type="submit">Login</button>
                    <div id="new"><a href="signup.php">New user? Sign-Up here!</a></div>
                </form>
            </div>
        </section>
    </div>
</body>
</html>


<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";   // better than 127.0.0.1 on Windows
$user = "root";
$password = "pass123";
$dbname = "test_db_new";

$conn = mysqli_connect($host, $user, $password, $dbname);

if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

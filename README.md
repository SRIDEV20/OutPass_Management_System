# 🏫 OutPass Management System

The **OutPass Management System** is a full-stack web application built using **PHP and MySQL** to digitize and automate the hostel outpass approval process.  
It replaces manual paperwork with a secure, role-based system for students and wardens, featuring dashboards, approvals, login tracking, and QR-based gate passes.

---

## 🚀 Key Features

### 👨‍🎓 Student Features
- Secure login and signup system
- Student profile management
- Apply for **Day Pass** or **Home Pass**
- Track outpass request status (Pending / Approved / Rejected)
- View request history with filters
- Download **approved outpass as a PDF with QR code**
- Overdue request tracking

### 🛡️ Warden Features
- Secure warden-only dashboard
- View all student outpass requests
- Approve or reject requests
- Bulk approve / reject multiple requests
- Monthly statistics overview
- View top travel destinations analytics
- Access student login history

### 📋 Admin / Logs
- Track student login activity
- Delete student records when required
- Session-based access control

---

## 🧱 Tech Stack

| Layer        | Technology |
|-------------|------------|
| Frontend    | HTML, CSS, JavaScript |
| Backend     | PHP (Prepared Statements) |
| Database    | MySQL |
| Security    | Sessions, Password Hashing (`password_hash`) |
| PDF & QR    | jsPDF, QRCode.js |

---

## 🗂️ Project Structure

OutPass_Management_System/
│
├── homepage.php
├── login.php
├── signup.php
├── logout.php
│
├── student_dashboard.php
├── student_profile.php
│
├── warden_dashboard.php
├── admin_page.php
│
├── db_connect.php
├── README.md

---

## 🔐 Authentication & Roles

- **Student**
  - Apply for outpass
  - View request status and history
  - Download approved outpasses

- **Warden**
  - Approve or reject outpass requests
  - View analytics and student login logs

All role-based access is enforced using **PHP sessions**.

---

## 🧾 Database Design

Main tables used:
- `users`
- `students`
- `users_log`
- `outpass_requests`
- `notifications`
- `user_profiles`

✔ Uses prepared statements for all queries  
✔ Protects against SQL Injection  
✔ Relational and normalized schema

---

## 📄 QR-Based Outpass System

- Each outpass request generates a **unique QR code**
- Approved requests can be downloaded as a **PDF**
- QR code is used for **gate verification**
- PDF contains student and outpass details

---

## 🛠️ Installation & Setup

1. Clone the repository
   ```bash
   git clone https://github.com/SRIDEV20/OutPass_Management_System.git
Create MySQL database

2. Database name: test_db_new
3. Import required tables into the database
4. Update database credentials in: db_connect.php
5. Start PHP built-in server from project root php -S localhost:8000
6. Open the application in browser http://localhost:8000/homepage.php

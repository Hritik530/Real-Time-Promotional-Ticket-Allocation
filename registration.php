<?php
session_start();
if (isset($_SESSION["user"])) {
   header("Location: index.php");
   die();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Form</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-container">
    <div class="auth-form">
        <h2>Create Account</h2>
        <p>Join our campaign management platform</p>
        
        <?php
        if (isset($_POST["submit"])) {
           $fullName = trim($_POST["fullname"]);
           $email = trim($_POST["email"]);
           $password = $_POST["password"];
           $passwordRepeat = $_POST["repeat_password"];
           
           $passwordHash = password_hash($password, PASSWORD_DEFAULT);
           $errors = array();
           
           if (empty($fullName) OR empty($email) OR empty($password) OR empty($passwordRepeat)) {
            array_push($errors,"All fields are required");
           }
           if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            array_push($errors, "Email is not valid");
           }
           if (strlen($password)<8) {
            array_push($errors,"Password must be at least 8 characters long");
           }
           if ($password!==$passwordRepeat) {
            array_push($errors,"Password does not match");
           }
           require_once "database.php";
           $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
           mysqli_stmt_bind_param($stmt, "s", $email);
           mysqli_stmt_execute($stmt);
           mysqli_stmt_store_result($stmt);
           $rowCount = mysqli_stmt_num_rows($stmt);
           mysqli_stmt_close($stmt);

           if ($rowCount > 0) {
            array_push($errors, "Email already exists!");
           }
           if (count($errors) > 0) {
            foreach ($errors as $error) {
                echo "<div class='alert alert-danger' style='border-radius: 8px; border-left: 4px solid #e74c3c; margin-bottom: 15px;'>" . htmlspecialchars($error) . "</div>";
            }
           } else {
            $sql = "INSERT INTO users (full_name, email, password) VALUES (?, ?, ?)";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "sss", $fullName, $email, $passwordHash);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            echo "<div class='alert alert-success' style='border-radius: 8px; border-left: 4px solid #27ae60; margin-bottom: 15px;'><strong>Success!</strong> You are registered successfully. <a href='login.php'>Login here</a></div>";
           }          
        }
        ?>

        <form action="registration.php" method="post">
            <div class="form-group">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" name="fullname" placeholder="Your full name" required>
            </div>
            <div class="form-group">
                <label class="form-label">Email Address</label>
                <input type="email" class="form-control" name="email" placeholder="you@example.com" required>
            </div>
            <div class="form-group">
                <label class="form-label">Password</label>
                <input type="password" class="form-control" name="password" placeholder="Min. 8 characters" required>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm Password</label>
                <input type="password" class="form-control" name="repeat_password" placeholder="Re-enter password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100" name="submit">Create Account</button> 
        </form>

        <div class="auth-footer">
            <p>Already have an account? <a href="login.php">Login here</a></p>
        </div>
    </div>
</body>
</html>
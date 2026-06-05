<?php
session_start();

if (isset($_SESSION["user"])) {
    header("Location: index.php");
    exit;
}

$errorMessage = '';
$emailValue = '';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["login"])) {
    $emailValue = trim($_POST["email"]);
    $password = $_POST["password"];

    if (empty($emailValue) || empty($password)) {
        $errorMessage = "Please provide both email and password.";
    } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = "Please enter a valid email address.";
    } else {
        require_once "database.php";

        $stmt = mysqli_prepare($conn, "SELECT id, password FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $emailValue);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) === 1) {
            mysqli_stmt_bind_result($stmt, $userId, $passwordHash);
            mysqli_stmt_fetch($stmt);
        }

        mysqli_stmt_close($stmt);

        if (!empty($passwordHash) && password_verify($password, $passwordHash)) {
            $_SESSION["user"] = $userId;
            header("Location: index.php");
            exit;
        }

        $errorMessage = "Email or password is incorrect.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Form</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-container">
    <div class="auth-form">
        <h2>Welcome Back</h2>
        <p>Login to access your account</p>
        
        <?php if ($errorMessage): ?>
            <div class="alert alert-danger" style="border-radius: 8px; border-left: 4px solid #e74c3c;">
                <strong>Error:</strong> <?php echo htmlspecialchars($errorMessage); ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="post">
            <div class="form-group">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" value="<?php echo htmlspecialchars($emailValue); ?>" placeholder="you@example.com" required>
            </div>
            <div class="form-group">
                <label for="password" class="form-label">Password</label>
                <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
            </div>
            <button type="submit" name="login" class="btn btn-primary w-100">Sign In</button>
        </form>

        <div class="auth-footer">
            <p>Don't have an account? <a href="registration.php">Create one now</a></p>
        </div>
    </div>
</body>
</html>
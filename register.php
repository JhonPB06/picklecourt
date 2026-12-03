<?php
session_start();
require_once 'db.php';

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    $skill_level = $_POST['skill_level'];

    if (!in_array($role, ['player', 'manager'])) {
        $role = 'player';
    }

    $checkSql = "SELECT user_id FROM users WHERE email = ?";
    $checkStmt = sqlsrv_query($conn, $checkSql, [$email]);

    if ($checkStmt && sqlsrv_fetch_array($checkStmt, SQLSRV_FETCH_ASSOC)) {
        $error = "An account with this email already exists.";
    } else {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $insertSql = "INSERT INTO users (full_name, email, password_hash, role, skill_level) 
                      VALUES (?, ?, ?, ?, ?)";
        $params = [$full_name, $email, $password_hash, $role, $skill_level];
        $insertStmt = sqlsrv_query($conn, $insertSql, $params);

        if ($insertStmt) {
            $success = "Registration successful! You can now log in.";
        } else {
            $error = "Registration failed: " . print_r(sqlsrv_errors(), true);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-wrapper">
    <div class="card auth-card p-4">
        <div class="text-center mb-4">
            <h3 class="fw-bold mb-1">Pickle<span class="text-success">Court</span></h3>
            <p class="text-muted small mb-0">Create your player or facility manager account</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <div class="mb-3">
                <label class="form-label fw-semibold">Full Name</label>
                <input type="text" name="full_name" class="form-control" placeholder="Juan Dela Cruz" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Email Address</label>
                <input type="email" name="email" class="form-control" placeholder="you@example.com" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Account Type</label>
                <select name="role" class="form-select">
                    <option value="player">Player (Book courts & join Open Play)</option>
                    <option value="manager">Court Manager (List venues & host Open Play)</option>
                </select>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold">Pickleball Skill Level</label>
                <select name="skill_level" class="form-select">
                    <option value="Beginner">Beginner</option>
                    <option value="Intermediate">Intermediate</option>
                    <option value="Advanced">Advanced</option>
                    <option value="Open">Open</option>
                </select>
            </div>

            <button type="submit" class="btn btn-pb w-100 py-2">Create Account</button>
        </form>

        <p class="text-center small mt-3 mb-0">
            Already have an account? <a href="login.php" class="text-success fw-semibold">Log in</a>
        </p>
    </div>
</body>
</html>
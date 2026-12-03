<?php
require_once 'auth_check.php';
requireRole('player');
require_once 'db.php';

$player_id = $_SESSION['user_id'];
$message = "";
$error = "";

// 1. Handle Profile Update
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $skill_level = $_POST['skill_level'];
    $preferred_sport = trim($_POST['preferred_sport']);

    $sql = "UPDATE users SET full_name = ?, skill_level = ?, preferred_sport = ? WHERE user_id = ?";
    if (sqlsrv_query($conn, $sql, [$full_name, $skill_level, $preferred_sport, $player_id])) {
        $_SESSION['full_name'] = $full_name;
        $message = "Profile updated successfully!";
    } else {
        $error = "Update failed: " . print_r(sqlsrv_errors(), true);
    }

    // Handle optional avatar upload into images/
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $new_avatar = "avatar_" . $player_id . "_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['avatar']['tmp_name'], "images/" . $new_avatar)) {
                sqlsrv_query($conn, "UPDATE users SET avatar_url = ? WHERE user_id = ?", [$new_avatar, $player_id]);
                $message = "Profile and avatar updated!";
            }
        } else {
            $error = "Invalid image format. Use JPG, PNG, or WEBP.";
        }
    }
}

// 2. Fetch Current User Profile
$uStmt = sqlsrv_query($conn, "SELECT * FROM users WHERE user_id = ?", [$player_id]);
$user = sqlsrv_fetch_array($uStmt, SQLSRV_FETCH_ASSOC);
$avatar_file = !empty($user['avatar_url']) ? $user['avatar_url'] : 'default_avatar.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link" href="player_dashboard.php">Dashboard</a>
                <a class="nav-link" href="player_courts.php">Book a Court</a>
                <a class="nav-link" href="player_open_play.php">Open Play</a>
                <a class="nav-link active" href="player_profile.php">Profile</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="row justify-content-center">
            <div class="col-lg-7">
                <div class="card p-4">
                    <h3 class="fw-bold mb-4">My Player Profile</h3>

                    <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
                    <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

                    <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom">
                        <img src="images/<?= htmlspecialchars($avatar_file) ?>" alt="Avatar" class="profile-avatar">
                        <div>
                            <h5 class="fw-bold mb-1"><?= htmlspecialchars($user['full_name']) ?></h5>
                            <p class="text-muted mb-1"><?= htmlspecialchars($user['email']) ?></p>
                            <span class="badge bg-success"><?= htmlspecialchars($user['skill_level']) ?></span>
                        </div>
                    </div>

                    <form method="POST" action="player_profile.php" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Full Name</label>
                            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($user['full_name']) ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Skill Level</label>
                            <select name="skill_level" class="form-select">
                                <?php foreach (['Beginner', 'Intermediate', 'Advanced', 'Open'] as $lvl): ?>
                                    <option value="<?= $lvl ?>" <?= ($user['skill_level'] === $lvl) ? 'selected' : '' ?>><?= $lvl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Preferred Sport</label>
                            <input type="text" name="preferred_sport" class="form-control" value="<?= htmlspecialchars($user['preferred_sport']) ?>" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">Change Profile Picture</label>
                            <input type="file" name="avatar" class="form-control" accept="image/*">
                        </div>

                        <button type="submit" name="update_profile" class="btn btn-pb px-4">Save Profile</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
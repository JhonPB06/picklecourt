<?php
require_once 'auth_check.php';
requireRole('manager');
require_once 'db.php';

$manager_id = $_SESSION['user_id'];$message = "";
$error = "";

// 1. Fetch manager's courts for the dropdown
$courts = [];$courtSql = "SELECT c.court_id, c.court_name, v.venue_name 
             FROM courts c 
             JOIN venues v ON c.venue_id = v.venue_id 
             WHERE v.manager_id = ?";
$cStmt = sqlsrv_query($conn, $courtSql, [$manager_id]);
while ($row = sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC)) {
    $courts[] =$row;
}

// 2. Handle Create Open Play Session
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['create_session'])) {
    $court_id = (int)$_POST['court_id'];
    $title = trim($_POST['title']);
    $session_date = $_POST['session_date']; 
    $start_hour = (int)$_POST['start_hour'];
    $duration = (int)$_POST['duration'];
    $end_hour = $start_hour + $duration;
    $max_slots = (int)$_POST['max_slots'];
    $fee_per_slot = (float)$_POST['fee_per_slot'];
    $skill_requirement = $_POST['skill_requirement'];

    $start_time = sprintf("%02d:00:00", $start_hour);
    $end_time = ($end_hour >= 24) ? "23:59:00" : sprintf("%02d:00:00", $end_hour);

    $sql = "INSERT INTO open_play_sessions (court_id, title, session_date, start_time, end_time, max_slots, fee_per_slot, skill_requirement) 
            VALUES (?, ?, CONVERT(DATE, ?, 23), CONVERT(TIME, ?, 108), CONVERT(TIME, ?, 108), ?, ?, ?)";
    $params = [$court_id, $title, $session_date, $start_time, $end_time, $max_slots, $fee_per_slot, $skill_requirement];

    if (sqlsrv_query($conn, $sql, $params)) {
        $message = "Open Play session created!";
    } else {
        $error = "Failed to create session: " . print_r(sqlsrv_errors(), true);
    }
}

// 3. Handle Update Open Play Session
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_session'])) {
    $session_id = (int)$_POST['session_id'];
    $title = trim($_POST['title']);
    $session_date =$_POST['session_date'];
    $max_slots = (int)$_POST['max_slots'];
    $fee_per_slot = (float)$_POST['fee_per_slot'];
    $skill_requirement =$_POST['skill_requirement'];

    $sql = "UPDATE open_play_sessions 
            SET title = ?, session_date = ?, max_slots = ?, fee_per_slot = ?, skill_requirement = ? 
            WHERE session_id = ?";
    if (sqlsrv_query($conn,$sql, [$title,$session_date, $max_slots,$fee_per_slot, $skill_requirement,$session_id])) {
        header("Location: manager_open_play.php?msg=updated");
        exit();
    } else {
        $error = "Failed to update session: " . print_r(sqlsrv_errors(), true);
    }
}

// 4. Handle Delete Open Play Session
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_session'])) {$session_id = (int)$_POST['session_id'];$sql = "DELETE FROM open_play_sessions WHERE session_id = ?";
    if (sqlsrv_query($conn,$sql, [$session_id])) {$message = "Open Play session deleted.";
    } else {
        $error = "Failed to delete session: " . print_r(sqlsrv_errors(), true);
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {$message = "Open Play session updated!";
}

// 5. Check if editing a specific session 
$edit_session = null;
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $eStmt = sqlsrv_query($conn, "SELECT * FROM open_play_sessions WHERE session_id = ?", [$edit_id]);$edit_session = ($eStmt) ? sqlsrv_fetch_array($eStmt, SQLSRV_FETCH_ASSOC) : null;
}

// 6. Fetch all Open Play sessions for current manager
$sessions = [];$listSql = "SELECT s.*, c.court_name,
            COALESCE(SUM(CASE WHEN r.status = 'joined' THEN r.slots_reserved ELSE 0 END), 0) AS booked_slots
            FROM open_play_sessions s
            JOIN courts c ON s.court_id = c.court_id
            JOIN venues v ON c.venue_id = v.venue_id
            LEFT JOIN open_play_registrations r ON s.session_id = r.session_id
            WHERE v.manager_id = ?
            GROUP BY s.session_id, s.court_id, s.title, s.session_date, s.start_time, s.end_time, s.max_slots, s.fee_per_slot, s.skill_requirement, c.court_name
            ORDER BY s.session_date DESC, s.start_time ASC";
$lStmt = sqlsrv_query($conn, $listSql, [$manager_id]);
while ($row = sqlsrv_fetch_array($lStmt, SQLSRV_FETCH_ASSOC)) {
    $sessions[] =$row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Open Play - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span> <span class="badge bg-success ms-1">Manager</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link" href="manager_dashboard.php">Dashboard</a>
                <a class="nav-link" href="manager_courts.php">Courts & Hours</a>
                <a class="nav-link active" href="manager_open_play.php">Open Play</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <h2 class="fw-bold mb-4">Manage Open Play Sessions</h2>

        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if (empty($courts)): ?>
            <div class="alert alert-warning">
                You need to <a href="manager_courts.php" class="fw-semibold">create a venue and add at least one court</a> before hosting Open Play sessions.
            </div>
        <?php elseif ($edit_session): ?>
            <div class="card p-4 mb-4">
                <h4 class="fw-bold mb-3">Edit Open Play Session</h4>
                <form method="POST" action="manager_open_play.php">
                    <input type="hidden" name="session_id" value="<?= $edit_session['session_id'] ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Session Title</label>
                            <input type="text" name="title" class="form-control" value="<?= htmlspecialchars($edit_session['title']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Date</label>
                            <input type="date" name="session_date" class="form-control" value="<?= $edit_session['session_date']->format('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Player Slots</label>
                            <input type="number" name="max_slots" class="form-control" min="2" max="40" value="<?= $edit_session['max_slots'] ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Fee per Slot (PHP)</label>
                            <input type="number" step="0.01" name="fee_per_slot" class="form-control" value="<?= $edit_session['fee_per_slot'] ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Skill Level</label>
                            <select name="skill_requirement" class="form-select">
                                <?php foreach (['All Levels', 'Beginner', 'Intermediate', 'Advanced'] as $lvl): ?>
                                    <option value="<?= $lvl ?>" <?= ($edit_session['skill_requirement'] === $lvl) ? 'selected' : '' ?>><?= $lvl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3 d-flex gap-2">
                        <button type="submit" name="update_session" class="btn btn-pb">Save Changes</button>
                        <a href="manager_open_play.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <div class="card p-4 mb-4">
                <h4 class="fw-bold mb-3">Host a New Open Play Session</h4>
                <form method="POST" action="manager_open_play.php">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Court</label>
                            <select name="court_id" class="form-select" required>
                                <?php foreach ($courts as $c): ?>
                                    <option value="<?= $c['court_id'] ?>"><?= htmlspecialchars($c['court_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Session Title</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g., Saturday Morning Open Play" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Date</label>
                            <input type="date" name="session_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Start Time</label>
                            <select name="start_hour" class="form-select" required>
                                <?php for ($h = 6; $h <= 20; $h++): ?>
                                    <option value="<?= $h ?>"><?= date("g:00 A", strtotime("$h:00")) ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Duration (Hours)</label>
                            <select name="duration" class="form-select">
                                <option value="2">2 Hours</option>
                                <option value="3">3 Hours</option>
                                <option value="4">4 Hours</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Max Player Slots</label>
                            <input type="number" name="max_slots" class="form-control" min="2" max="40" value="12" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Fee per Slot (PHP)</label>
                            <input type="number" step="0.01" name="fee_per_slot" class="form-control" placeholder="200.00" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Skill Requirement</label>
                            <select name="skill_requirement" class="form-select">
                                <option value="All Levels">All Levels</option>
                                <option value="Beginner">Beginner</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" name="create_session" class="btn btn-pb mt-3">Create Open Play</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header card-header-pb py-3">Your Scheduled Open Play Sessions</div>
            <div class="card-body p-0">
                <?php if (empty($sessions)): ?>
                    <p class="p-4 mb-0 text-muted">No Open Play sessions scheduled yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Court</th>
                                    <th>Date & Time</th>
                                    <th>Skill</th>
                                    <th>Slots</th>
                                    <th>Fee</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sessions as $s): ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($s['title']) ?></td>
                                    <td><?= htmlspecialchars($s['court_name']) ?></td>
                                    <td>
                                        <?= $s['session_date']->format('Y-m-d') ?><br>
                                        <small class="text-muted"><?= $s['start_time']->format('g:i A') ?> - <?= $s['end_time']->format('g:i A') ?></small>
                                    </td>
                                    <td><span class="badge bg-info text-dark"><?= htmlspecialchars($s['skill_requirement']) ?></span></td>
                                    <td><?= $s['booked_slots'] ?> / <?= $s['max_slots'] ?></td>
                                    <td>₱<?= number_format($s['fee_per_slot'], 2) ?></td>
                                    <td>
                                        <a href="manager_open_play.php?edit_id=<?= $s['session_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form method="POST" action="manager_open_play.php" class="d-inline">
                                            <input type="hidden" name="session_id" value="<?= $s['session_id'] ?>">
                                            <button type="submit" name="delete_session" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
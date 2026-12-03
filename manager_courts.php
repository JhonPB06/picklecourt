<?php
require_once 'auth_check.php';
requireRole('manager');
require_once 'db.php';

$manager_id = $_SESSION['user_id'];
$message = "";
$error = "";

// 1. Fetch Manager's Venue
$vSql = "SELECT * FROM venues WHERE manager_id = ?";
$vStmt = sqlsrv_query($conn, $vSql, [$manager_id]);
$venue = ($vStmt) ? sqlsrv_fetch_array($vStmt, SQLSRV_FETCH_ASSOC) : null;

// 2. Venue Creation
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['create_venue']) && !$venue) {
    $venue_name = trim($_POST['venue_name']);
    $location = trim($_POST['location']);
    $description = trim($_POST['description']);

    $sql = "INSERT INTO venues (manager_id, venue_name, location, description) VALUES (?, ?, ?, ?)";
    if (sqlsrv_query($conn, $sql, [$manager_id, $venue_name, $location, $description])) {
        header("Location: manager_courts.php");
        exit();
    } else {
        $error = "Failed to create venue: " . print_r(sqlsrv_errors(), true);
    }
}

// 3. Adding a New Court
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_court']) && $venue) {
    $court_name = trim($_POST['court_name']);
    $hourly_rate = (float)$_POST['hourly_rate'];
    $surface_type = trim($_POST['surface_type']);
    $image_name = null;

    if (isset($_FILES['court_image']) && $_FILES['court_image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['court_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            if (!is_dir('images')) {
                mkdir('images', 0777, true);
            }
            $image_name = "court_" . time() . "_" . rand(100, 999) . "." . $ext;
            move_uploaded_file($_FILES['court_image']['tmp_name'], "images/" . $image_name);
        } else {
            $error = "Invalid image format. Please use JPG, PNG, or WEBP.";
        }
    }

    if (empty($error)) {
        $sql = "INSERT INTO courts (venue_id, court_name, hourly_rate, surface_type, court_image) VALUES (?, ?, ?, ?, ?)";
        if (sqlsrv_query($conn, $sql, [$venue['venue_id'], $court_name, $hourly_rate, $surface_type, $image_name])) {
            $message = "Court added successfully!";
        } else {
            $error = "Failed to add court: " . print_r(sqlsrv_errors(), true);
        }
    }
}

// 4. Updating an Existing Court 
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_court']) && $venue) {
    $court_id = (int)$_POST['court_id'];
    $court_name = trim($_POST['court_name']);
    $hourly_rate = (float)$_POST['hourly_rate'];
    $surface_type = trim($_POST['surface_type']);

    // Update basic court details first
    $updSql = "UPDATE courts SET court_name = ?, hourly_rate = ?, surface_type = ? WHERE court_id = ? AND venue_id = ?";
    if (sqlsrv_query($conn, $updSql, [$court_name, $hourly_rate, $surface_type, $court_id, $venue['venue_id']])) {
        $message = "Court details updated!";
    } else {
        $error = "Failed to update court: " . print_r(sqlsrv_errors(), true);
    }

    // If a new picture was uploaded, save it and update court_image
    if (isset($_FILES['court_image']) && $_FILES['court_image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['court_image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            if (!is_dir('images')) {
                mkdir('images', 0777, true);
            }
            $new_filename = "court_" . $court_id . "_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['court_image']['tmp_name'], "images/" . $new_filename)) {
                sqlsrv_query($conn, "UPDATE courts SET court_image = ? WHERE court_id = ? AND venue_id = ?", [$new_filename, $court_id, $venue['venue_id']]);
                $message = "Court details and picture updated!";
            }
        } else {
            $error = "Invalid image format. Please use JPG, PNG, or WEBP.";
        }
    }
}

// 4. Handle Deleting a Court
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_court']) && $venue) {
    $court_id = (int)$_POST['court_id'];

    $checkStmt = sqlsrv_query($conn, "SELECT court_image FROM courts WHERE court_id = ? AND venue_id = ?", [$court_id, $venue['venue_id']]);
    $courtRow = ($checkStmt) ? sqlsrv_fetch_array($checkStmt, SQLSRV_FETCH_ASSOC) : null;

    if ($courtRow) {
        sqlsrv_query($conn, "DELETE FROM open_play_registrations WHERE session_id IN (SELECT session_id FROM open_play_sessions WHERE court_id = ?)", [$court_id]);
        sqlsrv_query($conn, "DELETE FROM open_play_sessions WHERE court_id = ?", [$court_id]);
        sqlsrv_query($conn, "DELETE FROM court_bookings WHERE court_id = ?", [$court_id]);
        if (sqlsrv_query($conn, "DELETE FROM courts WHERE court_id = ? AND venue_id = ?", [$court_id, $venue['venue_id']])) {
            if (!empty($courtRow['court_image']) && $courtRow['court_image'] !== 'default_court.jpg') {
                $imgPath = "images/" . $courtRow['court_image'];
                if (file_exists($imgPath)) {
                    unlink($imgPath);
                }
            }
            $message = "Court and its associated schedules were deleted.";
        } else {
            $error = "Failed to delete court: " . print_r(sqlsrv_errors(), true);
        }
    }
}   

// 5. Handle Blocking Unavailable Hours
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['block_hours']) && $venue) {
    $court_id = (int)$_POST['court_id'];
    $block_date = $_POST['block_date'];
    $start_hour = (int)$_POST['start_hour'];
    $start_time = sprintf("%02d:00:00", $start_hour);
    $end_time = sprintf("%02d:00:00", $start_hour + 1);

    $blkSql = "INSERT INTO court_bookings (court_id, user_id, booking_date, start_time, end_time, total_price, status) 
               VALUES (?, ?, CONVERT(DATE, ?, 23), CONVERT(TIME, ?, 108), CONVERT(TIME, ?, 108), 0, 'blocked')";
    if (sqlsrv_query($conn, $blkSql, [$court_id, $manager_id, $block_date, $start_time, $end_time])) {
        $message = "Time slot blocked successfully!";
    } else {
        $error = "Failed to block slot: " . print_r(sqlsrv_errors(), true);
    }
}

// 6. Fetch All Courts for This Venue
$courts = [];
if ($venue) {
    $cStmt = sqlsrv_query($conn, "SELECT * FROM courts WHERE venue_id = ? ORDER BY court_id ASC", [$venue['venue_id']]);
    while ($row = sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC)) {
        $courts[] = $row;
    }
}

// 7. Check if Editing or Previewing a Specific Court via URL 
$edit_court = null;
$preview_court = null;

if ($venue && isset($_GET['edit_court_id'])) {
    $eStmt = sqlsrv_query($conn, "SELECT * FROM courts WHERE court_id = ? AND venue_id = ?", [(int)$_GET['edit_court_id'], $venue['venue_id']]);
    $edit_court = ($eStmt) ? sqlsrv_fetch_array($eStmt, SQLSRV_FETCH_ASSOC) : null;
}

if ($venue && isset($_GET['preview_court_id'])) {
    $pStmt = sqlsrv_query($conn, "SELECT * FROM courts WHERE court_id = ? AND venue_id = ?", [(int)$_GET['preview_court_id'], $venue['venue_id']]);
    $preview_court = ($pStmt) ? sqlsrv_fetch_array($pStmt, SQLSRV_FETCH_ASSOC) : null;
}

// 8. Fetch Upcoming Blocked Slots
$blocked_slots = [];
if ($venue) {
    $bSql = "SELECT b.booking_date, b.start_time, b.end_time, c.court_name
             FROM court_bookings b
             JOIN courts c ON b.court_id = c.court_id
             WHERE c.venue_id = ? AND b.status = 'blocked' AND b.booking_date >= CAST(GETDATE() AS DATE)
             ORDER BY b.booking_date ASC, b.start_time ASC";
    $bStmt = sqlsrv_query($conn, $bSql, [$venue['venue_id']]);
    while ($row = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
        $blocked_slots[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Courts - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span> <span class="badge bg-success ms-1">Manager</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link" href="manager_dashboard.php">Dashboard</a>
                <a class="nav-link active" href="manager_courts.php">Courts & Hours</a>
                <a class="nav-link" href="manager_open_play.php">Open Play</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <h2 class="fw-bold mb-4">Manage Venue & Courts</h2>

        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if (!$venue): ?>
            <div class="card p-4">
                <h4 class="fw-bold mb-3">Step 1: Register Your Facility / Venue</h4>
                <form method="POST" action="manager_courts.php">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Venue Name</label>
                        <input type="text" name="venue_name" class="form-control" placeholder="e.g., Dink City Pickleball Club" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Location / Address</label>
                        <input type="text" name="location" class="form-control" placeholder="e.g., Tagaytay City, Cavite" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" rows="3" class="form-control" placeholder="Indoor/outdoor courts, parking, amenities..."></textarea>
                    </div>
                    <button type="submit" name="create_venue" class="btn btn-pb">Save Venue</button>
                </form>
            </div>
        <?php else: ?>
            <!-- Venue Summary Card -->
            <div class="card p-4 mb-4">
                <h4 class="fw-bold mb-1"><?= htmlspecialchars($venue['venue_name']) ?></h4>
                <p class="text-success fw-semibold mb-2"><?= htmlspecialchars($venue['location']) ?></p>
                <p class="text-muted mb-0"><?= htmlspecialchars($venue['description']) ?></p>
            </div>

            <!-- COURT PREVIEW CARD (Appears when you click a court name or "Preview") -->
            <?php if ($preview_court): ?>
                <div class="card mb-4 overflow-hidden border border-success">
                    <div class="card-header card-header-pb d-flex justify-content-between align-items-center py-3">
                        <span>Court Preview: <?= htmlspecialchars($preview_court['court_name']) ?></span>
                        <a href="manager_courts.php" class="btn btn-sm btn-outline-light">Close Preview</a>
                    </div>
                    <div class="row g-0">
                        <div class="col-md-5 bg-light d-flex align-items-center justify-content-center">
                            <?php if (!empty($preview_court['court_image']) && $preview_court['court_image'] !== 'default_court.jpg'): ?>
                                <img src="images/<?= htmlspecialchars($preview_court['court_image']) ?>" alt="<?= htmlspecialchars($preview_court['court_name']) ?>" class="w-100 h-100" style="max-height: 280px; object-fit: cover;">
                            <?php else: ?>
                                <div class="p-5 text-center text-muted">
                                    <p class="mb-2">No picture uploaded for this court yet.</p>
                                    <a href="manager_courts.php?edit_court_id=<?= $preview_court['court_id'] ?>" class="btn btn-sm btn-pb">Upload Picture Now</a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-7 p-4">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h4 class="fw-bold mb-0"><?= htmlspecialchars($preview_court['court_name']) ?></h4>
                                <span class="badge bg-success fs-6">₱<?= number_format($preview_court['hourly_rate'], 2) ?> / hr</span>
                            </div>
                            <p class="text-muted mb-2"><strong>Venue:</strong> <?= htmlspecialchars($venue['venue_name']) ?> (<?= htmlspecialchars($venue['location']) ?>)</p>
                            <p class="mb-4"><strong>Surface Type:</strong> <?= htmlspecialchars($preview_court['surface_type']) ?></p>
                            <div class="d-flex gap-2">
                                <a href="manager_courts.php?edit_court_id=<?= $preview_court['court_id'] ?>" class="btn btn-pb">Edit Court & Photo</a>
                                <a href="manager_courts.php" class="btn btn-outline-secondary">Close</a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row g-4">
                <!-- Left Column: Add OR Edit Court Form -->
                <div class="col-lg-5">
                    <?php if ($edit_court): ?>
                        <div class="card p-4 border border-primary">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold mb-0">Edit Court: <?= htmlspecialchars($edit_court['court_name']) ?></h5>
                                <a href="manager_courts.php" class="btn btn-sm btn-outline-secondary">Cancel</a>
                            </div>
                            <form method="POST" action="manager_courts.php" enctype="multipart/form-data">
                                <input type="hidden" name="court_id" value="<?= $edit_court['court_id'] ?>">
                                
                                <?php if (!empty($edit_court['court_image']) && $edit_court['court_image'] !== 'default_court.jpg'): ?>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold d-block">Current Picture</label>
                                        <img src="images/<?= htmlspecialchars($edit_court['court_image']) ?>" alt="Current Court" class="w-100 rounded" style="max-height: 180px; object-fit: cover;">
                                    </div>
                                <?php endif; ?>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Court Name</label>
                                    <input type="text" name="court_name" class="form-control" value="<?= htmlspecialchars($edit_court['court_name']) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Hourly Rate (PHP)</label>
                                    <input type="number" step="0.01" name="hourly_rate" class="form-control" value="<?= $edit_court['hourly_rate'] ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Surface Type</label>
                                    <select name="surface_type" class="form-select">
                                        <?php foreach (['Acrylic', 'Cushioned Court', 'Concrete', 'Wood / Gym Floor'] as $surf): ?>
                                            <option value="<?= $surf ?>" <?= ($edit_court['surface_type'] === $surf) ? 'selected' : '' ?>><?= $surf ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Upload New Picture (Optional)</label>
                                    <input type="file" name="court_image" class="form-control" accept="image/*">
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="submit" name="update_court" class="btn btn-pb w-100">Save Changes</button>
                                    <a href="manager_courts.php" class="btn btn-outline-secondary">Cancel</a>
                                </div>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="card p-4">
                            <h5 class="fw-bold mb-3">Add a Pickleball Court</h5>
                            <form method="POST" action="manager_courts.php" enctype="multipart/form-data">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Court Name</label>
                                    <input type="text" name="court_name" class="form-control" placeholder="e.g., Court 1 - Indoor Acrylic" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Hourly Rate (PHP)</label>
                                    <input type="number" step="0.01" name="hourly_rate" class="form-control" placeholder="450.00" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Surface Type</label>
                                    <select name="surface_type" class="form-select">
                                        <option value="Acrylic">Acrylic</option>
                                        <option value="Cushioned Court">Cushioned Court</option>
                                        <option value="Concrete">Concrete</option>
                                        <option value="Wood / Gym Floor">Wood / Gym Floor</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Court Photo (Optional)</label>
                                    <input type="file" name="court_image" class="form-control" accept="image/*">
                                </div>
                                <button type="submit" name="add_court" class="btn btn-pb w-100">Add Court</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column: Listed Courts & Block Hours -->
                <div class="col-lg-7">
                    <div class="card p-4 mb-4">
                        <h5 class="fw-bold mb-1">Your Listed Courts</h5>
                        <p class="text-muted small mb-3">Click a court name to preview its photo, or click Edit to update details and pictures.</p>
                        <?php if (empty($courts)): ?>
                            <p class="text-muted mb-0">No courts added yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Photo</th>
                                            <th>Court Name</th>
                                            <th>Surface</th>
                                            <th>Rate</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($courts as $c): ?>
                                        <tr>
                                            <td>
                                                <a href="manager_courts.php?preview_court_id=<?= $c['court_id'] ?>">
                                                    <?php if (!empty($c['court_image']) && $c['court_image'] !== 'default_court.jpg'): ?>
                                                        <img src="images/<?= htmlspecialchars($c['court_image']) ?>" alt="Court" width="64" height="46" style="object-fit: cover; border-radius: 6px;">
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">No Photo</span>
                                                    <?php endif; ?>
                                                </a>
                                            </td>
                                            <td>
                                                <a href="manager_courts.php?preview_court_id=<?= $c['court_id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                                    <?= htmlspecialchars($c['court_name']) ?>
                                                </a>
                                            </td>
                                            <td><?= htmlspecialchars($c['surface_type']) ?></td>
                                            <td>₱<?= number_format($c['hourly_rate'], 2) ?></td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                <a href="manager_courts.php?preview_court_id=<?= $c['court_id'] ?>" class="btn btn-sm btn-outline-success">Preview</a>
                                                <a href="manager_courts.php?edit_court_id=<?= $c['court_id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                                <form method="POST" action="manager_courts.php" class="d-inline">
                                                    <input type="hidden" name="court_id" value="<?= $c['court_id'] ?>">
                                                    <button type="submit" name="delete_court" class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($courts)): ?>
                    <div class="card p-4">
                        <h5 class="fw-bold mb-3">Block Unavailable Hours</h5>
                        <form method="POST" action="manager_courts.php">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Select Court</label>
                                <select name="court_id" class="form-select" required>
                                    <?php foreach ($courts as $c): ?>
                                        <option value="<?= $c['court_id'] ?>"><?= htmlspecialchars($c['court_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold">Date</label>
                                    <input type="date" name="block_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold">Hour to Block</label>
                                    <select name="start_hour" class="form-select" required>
                                        <?php for ($h = 8; $h <= 21; $h++): ?>
                                            <option value="<?= $h ?>">
                                                <?= date("g:00 A", strtotime("$h:00")) ?> - <?= date("g:00 A", strtotime(($h + 1) . ":00")) ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                            <button type="submit" name="block_hours" class="btn btn-outline-danger w-100">Block Time Slot</button>
                        </form>

                        <?php if (!empty($blocked_slots)): ?>
                            <hr>
                            <h6 class="fw-bold">Upcoming Blocked Hours</h6>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($blocked_slots as $b): ?>
                                    <li class="list-group-item px-0">
                                        <strong><?= htmlspecialchars($b['court_name']) ?></strong> — 
                                        <?= $b['booking_date']->format('Y-m-d') ?> 
                                        (<?= $b['start_time']->format('g:i A') ?> - <?= $b['end_time']->format('g:i A') ?>)
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
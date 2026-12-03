<?php
require_once 'auth_check.php';
requireRole('player');
require_once 'db.php';

$player_id = $_SESSION['user_id'];
$message = "";
$error = "";

// 1. Handle Joining an Open Play Session (Single or Multiple Slots)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['join_session'])) {
    $session_id = (int)$_POST['session_id'];
    $slots_requested = max(1, (int)$_POST['slots_reserved']);
    $guest_names = trim($_POST['guest_names'] ?? '');

    // Check max_slots, fee_per_slot, and current joined slots
    $checkSql = "SELECT s.max_slots, s.fee_per_slot,
                 COALESCE(SUM(CASE WHEN r.status = 'joined' THEN r.slots_reserved ELSE 0 END), 0) AS taken_slots
                 FROM open_play_sessions s
                 LEFT JOIN open_play_registrations r ON s.session_id = r.session_id
                 WHERE s.session_id = ?
                 GROUP BY s.max_slots, s.fee_per_slot";
    $cStmt = sqlsrv_query($conn, $checkSql, [$session_id]);
    $sessionInfo = ($cStmt) ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;

    if ($sessionInfo) {
        $slots_left = $sessionInfo['max_slots'] - $sessionInfo['taken_slots'];
        if ($slots_requested > $slots_left) {
            $error = "Only " . $slots_left . " slot(s) remaining for this session.";
        } else {
            $total_paid = $slots_requested * (float)$sessionInfo['fee_per_slot'];

            // Check if player already has an active registration
            $dupSql = "SELECT registration_id FROM open_play_registrations WHERE session_id = ? AND user_id = ? AND status = 'joined'";
            $dupStmt = sqlsrv_query($conn, $dupSql, [$session_id, $player_id]);

            if ($dupStmt && sqlsrv_fetch_array($dupStmt, SQLSRV_FETCH_ASSOC)) {
                $error = "You have already joined this session. Leave first if you want to change your slot count.";
            } else {
                $insSql = "INSERT INTO open_play_registrations (session_id, user_id, slots_reserved, guest_names, total_paid, status) 
                           VALUES (?, ?, ?, ?, ?, 'joined')";
                if (sqlsrv_query($conn, $insSql, [$session_id, $player_id, $slots_requested, $guest_names, $total_paid])) {
                    $message = "Successfully reserved " . $slots_requested . " slot(s)!";
                } else {
                    $error = "Failed to join session: " . print_r(sqlsrv_errors(), true);
                }
            }
        }
    }
}

// 2. Handle Leaving an Open Play Session
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['leave_session'])) {
    $session_id = (int)$_POST['session_id'];
    $leaveSql = "UPDATE open_play_registrations SET status = 'left' WHERE session_id = ? AND user_id = ? AND status = 'joined'";
    if (sqlsrv_query($conn, $leaveSql, [$session_id, $player_id])) {
        $message = "You have left the Open Play session.";
    }
}

// 3. Optional Filter by Venue or Date
$filter_venue = trim($_GET['venue'] ?? '');
$filter_date = trim($_GET['session_date'] ?? '');

$sql = "SELECT 
            s.session_id, s.title, s.session_date, s.start_time, s.end_time, 
            s.max_slots, s.fee_per_slot, s.skill_requirement,
            c.court_name, v.venue_name, v.location,
            (s.max_slots - COALESCE(SUM(CASE WHEN r.status = 'joined' THEN r.slots_reserved ELSE 0 END), 0)) AS slots_left,
            STRING_AGG(
                CASE WHEN r.status = 'joined' 
                THEN CONCAT(
                    COALESCE(NULLIF(u.full_name, ''), 'Player'),
                    CASE 
                        WHEN r.slots_reserved > 1 AND NULLIF(r.guest_names, '') IS NOT NULL 
                            THEN CONCAT(' (+', r.slots_reserved - 1, ': ', r.guest_names, ')')
                        WHEN r.slots_reserved > 1 
                            THEN CONCAT(' (+', r.slots_reserved - 1, ')')
                        ELSE '' 
                    END
                )
                END, ', '
            ) AS player_roster,
            MAX(CASE WHEN r.user_id = ? AND r.status = 'joined' THEN 1 ELSE 0 END) AS has_joined
        FROM open_play_sessions s
        JOIN courts c ON s.court_id = c.court_id
        JOIN venues v ON c.venue_id = v.venue_id
        LEFT JOIN open_play_registrations r ON s.session_id = r.session_id
        LEFT JOIN users u ON r.user_id = u.user_id
        WHERE s.session_date >= CAST(GETDATE() AS DATE)";

$params = [$player_id];

if ($filter_venue !== '') {
    $sql .= " AND v.venue_name LIKE ?";
    $params[] = "%" . $filter_venue . "%";
}
if ($filter_date !== '') {
    $sql .= " AND s.session_date = CONVERT(DATE, ?, 23)";
    $params[] = $filter_date;
}

$sql .= " GROUP BY s.session_id, s.title, s.session_date, s.start_time, s.end_time, 
                   s.max_slots, s.fee_per_slot, s.skill_requirement, c.court_name, v.venue_name, v.location
          ORDER BY s.session_date ASC, s.start_time ASC";

$stmt = sqlsrv_query($conn, $sql, $params);
$sessions = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $sessions[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Open Play Sessions - PickleCourt</title>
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
                <a class="nav-link active" href="player_open_play.php">Open Play</a>
                <a class="nav-link" href="player_profile.php">Profile</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <h2 class="fw-bold mb-4">Upcoming Open Play Sessions</h2>

        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <!-- Filter Card -->
        <div class="card p-4 mb-4">
            <form method="GET" action="player_open_play.php" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label fw-semibold">Venue</label>
                    <input type="text" name="venue" class="form-control" placeholder="Venue name..." value="<?= htmlspecialchars($filter_venue) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold">Date</label>
                    <input type="date" name="session_date" class="form-control" value="<?= htmlspecialchars($filter_date) ?>">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-pb w-100">Filter</button>
                    <a href="player_open_play.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>

        <?php if (empty($sessions)): ?>
            <div class="alert alert-info">No upcoming Open Play sessions found.</div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($sessions as $s): ?>
                    <div class="col-12">
                        <div class="card p-4">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                                <div>
                                    <h4 class="fw-bold mb-1">
                                        <?= htmlspecialchars($s['title']) ?>
                                        <span class="badge bg-info text-dark ms-2 fs-6"><?= htmlspecialchars($s['skill_requirement']) ?></span>
                                    </h4>
                                    <p class="text-muted mb-0">
                                        <strong><?= htmlspecialchars($s['venue_name']) ?></strong> — <?= htmlspecialchars($s['court_name']) ?> (<?= htmlspecialchars($s['location']) ?>)
                                    </p>
                                </div>
                                <div class="text-md-end">
                                    <span class="badge bg-success fs-6">₱<?= number_format($s['fee_per_slot'], 2) ?> / slot</span>
                                    <div class="small fw-semibold mt-1"><?= $s['slots_left'] ?> of <?= $s['max_slots'] ?> slots left</div>
                                </div>
                            </div>

                            <p class="mb-2">
                                <strong>Schedule:</strong> <?= $s['session_date']->format('Y-m-d') ?> &bull; 
                                <?= $s['start_time']->format('g:i A') ?> - <?= $s['end_time']->format('g:i A') ?>
                            </p>

                            <div class="bg-light rounded p-3 mb-3">
                                <strong>Registered Players:</strong>
                                <span class="text-muted">
                                    <?= !empty($s['player_roster']) ? htmlspecialchars($s['player_roster']) : 'No players joined yet — be the first!' ?>
                                </span>
                            </div>

                            <?php if ($s['has_joined']): ?>
                                <form method="POST" action="player_open_play.php">
                                    <input type="hidden" name="session_id" value="<?= $s['session_id'] ?>">
                                    <button type="submit" name="leave_session" class="btn btn-outline-danger">Leave Session</button>
                                </form>
                            <?php elseif ($s['slots_left'] > 0): ?>
                                <form method="POST" action="player_open_play.php" class="row g-2 align-items-end">
                                    <input type="hidden" name="session_id" value="<?= $s['session_id'] ?>">
                                    <div class="col-sm-3 col-md-2">
                                        <label class="form-label small fw-semibold">Slots</label>
                                        <input type="number" name="slots_reserved" class="form-control" value="1" min="1" max="<?= $s['slots_left'] ?>" required>
                                    </div>
                                    <div class="col-sm-6 col-md-7">
                                        <label class="form-label small fw-semibold">Guest Names (optional if +1)</label>
                                        <input type="text" name="guest_names" class="form-control" placeholder="e.g., Alex, Sam">
                                    </div>
                                    <div class="col-sm-3">
                                        <button type="submit" name="join_session" class="btn btn-pb w-100">Join Open Play</button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <span class="badge bg-secondary py-2 px-3">Session Full</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
require_once 'auth_check.php';
requireRole('player');
require_once 'db.php';

$player_id = $_SESSION['user_id'];
$message = "";

// Handle cancelling a private court booking
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['cancel_booking'])) {
    $booking_id = (int)$_POST['booking_id'];
    $sql = "UPDATE court_bookings SET status = 'cancelled' WHERE booking_id = ? AND user_id = ?";
    if (sqlsrv_query($conn, $sql, [$booking_id, $player_id])) {
        $message = "Booking #" . $booking_id . " has been cancelled.";
    }
}

// 1. Fetch Upcoming Court Bookings
$upcoming_courts = [];
$ucSql = "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.total_price, b.status,
                 c.court_name, v.venue_name, v.location
          FROM court_bookings b
          JOIN courts c ON b.court_id = c.court_id
          JOIN venues v ON c.venue_id = v.venue_id
          WHERE b.user_id = ? AND b.status = 'confirmed' AND b.booking_date >= CAST(GETDATE() AS DATE)
          ORDER BY b.booking_date ASC, b.start_time ASC";
$ucStmt = sqlsrv_query($conn, $ucSql, [$player_id]);
while ($row = sqlsrv_fetch_array($ucStmt, SQLSRV_FETCH_ASSOC)) {
    $upcoming_courts[] = $row;
}

// 2. Fetch Upcoming Joined Open Play Sessions
$upcoming_open_plays = [];
$opSql = "SELECT r.registration_id, r.slots_reserved, r.guest_names, r.total_paid,
                 s.session_id, s.title, s.session_date, s.start_time, s.end_time,
                 c.court_name, v.venue_name, v.location
          FROM open_play_registrations r
          JOIN open_play_sessions s ON r.session_id = s.session_id
          JOIN courts c ON s.court_id = c.court_id
          JOIN venues v ON c.venue_id = v.venue_id
          WHERE r.user_id = ? AND r.status = 'joined' AND s.session_date >= CAST(GETDATE() AS DATE)
          ORDER BY s.session_date ASC, s.start_time ASC";
$opStmt = sqlsrv_query($conn, $opSql, [$player_id]);
while ($row = sqlsrv_fetch_array($opStmt, SQLSRV_FETCH_ASSOC)) {
    $upcoming_open_plays[] = $row;
}

// 3. Fetch Past Activity & Receipts (Past or Cancelled Court Bookings + Past Open Plays)
$past_activities = [];
$pastSql = "SELECT 'Court Rental' AS activity_type, b.booking_id AS ref_id, v.venue_name, c.court_name,
                   b.booking_date AS activity_date, b.start_time, b.end_time, b.total_price AS amount, b.status
            FROM court_bookings b
            JOIN courts c ON b.court_id = c.court_id
            JOIN venues v ON c.venue_id = v.venue_id
            WHERE b.user_id = ? AND (b.booking_date < CAST(GETDATE() AS DATE) OR b.status = 'cancelled')
            UNION ALL
            SELECT 'Open Play' AS activity_type, r.registration_id AS ref_id, v.venue_name, s.title AS court_name,
                   s.session_date AS activity_date, s.start_time, s.end_time, r.total_paid AS amount, r.status
            FROM open_play_registrations r
            JOIN open_play_sessions s ON r.session_id = s.session_id
            JOIN courts c ON s.court_id = c.court_id
            JOIN venues v ON c.venue_id = v.venue_id
            WHERE r.user_id = ? AND (s.session_date < CAST(GETDATE() AS DATE) OR r.status = 'left')
            ORDER BY activity_date DESC";
$pastStmt = sqlsrv_query($conn, $pastSql, [$player_id, $player_id]);
while ($row = sqlsrv_fetch_array($pastStmt, SQLSRV_FETCH_ASSOC)) {
    $past_activities[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Player Dashboard - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link active" href="player_dashboard.php">Dashboard</a>
                <a class="nav-link" href="player_courts.php">Book a Court</a>
                <a class="nav-link" href="player_open_play.php">Open Play</a>
                <a class="nav-link" href="player_profile.php">Profile</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <h2 class="fw-bold mb-0">Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?>!</h2>
            <div class="d-flex gap-2">
                <a href="player_courts.php" class="btn btn-pb">Book a Court</a>
                <a href="player_open_play.php" class="btn btn-outline-success">Join Open Play</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <!-- SECTION 1: Upcoming Private Court Bookings -->
        <div class="card mb-4">
            <div class="card-header card-header-pb py-3">Upcoming Court Rentals</div>
            <div class="card-body p-0">
                <?php if (empty($upcoming_courts)): ?>
                    <p class="p-4 mb-0 text-muted">No upcoming court rentals. <a href="player_courts.php" class="text-success fw-semibold">Book a court now</a>.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Receipt #</th>
                                    <th>Venue & Court</th>
                                    <th>Date & Time</th>
                                    <th>Total Paid</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcoming_courts as $uc): ?>
                                <tr>
                                    <td class="fw-semibold">#CR-<?= $uc['booking_id'] ?></td>
                                    <td>
                                        <span class="fw-semibold"><?= htmlspecialchars($uc['venue_name']) ?></span> — <?= htmlspecialchars($uc['court_name']) ?><br>
                                        <small class="text-muted"><?= htmlspecialchars($uc['location']) ?></small>
                                    </td>
                                    <td>
                                        <?= $uc['booking_date']->format('Y-m-d') ?><br>
                                        <small class="text-muted"><?= $uc['start_time']->format('g:i A') ?> - <?= $uc['end_time']->format('g:i A') ?></small>
                                    </td>
                                    <td class="fw-semibold">₱<?= number_format($uc['total_price'], 2) ?></td>
                                    <td>
                                        <form method="POST" action="player_dashboard.php">
                                            <input type="hidden" name="booking_id" value="<?= $uc['booking_id'] ?>">
                                            <button type="submit" name="cancel_booking" class="btn btn-sm btn-outline-danger">Cancel</button>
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

        <!-- SECTION 2: Upcoming Joined Open Play Sessions -->
        <div class="card mb-4">
            <div class="card-header card-header-pb py-3">Upcoming Open Play Sessions</div>
            <div class="card-body p-0">
                <?php if (empty($upcoming_open_plays)): ?>
                    <p class="p-4 mb-0 text-muted">You haven't joined any upcoming Open Play sessions. <a href="player_open_play.php" class="text-success fw-semibold">Browse Open Play</a>.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Receipt #</th>
                                    <th>Session & Venue</th>
                                    <th>Date & Time</th>
                                    <th>Slots Reserved</th>
                                    <th>Total Paid</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($upcoming_open_plays as $op): ?>
                                <tr>
                                    <td class="fw-semibold">#OP-<?= $op['registration_id'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($op['title']) ?></strong><br>
                                        <small class="text-muted"><?= htmlspecialchars($op['venue_name']) ?> (<?= htmlspecialchars($op['court_name']) ?>)</small>
                                    </td>
                                    <td>
                                        <?= $op['session_date']->format('Y-m-d') ?><br>
                                        <small class="text-muted"><?= $op['start_time']->format('g:i A') ?> - <?= $op['end_time']->format('g:i A') ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-success"><?= $op['slots_reserved'] ?> slot(s)</span>
                                        <?php if (!empty($op['guest_names'])): ?>
                                            <br><small class="text-muted">Guests: <?= htmlspecialchars($op['guest_names']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="fw-semibold">₱<?= number_format($op['total_paid'], 2) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- SECTION 3: Past Activity & Receipts -->
        <div class="card">
            <div class="card-header card-header-pb py-3">Past Activity & Receipts</div>
            <div class="card-body p-0">
                <?php if (empty($past_activities)): ?>
                    <p class="p-4 mb-0 text-muted">No past activity yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Receipt #</th>
                                    <th>Type</th>
                                    <th>Venue / Session</th>
                                    <th>Date & Time</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($past_activities as $pa): ?>
                                <tr>
                                    <td class="fw-semibold">#<?= ($pa['activity_type'] === 'Court Rental' ? 'CR-' : 'OP-') . $pa['ref_id'] ?></td>
                                    <td><span class="badge bg-info text-dark"><?= htmlspecialchars($pa['activity_type']) ?></span></td>
                                    <td><?= htmlspecialchars($pa['venue_name']) ?> — <?= htmlspecialchars($pa['court_name']) ?></td>
                                    <td><?= $pa['activity_date']->format('Y-m-d') ?> <small class="text-muted">(<?= $pa['start_time']->format('g:i A') ?>)</small></td>
                                    <td>₱<?= number_format($pa['amount'], 2) ?></td>
                                    <td>
                                        <span class="badge <?= in_array($pa['status'], ['confirmed', 'joined']) ? 'bg-success' : 'bg-secondary' ?>">
                                            <?= ucfirst(htmlspecialchars($pa['status'])) ?>
                                        </span>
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
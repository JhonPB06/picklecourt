<?php
require_once 'auth_check.php';
requireRole('player');
require_once 'db.php';

$player_id = $_SESSION['user_id'];
$court_id = (int)($_GET['court_id'] ?? $_POST['court_id'] ?? 0);
$selected_date = $_GET['date'] ?? $_POST['booking_date'] ?? date('Y-m-d');
$message = "";
$error = "";

// 1. Fetch Selected Court + Venue + Image
$cSql = "SELECT c.court_id, c.court_name, c.hourly_rate, c.surface_type, c.court_image,
                v.venue_name, v.location, v.description
         FROM courts c
         JOIN venues v ON c.venue_id = v.venue_id
         WHERE c.court_id = ?";
$cStmt = sqlsrv_query($conn, $cSql, [$court_id]);
$court = ($cStmt) ? sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC) : null;

if (!$court) {
    header("Location: player_courts.php");
    exit();
}

// 2. Handle Booking Submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['confirm_booking'])) {
    $booking_date = $_POST['booking_date'];
    $start_hour = (int)$_POST['start_hour'];
    $start_time = sprintf("%02d:00:00", $start_hour);
    $end_time = sprintf("%02d:00:00", $start_hour + 1);
    $total_price = (float)$court['hourly_rate'];

    // Conflict Check: Prevent double-booking or booking manager-blocked hours
    $chkSql = "SELECT COUNT(*) AS cnt FROM court_bookings
               WHERE court_id = ?
                 AND booking_date = CONVERT(DATE, ?, 23)
                 AND status IN ('confirmed', 'blocked')
                 AND start_time = CONVERT(TIME, ?, 108)";
    $chkStmt = sqlsrv_query($conn, $chkSql, [$court_id, $booking_date, $start_time]);
    $chkRow = ($chkStmt) ? sqlsrv_fetch_array($chkStmt, SQLSRV_FETCH_ASSOC) : ['cnt' => 0];

    if ($chkRow['cnt'] > 0) {
        $error = "Sorry, that time slot was just booked or blocked. Please choose another hour.";
    } else {
        $insSql = "INSERT INTO court_bookings (court_id, user_id, booking_date, start_time, end_time, total_price, status)
                   VALUES (?, ?, CONVERT(DATE, ?, 23), CONVERT(TIME, ?, 108), CONVERT(TIME, ?, 108), ?, 'confirmed')";
        if (sqlsrv_query($conn, $insSql, [$court_id, $player_id, $booking_date, $start_time, $end_time, $total_price])) {
            $message = "Court booked successfully for " . date("M d, Y", strtotime($booking_date)) . " at " . date("g:00 A", strtotime($start_time)) . "!";
        } else {
            $error = "Booking failed: " . print_r(sqlsrv_errors(), true);
        }
    }
}

// 3. Fetch Unavailable Hours (Booked or Blocked) for the Selected Date
$taken_hours = [];
$tSql = "SELECT DATEPART(HOUR, start_time) AS hr
         FROM court_bookings
         WHERE court_id = ?
           AND booking_date = CONVERT(DATE, ?, 23)
           AND status IN ('confirmed', 'blocked')";
$tStmt = sqlsrv_query($conn, $tSql, [$court_id, $selected_date]);
if ($tStmt) {
    while ($row = sqlsrv_fetch_array($tStmt, SQLSRV_FETCH_ASSOC)) {
        $taken_hours[] = (int)$row['hr'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book <?= htmlspecialchars($court['court_name']) ?> - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link" href="player_dashboard.php">Dashboard</a>
                <a class="nav-link active" href="player_courts.php">Browse Courts</a>
                <a class="nav-link" href="player_open_play.php">Open Play</a>
                <a class="nav-link" href="player_profile.php">Profile</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="mb-3">
            <a href="player_courts.php" class="text-decoration-none text-success fw-semibold">&larr; Back to All Courts</a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success">
                <?= htmlspecialchars($message) ?>
                <a href="player_dashboard.php" class="alert-link ms-2">View Receipt on Dashboard &rarr;</a>
            </div>
        <?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="row g-4">
            <!-- Left Column: Court Preview & Details -->
            <div class="col-lg-5">
                <div class="card overflow-hidden">
                    <?php if (!empty($court['court_image']) && $court['court_image'] !== 'default_court.jpg' && file_exists("images/" . $court['court_image'])): ?>
                        <img src="images/<?= htmlspecialchars($court['court_image']) ?>" alt="<?= htmlspecialchars($court['court_name']) ?>" class="w-100" style="max-height: 250px; object-fit: cover;">
                    <?php else: ?>
                        <div class="bg-light text-muted d-flex align-items-center justify-content-center border-bottom" style="height: 200px;">
                            <small>No Court Photo Available</small>
                        </div>
                    <?php endif; ?>

                    <div class="p-4">
                        <span class="badge bg-success mb-2">₱<?= number_format($court['hourly_rate'], 2) ?> / hour</span>
                        <h4 class="fw-bold mb-1"><?= htmlspecialchars($court['court_name']) ?></h4>
                        <p class="text-success fw-semibold mb-1"><?= htmlspecialchars($court['venue_name']) ?></p>
                        <p class="text-muted small mb-3"><?= htmlspecialchars($court['location']) ?> &bull; Surface: <?= htmlspecialchars($court['surface_type']) ?></p>
                        <?php if (!empty($court['description'])): ?>
                            <hr>
                            <p class="small text-muted mb-0"><?= htmlspecialchars($court['description']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Date Picker & Time Slot Selector -->
            <div class="col-lg-7">
                <!-- Step 1: Choose Date -->
                <div class="card p-4 mb-4">
                    <h5 class="fw-bold mb-3">Step 1: Select Date</h5>
                    <form method="GET" action="player_book_court.php" class="row g-2 align-items-end">
                        <input type="hidden" name="court_id" value="<?= $court_id ?>">
                        <div class="col-sm-8">
                            <label class="form-label fw-semibold small mb-1">Reservation Date</label>
                            <input type="date" name="date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($selected_date) ?>" required>
                        </div>
                        <div class="col-sm-4">
                            <button type="submit" class="btn btn-outline-success w-100">Check Slots</button>
                        </div>
                    </form>
                </div>

                <!-- Step 2: Pick an Available Hour -->
                <div class="card p-4">
                    <h5 class="fw-bold mb-1">Step 2: Choose an Available Hour</h5>
                    <p class="text-muted small mb-3">Showing availability for <strong><?= date("F d, Y", strtotime($selected_date)) ?></strong></p>

                    <form method="POST" action="player_book_court.php?court_id=<?= $court_id ?>&date=<?= htmlspecialchars($selected_date) ?>">
                        <input type="hidden" name="court_id" value="<?= $court_id ?>">
                        <input type="hidden" name="booking_date" value="<?= htmlspecialchars($selected_date) ?>">

                        <div class="list-group mb-4">
                            <?php
                            $has_available = false;
                            for ($h = 8; $h <= 21; $h++):
                                $is_taken = in_array($h, $taken_hours);
                                if (!$is_taken) $has_available = true;
                                $label = date("g:00 A", strtotime("$h:00")) . " - " . date("g:00 A", strtotime(($h + 1) . ":00"));
                            ?>
                                <label class="list-group-item d-flex justify-content-between align-items-center <?= $is_taken ? 'bg-light text-muted' : '' ?>">
                                    <div>
                                        <input class="form-check-input me-2" type="radio" name="start_hour" value="<?= $h ?>" <?= $is_taken ? 'disabled' : 'required' ?>>
                                        <span class="<?= $is_taken ? 'text-decoration-line-through' : 'fw-semibold' ?>"><?= $label ?></span>
                                    </div>
                                    <?php if ($is_taken): ?>
                                        <span class="badge bg-secondary">Unavailable</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Available &bull; ₱<?= number_format($court['hourly_rate'], 2) ?></span>
                                    <?php endif; ?>
                                </label>
                            <?php endfor; ?>
                        </div>

                        <?php if ($has_available): ?>
                            <button type="submit" name="confirm_booking" class="btn btn-pb w-100 py-2">Confirm Court Reservation</button>
                        <?php else: ?>
                            <div class="alert alert-warning mb-0">All slots on this date are booked. Please pick another date above.</div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
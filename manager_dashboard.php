<?php
require_once 'auth_check.php';
requireRole('manager');
require_once 'db.php';

$manager_id = $_SESSION['user_id'];
$message = "";

// Handle cancelling a court booking
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['cancel_booking'])) {
    $booking_id = (int)$_POST['booking_id'];
    $sql = "UPDATE court_bookings SET status = 'cancelled' WHERE booking_id = ?";
    if (sqlsrv_query($conn, $sql, [$booking_id])) {
        $message = "Booking #" . $booking_id . " cancelled.";
    }
}

// Fetch all court rentals for this manager's venue
$bookings = [];
$bSql = "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.total_price, b.status,
                c.court_name, u.full_name AS player_name, u.email AS player_email
         FROM court_bookings b
         JOIN courts c ON b.court_id = c.court_id
         JOIN venues v ON c.venue_id = v.venue_id
         JOIN users u ON b.user_id = u.user_id
         WHERE v.manager_id = ? AND b.status != 'blocked'
         ORDER BY b.booking_date DESC, b.start_time ASC";
$bStmt = sqlsrv_query($conn, $bSql, [$manager_id]);
while ($row = sqlsrv_fetch_array($bStmt, SQLSRV_FETCH_ASSOC)) {
    $bookings[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager Dashboard - PickleCourt</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand navbar-dark navbar-pb mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">Pickle<span class="brand-dot">Court</span> <span class="badge bg-success ms-1">Manager</span></a>
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link active" href="manager_dashboard.php">Dashboard</a>
                <a class="nav-link" href="manager_courts.php">Courts & Hours</a>
                <a class="nav-link" href="manager_open_play.php">Open Play</a>
                <a class="nav-link text-warning" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container pb-5">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <h2 class="fw-bold mb-0">Manager Dashboard — <?= htmlspecialchars($_SESSION['full_name']) ?></h2>
            <div class="d-flex gap-2">
                <a href="manager_courts.php" class="btn btn-pb">Manage Courts & Hours</a>
                <a href="manager_open_play.php" class="btn btn-outline-success">Manage Open Play</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header card-header-pb py-3">Court Rental Bookings</div>
            <div class="card-body p-0">
                <?php if (empty($bookings)): ?>
                    <p class="p-4 mb-0 text-muted">No player court rentals yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Booking ID</th>
                                    <th>Court</th>
                                    <th>Player</th>
                                    <th>Date & Time</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as$b): ?>
                                <tr>
                                    <td class="fw-semibold">#<?= $b['booking_id'] ?></td>
                                    <td><?= htmlspecialchars($b['court_name']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($b['player_name']) ?><br>
                                        <small class="text-muted"><?= htmlspecialchars($b['player_email']) ?></small>
                                    </td>
                                    <td>
                                        <?= $b['booking_date']->format('Y-m-d') ?><br>
                                        <small class="text-muted"><?= $b['start_time']->format('g:i A') ?> - <?=$b['end_time']->format('g:i A') ?></small>
                                    </td>
                                    <td class="fw-semibold">₱<?= number_format($b['total_price'], 2) ?></td>
                                    <td>
                                        <span class="badge <?= $b['status'] === 'confirmed' ? 'bg-success' : 'bg-secondary' ?>">
                                            <?= ucfirst($b['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($b['status'] === 'confirmed'): ?>
                                            <form method="POST" action="manager_dashboard.php">
                                                <input type="hidden" name="booking_id" value="<?= $b['booking_id'] ?>">
                                                <button type="submit" name="cancel_booking" class="btn btn-sm btn-outline-danger">Cancel</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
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
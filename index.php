<?php
session_start();
require_once 'db.php';

// Fetch up to 3 featured courts to showcase on the landing page
$featured_courts = [];
$cSql = "SELECT TOP 3 c.court_id, c.court_name, c.hourly_rate, c.surface_type, c.court_image,
                v.venue_name, v.location
         FROM courts c
         JOIN venues v ON c.venue_id = v.venue_id
         ORDER BY c.court_id DESC";
$cStmt = sqlsrv_query($conn, $cSql);
if ($cStmt) {
    while ($row = sqlsrv_fetch_array($cStmt, SQLSRV_FETCH_ASSOC)) {
        $featured_courts[] = $row;
    }
}

// Fetch up to 3 upcoming Open Play sessions
$upcoming_sessions = [];
$sSql = "SELECT TOP 3 s.title, s.session_date, s.start_time, s.end_time, s.fee_per_slot, s.skill_requirement,
                v.venue_name, v.location
         FROM open_play_sessions s
         JOIN courts c ON s.court_id = c.court_id
         JOIN venues v ON c.venue_id = v.venue_id
         WHERE s.session_date >= CAST(GETDATE() AS DATE)
         ORDER BY s.session_date ASC, s.start_time ASC";
$sStmt = sqlsrv_query($conn, $sSql);
if ($sStmt) {
    while ($row = sqlsrv_fetch_array($sStmt, SQLSRV_FETCH_ASSOC)) {
        $upcoming_sessions[] = $row;
    }
}

$is_logged_in = isset($_SESSION['user_id']);
$dashboard_url = ($is_logged_in && $_SESSION['role'] === 'manager') ? 'manager_dashboard.php' : 'player_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PickleCourt — Pickleball Court Rentals & Open Play</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Top Navigation Bar -->
    <nav class="navbar navbar-expand navbar-dark navbar-pb">
        <div class="container">
            <a class="navbar-brand fs-4" href="index.php">Pickle<span class="brand-dot">Court</span></a>
            <div class="navbar-nav ms-auto align-items-center gap-2">
                <a class="nav-link" href="#how-it-works">How It Works</a>
                <a class="nav-link" href="#courts">Courts</a>
                <a class="nav-link" href="#open-play">Open Play</a>
                <?php if ($is_logged_in): ?>
                    <a href="<?= $dashboard_url ?>" class="btn btn-pb btn-sm px-3">My Dashboard</a>
                    <a href="logout.php" class="nav-link text-warning">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline-light btn-sm px-3">Log In</a>
                    <a href="register.php" class="btn btn-pb btn-sm px-3">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="py-5 text-white" style="background: linear-gradient(135deg, #0f2942 0%, #164e63 100%); border-bottom: 5px solid #a3e635;">
        <div class="container py-4">
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <span class="badge bg-success mb-3 px-3 py-2">All-in-One Pickleball Booking Platform</span>
                    <h1 class="display-5 fw-bold mb-3">Book Private Courts & Join Open Play Sessions in Seconds.</h1>
                    <p class="lead text-light opacity-75 mb-4">
                        Discover nearby pickleball venues, check real-time hourly availability, reserve open play slots with friends, or manage your own facility schedules effortlessly.
                    </p>
                    <div class="d-flex flex-wrap gap-3">
                        <?php if ($is_logged_in): ?>
                            <a href="<?= $dashboard_url ?>" class="btn btn-pb btn-lg px-4">Go to Your Dashboard</a>
                        <?php else: ?>
                            <a href="register.php" class="btn btn-pb btn-lg px-4">Get Started — It's Free</a>
                            <a href="login.php" class="btn btn-outline-light btn-lg px-4">Log In</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card text-dark p-4">
                        <h5 class="fw-bold mb-3">Built for Players & Facility Managers</h5>
                        <ul class="list-unstyled mb-0">
                            <li class="mb-3">
                                <strong class="text-success">&#10003; Real-Time Court Reservations</strong><br>
                                <small class="text-muted">View live hourly time slots with automatic conflict prevention.</small>
                            </li>
                            <li class="mb-3">
                                <strong class="text-success">&#10003; Community Open Play</strong><br>
                                <small class="text-muted">Join skill-matched sessions, see the player roster, and bring +1 guests.</small>
                            </li>
                            <li>
                                <strong class="text-success">&#10003; Complete Venue Control</strong><br>
                                <small class="text-muted">Managers can list courts, set hourly rates, upload photos, and block maintenance hours.</small>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- How It Works Section -->
    <section id="how-it-works" class="py-5">
        <div class="container">
            <div class="text-center mb-5">
                <h2 class="fw-bold">How PickleCourt Works</h2>
                <p class="text-muted">Get on the court in three simple steps</p>
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card h-100 p-4 text-center">
                        <div class="fs-2 fw-bold text-success mb-2">1</div>
                        <h5 class="fw-bold">Create an Account</h5>
                        <p class="text-muted small mb-0">Sign up as a <strong>Player</strong> to book courts and join games, or as a <strong>Court Manager</strong> to list your venue.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 p-4 text-center">
                        <div class="fs-2 fw-bold text-success mb-2">2</div>
                        <h5 class="fw-bold">Pick a Court or Session</h5>
                        <p class="text-muted small mb-0">Filter courts by location and surface type, or browse upcoming Open Play sessions filtered by skill level.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 p-4 text-center">
                        <div class="fs-2 fw-bold text-success mb-2">3</div>
                        <h5 class="fw-bold">Play & Track Receipts</h5>
                        <p class="text-muted small mb-0">Confirm your booking instantly and manage all upcoming schedules and digital receipts from your dashboard.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Live Featured Courts Preview -->
    <section id="courts" class="py-5 bg-white border-top border-bottom">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                <div>
                    <h2 class="fw-bold mb-1">Featured Pickleball Courts</h2>
                    <p class="text-muted mb-0">Explore active venues available for private hourly rentals</p>
                </div>
                <a href="login.php" class="btn btn-outline-success">Log In to Book a Court</a>
            </div>

            <?php if (empty($featured_courts)): ?>
                <p class="text-muted">Courts will appear here once managers list their venues.</p>
            <?php else: ?>
                <div class="row g-4">
                    <?php foreach ($featured_courts as $c): ?>
                        <div class="col-md-4">
                            <div class="card h-100 overflow-hidden d-flex flex-column justify-content-between">
                                <div>
                                    <?php if (!empty($c['court_image']) && $c['court_image'] !== 'default_court.jpg'): ?>
                                        <img src="images/<?= htmlspecialchars($c['court_image']) ?>" alt="<?= htmlspecialchars($c['court_name']) ?>" class="w-100" style="height: 180px; object-fit: cover;">
                                    <?php endif; ?>
                                    <div class="p-4">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h5 class="fw-bold mb-0"><?= htmlspecialchars($c['venue_name']) ?></h5>
                                            <span class="badge bg-success">₱<?= number_format($c['hourly_rate'], 2) ?>/hr</span>
                                        </div>
                                        <p class="text-success fw-semibold small mb-1"><?= htmlspecialchars($c['court_name']) ?></p>
                                        <p class="text-muted small mb-0"><?= htmlspecialchars($c['location']) ?> &bull; <?= htmlspecialchars($c['surface_type']) ?></p>
                                    </div>
                                </div>
                                <div class="px-4 pb-4">
                                    <a href="<?= $is_logged_in ? 'player_book_court.php?court_id=' . $c['court_id'] : 'login.php' ?>" class="btn btn-pb w-100">
                                        <?= $is_logged_in ? 'Check Dates & Book' : 'Log In to Reserve' ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Live Upcoming Open Play Preview -->
    <section id="open-play" class="py-5">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                <div>
                    <h2 class="fw-bold mb-1">Upcoming Open Play</h2>
                    <p class="text-muted mb-0">Drop-in games open for individual players and guests</p>
                </div>
                <a href="register.php" class="btn btn-pb">Create Account to Join</a>
            </div>

            <?php if (empty($upcoming_sessions)): ?>
                <div class="card p-4 text-muted">No upcoming Open Play sessions scheduled right now. Check back soon!</div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($upcoming_sessions as $s): ?>
                        <div class="col-md-4">
                            <div class="card h-100 p-4">
                                <span class="badge bg-info text-dark align-self-start mb-2"><?= htmlspecialchars($s['skill_requirement']) ?></span>
                                <h5 class="fw-bold mb-1"><?= htmlspecialchars($s['title']) ?></h5>
                                <p class="text-muted small mb-2"><?= htmlspecialchars($s['venue_name']) ?> (<?= htmlspecialchars($s['location']) ?>)</p>
                                <p class="small mb-3">
                                    <strong><?= $s['session_date']->format('M d, Y') ?></strong> &bull; 
                                    <?= $s['start_time']->format('g:i A') ?> - <?= $s['end_time']->format('g:i A') ?>
                                </p>
                                <div class="mt-auto d-flex justify-content-between align-items-center">
                                    <span class="fw-bold text-success">₱<?= number_format($s['fee_per_slot'], 2) ?> / slot</span>
                                    <a href="<?= $is_logged_in ? 'player_open_play.php' : 'login.php' ?>" class="btn btn-sm btn-outline-success">Join Session</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Footer -->
    <footer class="py-4 text-center text-white" style="background-color: #0f2942;">
        <div class="container">
            <p class="mb-1 fw-semibold">Pickle<span style="color: #a3e635;">Court</span> &mdash; Pickleball Facility & Open Play Booking System</p>
            <small class="text-light opacity-75">&copy; <?= date('Y') ?> PickleCourt. All rights reserved.</small>
        </div>
    </footer>
</body>
</html>
<?php
require_once 'auth_check.php';
requireRole('player');
require_once 'db.php';

$search_location = trim($_GET['location'] ?? '');
$surface_filter = trim($_GET['surface'] ?? '');

// Fetch all available courts with venue details and court_image
$sql = "SELECT c.court_id, c.court_name, c.hourly_rate, c.surface_type, c.court_image,
               v.venue_name, v.location, v.description
        FROM courts c
        JOIN venues v ON c.venue_id = v.venue_id
        WHERE 1=1";
$params = [];

if ($search_location !== '') {
    $sql .= " AND (v.location LIKE ? OR v.venue_name LIKE ?)";
    $params[] = "%$search_location%";
    $params[] = "%$search_location%";
}

if ($surface_filter !== '') {
    $sql .= " AND c.surface_type = ?";
    $params[] = $surface_filter;
}

$sql .= " ORDER BY v.venue_name ASC, c.court_name ASC";
$stmt = sqlsrv_query($conn, $sql, $params);

$courts = [];
if ($stmt) {
    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $courts[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Courts - PickleCourt</title>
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
        <h2 class="fw-bold mb-3">Find a Pickleball Court</h2>

        <!-- Search & Filter Bar -->
        <div class="card p-3 mb-4">
            <form method="GET" action="player_courts.php" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label fw-semibold small mb-1">Location or Venue Name</label>
                    <input type="text" name="location" class="form-control" placeholder="e.g., Tagaytay, Dink City..." value="<?= htmlspecialchars($search_location) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold small mb-1">Surface Type</label>
                    <select name="surface" class="form-select">
                        <option value="">All Surfaces</option>
                        <?php foreach (['Acrylic', 'Cushioned Court', 'Concrete', 'Wood / Gym Floor'] as $surf): ?>
                            <option value="<?= $surf ?>" <?= ($surface_filter === $surf) ? 'selected' : '' ?>><?= $surf ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-pb w-100">Filter Courts</button>
                    <?php if ($search_location !== '' || $surface_filter !== ''): ?>
                        <a href="player_courts.php" class="btn btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Courts Grid -->
        <?php if (empty($courts)): ?>
            <div class="card p-4 text-center text-muted">
                No pickleball courts matched your filter. Try resetting your search.
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($courts as $c): ?>
                    <div class="col-md-4">
                        <div class="card h-100 overflow-hidden d-flex flex-column justify-content-between">
                            <div>
                                <?php if (!empty($c['court_image']) && $c['court_image'] !== 'default_court.jpg' && file_exists("images/" . $c['court_image'])): ?>
                                    <img src="images/<?= htmlspecialchars($c['court_image']) ?>" alt="<?= htmlspecialchars($c['court_name']) ?>" class="w-100" style="height: 185px; object-fit: cover;">
                                <?php else: ?>
                                    <div class="bg-light text-muted d-flex align-items-center justify-content-center border-bottom" style="height: 185px;">
                                        <small>No Court Photo Available</small>
                                    </div>
                                <?php endif; ?>

                                <div class="p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="fw-bold mb-0"><?= htmlspecialchars($c['venue_name']) ?></h5>
                                        <span class="badge bg-success">₱<?= number_format($c['hourly_rate'], 2) ?>/hr</span>
                                    </div>
                                    <p class="text-success fw-semibold small mb-1"><?= htmlspecialchars($c['court_name']) ?></p>
                                    <p class="text-muted small mb-2"><?= htmlspecialchars($c['location']) ?> &bull; <?= htmlspecialchars($c['surface_type']) ?></p>
                                    <?php if (!empty($c['description'])): ?>
                                        <p class="small text-muted mb-0"><?= htmlspecialchars($c['description']) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="px-4 pb-4">
                                <a href="player_book_court.php?court_id=<?= $c['court_id'] ?>" class="btn btn-pb w-100">Check Dates & Book</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
// A signed-in user's role determines which dashboard content they can see.
require_once __DIR__ . '/includes/auth.php';
require_login();

$user = current_user();
$pageTitle = 'My dashboard';

if ($user['role'] === 'librarian') {
    // Summarize the catalogue and request activity for the librarian.
    $counts = db()->query(
        'SELECT
            SUM(status = "pending") AS pending,
            SUM(status = "approved") AS approved,
            SUM(status = "rejected") AS rejected,
            SUM(status = "returned") AS returned
         FROM borrow_requests'
    )->fetch();
    $catalogueCount = (int) db()->query('SELECT COUNT(*) FROM books')->fetchColumn();
    $memberCount = (int) db()->query(
        'SELECT COUNT(*) FROM users WHERE role = "member"'
    )->fetchColumn();
    $recentRequests = db()->query(
        'SELECT br.id, br.status, br.requested_at, br.reviewed_at,
                u.name AS member_name, b.title
         FROM borrow_requests br
         JOIN users u ON u.id = br.user_id
         JOIN books b ON b.id = br.book_id
         ORDER BY COALESCE(br.reviewed_at, br.requested_at) DESC
         LIMIT 5'
    )->fetchAll();
    require __DIR__ . '/includes/header.php';
    ?>
    <main class="page-wrap">
        <div class="page-heading">
            <p class="eyebrow">Librarian workspace</p>
            <h1>Hello, <?= e($user['name']) ?>.</h1>
            <p>Review member requests and keep the catalogue moving.</p>
        </div>
        <div class="stats-grid">
            <div class="stat-card"><span>Waiting for review</span><strong><?= (int) ($counts['pending'] ?? 0) ?></strong></div>
            <div class="stat-card"><span>Approved requests</span><strong><?= (int) ($counts['approved'] ?? 0) ?></strong></div>
            <div class="stat-card"><span>Rejected requests</span><strong><?= (int) ($counts['rejected'] ?? 0) ?></strong></div>
            <div class="stat-card"><span>Returned requests</span><strong><?= (int) ($counts['returned'] ?? 0) ?></strong></div>
        </div>
        <div class="dashboard-navigation" aria-label="Librarian dashboard navigation">
            <a class="dashboard-link" href="librarian/requests.php">
                <span>Review requests</span>
                <strong><?= (int) ($counts['pending'] ?? 0) ?> pending</strong>
            </a>
            <a class="dashboard-link" href="books.php">
                <span>Browse catalogue</span>
                <strong><?= $catalogueCount ?> books</strong>
            </a>
            <div class="dashboard-link dashboard-link-static">
                <span>Registered members</span>
                <strong><?= $memberCount ?> members</strong>
            </div>
        </div>
        <section class="dashboard-section" aria-labelledby="librarian-activity-title">
            <div class="section-heading dashboard-heading">
                <h2 id="librarian-activity-title">Recent activity</h2>
                <a class="text-link" href="librarian/requests.php">View all requests →</a>
            </div>
            <?php if ($recentRequests): ?>
                <div class="activity-list">
                    <?php foreach ($recentRequests as $activity): ?>
                        <?php
                        $activityDate = $activity['reviewed_at'] ?: $activity['requested_at'];
                        $activityLabel = $activity['status'] === 'pending'
                            ? 'requested'
                            : strtolower($activity['status']);
                        ?>
                        <article class="activity-row">
                            <div>
                                <h3><?= e($activity['title']) ?></h3>
                                <p class="muted"><?= e($activity['member_name']) ?> <?= e($activityLabel) ?> this book</p>
                            </div>
                            <div class="activity-meta">
                                <span class="status status-<?= e($activity['status']) ?>"><?= e(ucfirst($activity['status'])) ?></span>
                                <time datetime="<?= e($activityDate) ?>"><?= e(date('M j, Y', strtotime($activityDate))) ?></time>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><p>No request activity yet.</p></div>
            <?php endif; ?>
        </section>
    </main>
    <?php
} else {
    // Members see only their own requests and each request's current status.
    $statement = db()->prepare(
        'SELECT br.id, br.status, br.requested_at, b.title, b.author
         FROM borrow_requests br
         JOIN books b ON b.id = br.book_id
         WHERE br.user_id = ?
         ORDER BY br.requested_at DESC'
    );
    $statement->execute([$user['id']]);
    $requests = $statement->fetchAll();
    $memberCounts = array_fill_keys(['pending', 'approved', 'rejected', 'returned'], 0);
    foreach ($requests as $request) {
        if (isset($memberCounts[$request['status']])) {
            $memberCounts[$request['status']]++;
        }
    }
    $recentRequests = array_slice($requests, 0, 5);
    require __DIR__ . '/includes/header.php';
    ?>
    <main class="page-wrap">
        <div class="page-heading">
            <p class="eyebrow">Your reading corner</p>
            <h1>Hello, <?= e($user['name']) ?>.</h1>
            <p>Here you can follow the progress of your book requests.</p>
        </div>
        <div class="stats-grid member-stats-grid">
            <div class="stat-card"><span>Pending</span><strong><?= $memberCounts['pending'] ?></strong></div>
            <div class="stat-card"><span>Approved</span><strong><?= $memberCounts['approved'] ?></strong></div>
            <div class="stat-card"><span>Rejected</span><strong><?= $memberCounts['rejected'] ?></strong></div>
            <div class="stat-card"><span>Returned</span><strong><?= $memberCounts['returned'] ?></strong></div>
        </div>
        <div class="dashboard-navigation" aria-label="Member dashboard navigation">
            <a class="dashboard-link" href="books.php">
                <span>Browse books</span>
                <strong>Find a new read</strong>
            </a>
            <a class="dashboard-link" href="#your-requests">
                <span>My requests</span>
                <strong><?= count($requests) ?> total</strong>
            </a>
        </div>
        <div class="section-heading dashboard-heading">
            <h2 id="your-requests">Your requests</h2>
            <a class="button button-small" href="books.php">Find a book</a>
        </div>
        <?php if ($recentRequests): ?>
            <div class="request-list">
                <?php foreach ($recentRequests as $request): ?>
                    <article class="request-row">
                        <div>
                            <h3><?= e($request['title']) ?></h3>
                            <p class="muted">by <?= e($request['author']) ?> · Requested <?= e(date('M j, Y', strtotime($request['requested_at']))) ?></p>
                        </div>
                        <span class="status status-<?= e($request['status']) ?>"><?= e(ucfirst($request['status'])) ?></span>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><p>You haven’t requested a book yet.</p><a class="text-link" href="books.php">Explore the catalogue →</a></div>
        <?php endif; ?>
    </main>
    <?php
}
require __DIR__ . '/includes/footer.php';

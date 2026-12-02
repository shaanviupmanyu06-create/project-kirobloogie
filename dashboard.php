<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require_auth();

$search = trim((string) ($_GET['search'] ?? ''));
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($page === false || $page === null || $page < 1) ? 1 : $page;
$postsPerPage = 5;
$offset = ($page - 1) * $postsPerPage;
$userId = (int) $_SESSION['user_id'];
$canManageAllPosts = has_role(['editor', 'admin']);
$searchPattern = $search !== '' ? '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%' : '';

if ($canManageAllPosts && $search !== '') {
    $countStatement = $db->prepare(
        'SELECT COUNT(*) AS total FROM `post`
         WHERE title LIKE ? ESCAPE \'!\' OR content LIKE ? ESCAPE \'!\''
    );
    $countStatement->bind_param('ss', $searchPattern, $searchPattern);
} elseif ($canManageAllPosts) {
    $countStatement = $db->prepare('SELECT COUNT(*) AS total FROM `post`');
} elseif ($search !== '') {
    $countStatement = $db->prepare(
        'SELECT COUNT(*) AS total FROM `post`
         WHERE user_id = ? AND (title LIKE ? ESCAPE \'!\' OR content LIKE ? ESCAPE \'!\')'
    );
    $countStatement->bind_param('iss', $userId, $searchPattern, $searchPattern);
} else {
    $countStatement = $db->prepare('SELECT COUNT(*) AS total FROM `post` WHERE user_id = ?');
    $countStatement->bind_param('i', $userId);
}
$countStatement->execute();
$totalPosts = (int) $countStatement->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int) ceil($totalPosts / $postsPerPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $postsPerPage;

if ($canManageAllPosts && $search !== '') {
    $statement = $db->prepare(
        'SELECT p.id, p.user_id, p.title, p.content, p.is_public, p.created_at, p.updated_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         WHERE p.title LIKE ? ESCAPE \'!\' OR p.content LIKE ? ESCAPE \'!\'
         ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('ssii', $searchPattern, $searchPattern, $postsPerPage, $offset);
} elseif ($canManageAllPosts) {
    $statement = $db->prepare(
        'SELECT p.id, p.user_id, p.title, p.content, p.is_public, p.created_at, p.updated_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('ii', $postsPerPage, $offset);
} elseif ($search !== '') {
    $statement = $db->prepare(
        'SELECT p.id, p.user_id, p.title, p.content, p.is_public, p.created_at, p.updated_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         WHERE p.user_id = ? AND (p.title LIKE ? ESCAPE \'!\' OR p.content LIKE ? ESCAPE \'!\')
         ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('issii', $userId, $searchPattern, $searchPattern, $postsPerPage, $offset);
} else {
    $statement = $db->prepare(
        'SELECT p.id, p.user_id, p.title, p.content, p.is_public, p.created_at, p.updated_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         WHERE p.user_id = ? ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('iii', $userId, $postsPerPage, $offset);
}
$statement->execute();
$posts = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

$paginationQuery = $search !== '' ? ['search' => $search] : [];
$rangeStart = $totalPosts === 0 ? 0 : $offset + 1;
$rangeEnd = min($offset + $postsPerPage, $totalPosts);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9fc">
    <title>Your account | Kirobloogie</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="signin-theme.css?v=<?= (string) filemtime(__DIR__ . '/signin-theme.css') ?>">
</head>
<body class="dashboard-page">
    <header class="dashboard-header">
        <a class="dashboard-brand" href="dashboard.php"><span class="dashboard-brand-mark">K</span> Kirobloogie <span class="dashboard-brand-note">~ SHAUKA</span></a>
        <nav class="dashboard-actions" aria-label="Account navigation">
            <?php if (has_role(['admin'])): ?>
                <a class="dashboard-nav-link" href="manage_users.php">Manage users</a>
            <?php endif; ?>
            <form class="dashboard-logout" method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="dashboard-nav-link" type="submit">Sign out</button>
            </form>
        </nav>
    </header>
    <main class="dashboard-main">
        <section class="dashboard-welcome" aria-labelledby="dashboard-heading">
            <p class="dashboard-eyebrow">YOUR ACCOUNT</p>
            <h1 id="dashboard-heading">Welcome, <?= e((string) $_SESSION['username']) ?>.</h1>
            <p class="dashboard-subtitle">You’re signed in and ready to go.</p>
        </section>

        <section class="dashboard-account-card" aria-label="Account details">
            <span class="dashboard-account-icon" aria-hidden="true"><?= e(strtoupper(substr((string) $_SESSION['username'], 0, 1))) ?></span>
            <div>
                <p class="card-label">Username</p>
                <p class="card-value"><?= e((string) $_SESSION['username']) ?></p>
            </div>
            <div>
                <p class="card-label">Account ID</p>
                <p class="card-value"><?= e((string) $_SESSION['user_id']) ?></p>
            </div>
            <div>
                <p class="card-label">Role</p>
                <p class="card-value"><?= e(ucfirst(current_role())) ?></p>
            </div>
        </section>

        <section class="dashboard-posts-section">
            <div class="section-heading">
                <div>
                    <p class="dashboard-eyebrow">YOUR WRITING</p>
                    <h2><?= $canManageAllPosts ? 'Manage blog posts' : 'Blog posts' ?></h2>
                </div>
                <span class="dashboard-post-count"><?= $rangeStart ?>–<?= $rangeEnd ?> of <?= $totalPosts ?> <?= $totalPosts === 1 ? 'post' : 'posts' ?></span>
            </div>

            <?php if (isset($_GET['saved'])): ?>
                <p class="dashboard-success" role="status">Your post was saved.</p>
            <?php elseif (isset($_GET['deleted'])): ?>
                <p class="dashboard-success" role="status">Your post was deleted.</p>
            <?php endif; ?>

            <form class="dashboard-search-form" method="get" action="dashboard.php" role="search">
                <label class="dashboard-search-field" for="post-search">
                    <span aria-hidden="true">⌕</span>
                    <input id="post-search" name="search" type="search" maxlength="100" value="<?= e($search) ?>" placeholder="Search posts by title or content">
                </label>
                <button class="dashboard-button dashboard-search-button" type="submit">Search</button>
                <?php if ($search !== ''): ?>
                    <a class="dashboard-clear-search" href="dashboard.php">Clear</a>
                <?php endif; ?>
            </form>

            <form class="dashboard-post-form dashboard-compose-form" method="post" action="posts.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="create">
                <label for="new-title">Title</label>
                <input id="new-title" name="title" type="text" maxlength="160" required placeholder="Give your post a title">
                <label for="new-content">Content</label>
                <textarea id="new-content" name="content" rows="5" required placeholder="Write something..."></textarea>
                <label class="dashboard-post-visibility"><input name="is_public" type="checkbox" value="1"> <span>Share this post on the public homepage</span></label>
                <button class="dashboard-button dashboard-publish-button" type="submit">Publish post <span aria-hidden="true">&rarr;</span></button>
            </form>

            <div class="dashboard-post-list">
                <?php if (!$posts): ?>
                    <?php if ($search !== ''): ?>
                        <p class="dashboard-empty-posts">No posts match “<?= e($search) ?>”. Try another search.</p>
                    <?php else: ?>
                        <p class="dashboard-empty-posts">No posts yet. Your first post can start here.</p>
                    <?php endif; ?>
                <?php endif; ?>

                <?php foreach ($posts as $post): ?>
                    <article class="dashboard-post-card">
                        <form class="dashboard-post-form dashboard-edit-form" method="post" action="posts.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="post_id" value="<?= e((string) $post['id']) ?>">
                            <label for="title-<?= e((string) $post['id']) ?>">Title</label>
                            <input id="title-<?= e((string) $post['id']) ?>" name="title" type="text" maxlength="160" required value="<?= e($post['title']) ?>">
                            <label for="content-<?= e((string) $post['id']) ?>">Content</label>
                            <textarea id="content-<?= e((string) $post['id']) ?>" name="content" rows="5" required><?= e($post['content']) ?></textarea>
                            <?php if (has_role(['admin']) || (int) $post['user_id'] === $userId || (bool) $post['is_public']): ?>
                                <label class="dashboard-post-visibility"><input name="is_public" type="checkbox" value="1" <?= (bool) $post['is_public'] ? 'checked' : '' ?>> <span>Share this post on the public homepage</span></label>
                            <?php else: ?>
                                <input type="hidden" name="is_public" value="<?= (bool) $post['is_public'] ? '1' : '0' ?>">
                                <p class="dashboard-post-visibility-note">Only the author or an admin can make this post public.</p>
                            <?php endif; ?>
                            <?php if ($canManageAllPosts): ?>
                                <p class="dashboard-post-date">Author <?= e((string) ($post['author'] ?? '')) ?></p>
                            <?php endif; ?>
                            <p class="dashboard-post-date">Created <?= e(date('M j, Y \a\t g:i a', strtotime($post['created_at']))) ?></p>
                            <div class="dashboard-post-actions">
                                <button class="dashboard-button" type="submit">Save changes</button>
                            </div>
                        </form>
                        <form class="dashboard-delete-form" method="post" action="posts.php" data-confirm="Delete this post? This cannot be undone.">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="post_id" value="<?= e((string) $post['id']) ?>">
                            <button class="dashboard-delete-button" type="submit">Delete post</button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="dashboard-pagination" aria-label="Blog post pages">
                    <?php
                    $previousQuery = $paginationQuery;
                    $previousQuery['page'] = $page - 1;
                    ?>
                    <?php if ($page > 1): ?>
                        <a class="dashboard-page-link" href="dashboard.php?<?= e(http_build_query($previousQuery)) ?>" rel="prev" aria-label="Previous page">&larr; Previous</a>
                    <?php else: ?>
                        <span class="dashboard-page-link is-disabled" aria-disabled="true">&larr; Previous</span>
                    <?php endif; ?>

                    <div class="dashboard-page-numbers">
                        <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                            <?php
                            $pageQuery = $paginationQuery;
                            $pageQuery['page'] = $pageNumber;
                            ?>
                            <?php if ($pageNumber === $page): ?>
                                <span class="dashboard-page-number is-current" aria-current="page"><?= $pageNumber ?></span>
                            <?php else: ?>
                                <a class="dashboard-page-number" href="dashboard.php?<?= e(http_build_query($pageQuery)) ?>"><?= $pageNumber ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>

                    <?php
                    $nextQuery = $paginationQuery;
                    $nextQuery['page'] = $page + 1;
                    ?>
                    <?php if ($page < $totalPages): ?>
                        <a class="dashboard-page-link" href="dashboard.php?<?= e(http_build_query($nextQuery)) ?>" rel="next" aria-label="Next page">Next &rarr;</a>
                    <?php else: ?>
                        <span class="dashboard-page-link is-disabled" aria-disabled="true">Next &rarr;</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </main>
    <footer class="site-security-note" role="note">Posts stay private until you choose to share them. We use safeguards to protect your account; no online service can guarantee perfect security.</footer>
    <script src="dashboard.js" defer></script>
</body>
</html>

<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$isSignedIn = isset($_SESSION['user_id'], $_SESSION['username']);
$searchValue = $_GET['search'] ?? '';
$search = is_string($searchValue) ? trim($searchValue) : '';
if (strlen($search) > 100) {
    $search = substr($search, 0, 100);
}

$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($page === false || $page === null || $page < 1) ? 1 : $page;
$postsPerPage = 5;
$searchPattern = $search !== '' ? '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%' : '';

if ($search !== '') {
    $countStatement = $db->prepare(
        'SELECT COUNT(*) AS total FROM `post`
         WHERE is_public = 1 AND (title LIKE ? ESCAPE \'!\' OR content LIKE ? ESCAPE \'!\')'
    );
    $countStatement->bind_param('ss', $searchPattern, $searchPattern);
} else {
    $countStatement = $db->prepare('SELECT COUNT(*) AS total FROM `post` WHERE is_public = 1');
}
$countStatement->execute();
$totalPosts = (int) $countStatement->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int) ceil($totalPosts / $postsPerPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $postsPerPage;

if ($search !== '') {
    $statement = $db->prepare(
        'SELECT p.id, p.title, p.content, p.created_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         WHERE p.is_public = 1 AND (p.title LIKE ? ESCAPE \'!\' OR p.content LIKE ? ESCAPE \'!\')
         ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('ssii', $searchPattern, $searchPattern, $postsPerPage, $offset);
} else {
    $statement = $db->prepare(
        'SELECT p.id, p.title, p.content, p.created_at, u.username AS author
         FROM `post` p JOIN `user` u ON u.id = p.user_id
         WHERE p.is_public = 1
         ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?'
    );
    $statement->bind_param('ii', $postsPerPage, $offset);
}
$statement->execute();
$publicPosts = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

if ($publicPosts) {
    $publicPostIds = array_map(static function (array $post): int {
        return (int) $post['id'];
    }, $publicPosts);
    $postIdList = implode(',', $publicPostIds);
    $likesStatement = $db->prepare(
        'SELECT post_id, COUNT(*) AS like_count,
                MAX(CASE WHEN user_id = ? THEN 1 ELSE 0 END) AS liked_by_user
         FROM `post_like` WHERE post_id IN (' . $postIdList . ')
         GROUP BY post_id'
    );
    $currentUserId = $isSignedIn ? (int) $_SESSION['user_id'] : 0;
    $likesStatement->bind_param('i', $currentUserId);
    $likesStatement->execute();
    $postLikes = [];
    foreach ($likesStatement->get_result()->fetch_all(MYSQLI_ASSOC) as $postLike) {
        $postLikes[(int) $postLike['post_id']] = [
            'count' => (int) $postLike['like_count'],
            'liked' => (bool) $postLike['liked_by_user'],
        ];
    }
    foreach ($publicPosts as &$publicPost) {
        $postId = (int) $publicPost['id'];
        $publicPost['like_count'] = $postLikes[$postId]['count'] ?? 0;
        $publicPost['liked_by_user'] = $postLikes[$postId]['liked'] ?? false;
    }
    unset($publicPost);
}
$rangeStart = $totalPosts === 0 ? 0 : $offset + 1;
$rangeEnd = min($offset + $postsPerPage, $totalPosts);
$paginationQuery = $search !== '' ? ['search' => $search] : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f9fc">
    <meta name="description" content="A simple, welcoming space to manage your account and share your writing.">
    <title>Kirobloogie | Your space, made simple</title>
    <link rel="stylesheet" href="home-theme.css?v=<?= (string) filemtime(__DIR__ . '/home-theme.css') ?>">
</head>
<body class="home-page">
    <header class="home-header">
        <a class="home-brand" href="index.php" aria-label="Kirobloogie ~ SHAUKA home">
            <span class="home-brand-mark" aria-hidden="true">K</span>
            <span class="home-brand-copy"><strong>Kirobloogie</strong><small>~ SHAUKA</small></span>
        </a>
    </header>

    <main>
        <section class="home-hero" id="about">
            <div class="hero-copy">
                <p class="home-eyebrow"><span aria-hidden="true"></span> STORIES, IDEAS, AND A SPACE TO SHARE</p>
                <h1>Your space.<br><span>Your stories.</span></h1>
                <p class="hero-description">A welcoming blog to discover community posts, share your own writing, and pick up right where you left off.</p>
                <p class="hero-note"><span aria-hidden="true">✦</span> Simple to use. Yours to make your own.</p>
            </div>

            <div class="hero-art" aria-label="A preview of a community blog post">
                <div class="art-orbit orbit-outer"></div>
                <div class="art-orbit orbit-inner"></div>
                <div class="art-sparkle sparkle-one" aria-hidden="true">✦</div>
                <div class="art-sparkle sparkle-two" aria-hidden="true">✧</div>
                <div class="preview-card">
                    <div class="preview-topline">
                        <div class="preview-brand"><span class="preview-mark">K</span><span>your space</span></div>
                        <span class="preview-status"><i></i> Ready when you are</span>
                    </div>
                    <div class="preview-welcome">
                        <p class="preview-label">FROM THE COMMUNITY</p>
                        <h2>Make room<br>for good memories.</h2>
                        <p>A little inspiration from a fellow member.</p>
                    </div>
                    <div class="preview-note">
                        <span class="note-icon" aria-hidden="true">✎</span>
                        <span><b>Small moments, big ideas</b><small>A story shared by a member.</small></span>
                        <span class="note-arrow" aria-hidden="true">&rarr;</span>
                    </div>
                </div>
                <div class="art-caption"><span></span> Your own little corner of the internet</div>
            </div>
        </section>

        <nav class="public-account-actions" aria-label="Account options">
            <?php if ($isSignedIn): ?>
                <a class="home-button" href="dashboard.php">Go to your account <span aria-hidden="true">&rarr;</span></a>
            <?php else: ?>
                <a class="home-button" href="register.php">Create account <span aria-hidden="true">&rarr;</span></a>
                <a class="public-account-signin" href="login.php">Sign in</a>
            <?php endif; ?>
        </nav>

        <section class="public-posts" id="posts">
            <div class="public-posts-heading">
                <div>
                    <p class="home-eyebrow">SHARED BY THE COMMUNITY</p>
                    <h2>Stories worth a moment.</h2>
                    <p>Only posts their authors choose to share are shown here.</p>
                </div>
                <form class="home-feed-search" method="get" action="index.php#posts" role="search">
                    <label for="home-search"><span aria-hidden="true">⌕</span><input id="home-search" name="search" type="search" maxlength="100" value="<?= e($search) ?>" placeholder="Search stories"></label>
                    <button type="submit">Search</button>
                </form>
                <span class="public-post-count"><?= $rangeStart ?>–<?= $rangeEnd ?> of <?= $totalPosts ?> <?= $totalPosts === 1 ? 'post' : 'posts' ?></span>
            </div>

            <?php if ($search !== ''): ?>
                <p class="public-search-summary">Results for “<?= e($search) ?>” <a href="index.php#posts">Clear search</a></p>
            <?php endif; ?>

            <?php if ($publicPosts): ?>
                <div class="public-post-grid">
                    <?php foreach ($publicPosts as $post): ?>
                        <article class="public-post-card" id="post-<?= e((string) $post['id']) ?>">
                            <p class="public-post-meta"><strong class="public-post-author"><?= e((string) $post['author']) ?></strong> <span aria-hidden="true">·</span> <?= e(date('M j, Y', strtotime($post['created_at']))) ?></p>
                            <h3><?= e($post['title']) ?></h3>
                            <p class="public-post-content"><?= nl2br(e($post['content'])) ?></p>
                            <div class="public-post-footer">
                                <span class="public-like-count"><span aria-hidden="true">♥</span> <?= e((string) $post['like_count']) ?> <?= $post['like_count'] === 1 ? 'like' : 'likes' ?></span>
                                <?php if ($isSignedIn): ?>
                                    <form method="post" action="post_likes.php">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="post_id" value="<?= e((string) $post['id']) ?>">
                                        <input type="hidden" name="page" value="<?= e((string) $page) ?>">
                                        <input type="hidden" name="search" value="<?= e($search) ?>">
                                        <button class="public-like-button<?= $post['liked_by_user'] ? ' is-liked' : '' ?>" type="submit" name="action" value="<?= $post['liked_by_user'] ? 'unlike' : 'like' ?>" aria-pressed="<?= $post['liked_by_user'] ? 'true' : 'false' ?>">
                                            <?= $post['liked_by_user'] ? '♥ Liked' : '♡ Like' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <a class="public-like-button" href="login.php">Sign in to like</a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="public-post-empty">
                    <span aria-hidden="true">✦</span>
                    <p><?= $search !== '' ? 'No shared posts match your search. Try another phrase.' : 'No public posts yet. When members choose to share, their stories will appear here.' ?></p>
                </div>
            <?php endif; ?>

            <?php if ($totalPosts > 0): ?>
                <nav class="public-pagination" aria-label="Community post pages">
                    <?php
                    $previousQuery = $paginationQuery;
                    $previousQuery['page'] = $page - 1;
                    ?>
                    <?php if ($page > 1): ?>
                        <a href="index.php?<?= e(http_build_query($previousQuery)) ?>#posts" rel="prev"> &larr; Previous</a>
                    <?php else: ?>
                        <span class="is-disabled" aria-disabled="true">&larr; Previous</span>
                    <?php endif; ?>

                    <span class="public-page-status">Page <?= $page ?> of <?= $totalPages ?></span>

                    <?php
                    $nextQuery = $paginationQuery;
                    $nextQuery['page'] = $page + 1;
                    ?>
                    <?php if ($page < $totalPages): ?>
                        <a href="index.php?<?= e(http_build_query($nextQuery)) ?>#posts" rel="next">Next &rarr;</a>
                    <?php else: ?>
                        <span class="is-disabled" aria-disabled="true">Next &rarr;</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>

        <section class="feature-section" id="features">
            <div class="feature-heading">
                <p class="home-eyebrow">A PLACE TO BEGIN</p>
                <h2>Read a little. Share a little.</h2>
                <p>Discover ideas from the community, or sign up and publish your own.</p>
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <span class="feature-icon icon-account" aria-hidden="true">◎</span>
                    <h3>Thoughtful sharing</h3>
                    <p>Your posts stay private unless you choose to make them visible to everyone.</p>
                </article>
                <article class="feature-card">
                    <span class="feature-icon icon-writing" aria-hidden="true">✎</span>
                    <h3>A home for your writing</h3>
                    <p>Write and manage your posts in your own account, then share the ones you want.</p>
                </article>
                <article class="feature-card">
                    <span class="feature-icon icon-private" aria-hidden="true">✦</span>
                    <h3>Account controls</h3>
                    <p>Sign in and manage your own posts from your personal space.</p>
                </article>
            </div>
        </section>

        <section class="home-invite">
            <div>
                <p class="home-eyebrow">YOUR SPACE IS WAITING</p>
                <h2>Ready when you are.</h2>
                <p>Join the community, or sign in to share your writing.</p>
            </div>
            <?php if ($isSignedIn): ?>
                <a class="home-button home-button-light" href="dashboard.php">Open your account <span aria-hidden="true">&rarr;</span></a>
            <?php else: ?>
                <div class="invite-actions">
                    <a class="home-button home-button-light" href="register.php">Create an account <span aria-hidden="true">&rarr;</span></a>
                    <a class="invite-login" href="login.php">Sign in</a>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="home-footer">
        <p>Posts stay private until you choose to share them. We use safeguards to protect your account; no online service can guarantee perfect security.</p>
        <p class="home-footer-byline">~ SHAUKA</p>
    </footer>
</body>
</html>

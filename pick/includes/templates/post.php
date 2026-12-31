<?php
/**
 * pick.ulmo.kr — 글 상세
 * 변수: $config, $post, $html, $flags, $showDisclosure, $related, $prev, $next, $category, $readingTime
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
$disclosure = $config['disclosure_text'];
?>
<main id="main" class="site-main">
<?php if ($showDisclosure): ?>
  <div class="wrap">
    <aside class="disclosure-bar" role="note" aria-label="쿠팡 파트너스 활동 고지">
      <svg class="disclosure-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path fill="currentColor" d="M11 10.4h2V17h-2zM12 6.6a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4Z"/></svg>
      <p><?= pick_h($disclosure) ?></p>
    </aside>
  </div>
<?php endif; ?>

  <article class="wrap article">
    <header class="article-head">
      <nav class="breadcrumb" aria-label="현재 위치">
        <a href="/pick/">홈</a><span aria-hidden="true">/</span>
        <a href="/pick/category/<?= pick_h(rawurlencode($post['category'])) ?>"><?= pick_h($category['name']) ?></a><span aria-hidden="true">/</span>
        <span class="crumb-current" aria-current="page"><?= pick_h(pick_substr($post['title'], 0, 28)) ?><?= pick_strlen($post['title']) > 28 ? '…' : '' ?></span>
      </nav>

      <div class="article-kicker">
        <span class="cat-chip cat-chip--<?= pick_h(pick_cat_class($post['category'])) ?>"><?= pick_h($category['name']) ?></span>
        <?php if (!empty($post['partner']) || !empty($flags['has_partner'])): ?>
          <span class="partner-tag">쿠팡 파트너스 포함</span>
        <?php endif; ?>
      </div>

      <h1 class="article-title"><?= pick_h($post['title']) ?></h1>
      <?php if ($post['description'] !== ''): ?>
        <p class="article-lead"><?= pick_h($post['description']) ?></p>
      <?php endif; ?>

      <div class="article-meta">
        <span class="avatar" aria-hidden="true"><?= pick_h(pick_substr($config['author'], 0, 1)) ?></span>
        <span class="author"><?= pick_h($config['author']) ?></span>
        <span class="sep" aria-hidden="true">·</span>
        <time datetime="<?= pick_h($post['date']) ?>"><?= pick_h(pick_format_date($post['date'], 'ko')) ?></time>
        <?php if ($post['updated'] !== $post['date']): ?>
          <span class="sep" aria-hidden="true">·</span>
          <span class="updated">수정 <?= pick_h(pick_format_date($post['updated'], 'ko')) ?></span>
        <?php endif; ?>
        <span class="sep" aria-hidden="true">·</span>
        <span>약 <?= (int) $readingTime ?>분</span>
      </div>
    </header>

    <div class="article-body">
      <?= $html ?>
    </div>

    <footer class="article-foot">
      <?php if (!empty($post['tags'])): ?>
        <div class="tag-block">
          <span class="tag-label">태그</span>
          <span class="tag-list">
            <?php foreach ($post['tags'] as $tag): ?>
              <span class="tag">#<?= pick_h($tag) ?></span>
            <?php endforeach; ?>
          </span>
        </div>
      <?php endif; ?>
      <?php if ($showDisclosure): ?>
        <p class="article-disclosure"><?= pick_h($disclosure) ?></p>
      <?php endif; ?>
    </footer>
  </article>

<?php if ($prev !== null || $next !== null): ?>
  <nav class="wrap post-nav" aria-label="이전·다음 글">
    <?php if ($prev !== null): ?>
      <a class="post-nav-item post-nav-item--prev" href="<?= pick_h(pick_post_url($config, $prev)) ?>">
        <span class="post-nav-label">← 이전 글</span>
        <span class="post-nav-title"><?= pick_h($prev['title']) ?></span>
      </a>
    <?php else: ?><span class="post-nav-item is-empty" aria-hidden="true"></span><?php endif; ?>
    <?php if ($next !== null): ?>
      <a class="post-nav-item post-nav-item--next" href="<?= pick_h(pick_post_url($config, $next)) ?>">
        <span class="post-nav-label">다음 글 →</span>
        <span class="post-nav-title"><?= pick_h($next['title']) ?></span>
      </a>
    <?php else: ?><span class="post-nav-item is-empty" aria-hidden="true"></span><?php endif; ?>
  </nav>
<?php endif; ?>

<?php if (!empty($related)): ?>
  <section class="wrap section related" aria-labelledby="related-title">
    <div class="section-head">
      <h2 class="section-title" id="related-title">관련 글</h2>
    </div>
    <div class="post-grid">
      <?php foreach ($related as $rp): ?>
        <?= pick_card_html($config, $rp) ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

  <div class="wrap">
    <p class="back-top"><a href="#top">↑ 맨 위로</a></p>
  </div>
</main>

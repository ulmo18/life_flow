<?php
/**
 * pick.ulmo.kr — 정적 페이지 (/about, /privacy)
 * 변수: $config, $page, $html
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<main id="main" class="site-main">
  <section class="page-head page-head--narrow">
    <div class="wrap">
      <nav class="breadcrumb" aria-label="현재 위치">
        <a href="/pick/">홈</a><span aria-hidden="true">/</span><span aria-current="page"><?= pick_h($page['title']) ?></span>
      </nav>
      <h1 class="page-title"><?= pick_h($page['title']) ?></h1>
      <?php if ($page['description'] !== ''): ?><p class="page-sub"><?= pick_h($page['description']) ?></p><?php endif; ?>
    </div>
  </section>
  <article class="wrap article article--page">
    <div class="article-body">
      <?= $html ?>
    </div>
    <?php if (!empty($config['contact_email'])): ?>
      <p class="page-contact">문의 이메일: <a class="md-link" href="mailto:<?= pick_h($config['contact_email']) ?>"><?= pick_h($config['contact_email']) ?></a></p>
    <?php endif; ?>
  </article>
</main>

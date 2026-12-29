<?php
/**
 * pick.ulmo.kr — 404
 * 변수: $config, $recent (최근 글 배열, 없을 수 있음)
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
?>
<main id="main" class="site-main">
  <section class="wrap error-page">
    <p class="error-code" aria-hidden="true">404</p>
    <h1 class="error-title">찾으시는 페이지가 없습니다</h1>
    <p class="error-desc">주소가 바뀌었거나 삭제된 글일 수 있습니다. 아래에서 검색하거나 최신 글로 이동해 보세요.</p>
    <form class="search-form search-form--compact" role="search" action="/pick/" method="get">
      <label class="sr-only" for="error-search">글 검색</label>
      <svg class="search-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13Zm9 3-4.2-4.2"/></svg>
      <input id="error-search" type="search" name="q" value="" placeholder="제품명·키워드로 검색" maxlength="60" autocomplete="off">
      <button type="submit" class="btn btn-dark">검색</button>
    </form>
    <p><a class="btn btn-outline" href="/pick/">홈으로 돌아가기</a></p>

    <?php if (!empty($recent)): ?>
      <div class="error-recent">
        <h2 class="section-title">최신 글</h2>
        <div class="post-grid">
          <?php foreach ($recent as $p): ?>
            <?= pick_card_html($config, $p) ?>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
</main>

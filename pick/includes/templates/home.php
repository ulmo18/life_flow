<?php
/**
 * pick.ulmo.kr — 홈 · 카테고리 · 검색 결과
 * 변수: $config, $posts, $featured, $category, $query, $page, $totalPages, $totalCount,
 *       $allCount, $categoryCounts, $isFiltered, $sectionTitle, $pageHeading, $pageSub,
 *       $paginationBase, $paginationParams
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
$searchValue = isset($query) ? $query : '';
?>
<main id="main" class="site-main">
<?php if (!$isFiltered): ?>
  <section class="hero">
    <div class="wrap hero-inner">
      <p class="eyebrow">생활·가전 비교 노트</p>
      <h1 class="hero-title">사기 전에, <span class="mark">한 번 더</span> 따져보는<br class="br-wide"> 생활용품·가전 비교</h1>
      <p class="hero-lead">실제 상품평과 써 보고 느낀 점을 바탕으로 가격·스펙·단점까지 정리합니다.</p>
      <form class="search-form" role="search" action="/pick/" method="get">
        <label class="sr-only" for="site-search">글 검색</label>
        <svg class="search-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13Zm9 3-4.2-4.2"/></svg>
        <input id="site-search" type="search" name="q" value="" placeholder="제품명·키워드로 검색 (예: 핫팩, 식기건조대)" maxlength="60" autocomplete="off">
        <button type="submit" class="btn btn-dark">검색</button>
      </form>
    </div>
  </section>
<?php else: ?>
  <section class="page-head">
    <div class="wrap">
      <nav class="breadcrumb" aria-label="현재 위치">
        <a href="/pick/">홈</a><span aria-hidden="true">/</span>
        <?php if ($category !== null && $query === ''): ?>
          <span aria-current="page"><?= pick_h($category['name']) ?></span>
        <?php else: ?>
          <span aria-current="page">검색</span>
        <?php endif; ?>
      </nav>
      <h1 class="page-title"><?= pick_h($pageHeading) ?></h1>
      <?php if ($pageSub !== ''): ?><p class="page-sub"><?= pick_h($pageSub) ?></p><?php endif; ?>
      <form class="search-form search-form--compact" role="search" action="/pick/" method="get">
        <label class="sr-only" for="site-search">글 검색</label>
        <svg class="search-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13Zm9 3-4.2-4.2"/></svg>
        <input id="site-search" type="search" name="q" value="<?= pick_h($searchValue) ?>" placeholder="다른 키워드로 검색" maxlength="60" autocomplete="off">
        <button type="submit" class="btn btn-dark">검색</button>
      </form>
    </div>
  </section>
<?php endif; ?>

  <div class="wrap">
<?php if (!$isFiltered && $featured !== null): ?>
    <section class="featured" aria-labelledby="featured-title">
      <div class="featured-body">
        <p class="eyebrow">이번 주 에디터 픽</p>
        <span class="cat-chip cat-chip--<?= pick_h(pick_cat_class($featured['category'])) ?>"><?= pick_h(pick_category_info($config, $featured['category'])['name']) ?></span>
        <h2 class="featured-title" id="featured-title"><a class="card-link" href="<?= pick_h(pick_post_url($config, $featured)) ?>"><?= pick_h($featured['title']) ?></a></h2>
        <p class="featured-excerpt"><?= pick_h($featured['description'] !== '' ? $featured['description'] : pick_excerpt($featured['body'], 150)) ?></p>
        <div class="featured-meta">
          <time datetime="<?= pick_h($featured['date']) ?>"><?= pick_h(pick_format_date($featured['date'], 'ko')) ?></time>
          <span class="sep" aria-hidden="true">·</span>
          <span><?= (int) pick_reading_time(pick_plain_text($featured['body'])) ?>분 읽기</span>
        </div>
        <a class="btn btn-dark" href="<?= pick_h(pick_post_url($config, $featured)) ?>">리뷰 읽기 <span aria-hidden="true">→</span></a>
      </div>
      <div class="featured-art" aria-hidden="true">
        <span class="fa-kicker">EDITOR'S PICK</span>
        <span class="fa-word">PICK</span>
        <span class="fa-note"><?= pick_h(pick_category_info($config, $featured['category'])['name']) ?></span>
      </div>
    </section>
<?php endif; ?>

<?php if (!$isFiltered): ?>
    <nav class="chips" aria-label="카테고리 둘러보기">
      <a class="chip is-active" href="/pick/" aria-current="page">전체 <span class="chip-count"><?= (int) $allCount ?></span></a>
      <?php foreach ($config['categories'] as $slug => $c): ?>
        <?php $cnt = isset($categoryCounts[$slug]) ? $categoryCounts[$slug] : 0; ?>
        <?php if ($cnt > 0): ?>
          <a class="chip" href="/pick/category/<?= pick_h(rawurlencode($slug)) ?>"><?= pick_h($c['name']) ?> <span class="chip-count"><?= (int) $cnt ?></span></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
<?php endif; ?>

    <section class="section" aria-labelledby="list-title">
      <div class="section-head">
        <h2 class="section-title" id="list-title"><?= pick_h($sectionTitle) ?></h2>
        <span class="section-count"><?= (int) $totalCount ?>편</span>
      </div>

      <?php if (empty($posts) && $featured === null): ?>
        <div class="empty-state">
          <p class="empty-title"><?= $query !== '' ? '검색 결과가 없습니다' : '아직 올라온 글이 없습니다' ?></p>
          <p class="empty-desc"><?= $query !== '' ? '다른 키워드로 검색하거나 전체 글 목록을 둘러보세요.' : '첫 글을 준비하고 있습니다. 조금만 기다려 주세요.' ?></p>
          <div class="empty-actions">
            <a class="btn btn-dark" href="/pick/">전체 글 보기</a>
          </div>
        </div>
      <?php else: ?>
        <div class="post-grid">
          <?php foreach ($posts as $p): ?>
            <?= pick_card_html($config, $p) ?>
          <?php endforeach; ?>
        </div>
        <?= pick_pagination_html($paginationBase, $page, $totalPages, $paginationParams) ?>
      <?php endif; ?>
    </section>

    <section class="site-note" aria-label="운영 안내">
      <div class="site-note-inner">
        <h2>이 블로그는 이렇게 씁니다</h2>
        <div class="site-note-grid">
          <div>
            <h3>실제 후기 중심</h3>
            <p>상품평 수·별점 분포·아쉬운 후기까지 직접 확인하고, 확인한 시점을 함께 적습니다.</p>
          </div>
          <div>
            <h3>단점을 숨기지 않음</h3>
            <p>가격이 싸도 터짐·이염·지속력처럼 구매를 망설이게 하는 부분을 먼저 정리합니다.</p>
          </div>
          <div>
            <h3>제휴 고지 준수</h3>
            <p>쿠팡 파트너스 링크가 있는 글에는 대가성 문구를 본문 최상단에 붙입니다.</p>
          </div>
        </div>
      </div>
    </section>
  </div>
</main>

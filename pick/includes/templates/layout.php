<?php
/**
 * pick.ulmo.kr — 공통 레이아웃(문서 셸 · 헤더 · 푸터)과 재사용 조각
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

function pick_asset($path)
{
    return '/pick/' . ltrim((string) $path, '/pick/');
}

function pick_cat_class($slug)
{
    $s = preg_replace('/[^a-z0-9-]/', '', pick_strtolower((string) $slug));
    return $s === '' ? 'etc' : $s;
}

function pick_card_html($config, $post)
{
    $cat = pick_category_info($config, $post['category']);
    $url = pick_post_url($config, $post);
    $excerpt = $post['description'] !== '' ? $post['description'] : pick_excerpt($post['body'], 110);
    $minutes = pick_reading_time(pick_plain_text($post['body']));

    $html = '<article class="post-card" data-category="' . pick_h(pick_cat_class($post['category'])) . '">';
    $html .= '<div class="card-top"><span class="cat-chip cat-chip--' . pick_h(pick_cat_class($post['category'])) . '">' . pick_h($cat['name']) . '</span></div>';
    $html .= '<h3 class="card-title"><a class="card-link" href="' . pick_h($url) . '">' . pick_h($post['title']) . '</a></h3>';
    $html .= '<p class="card-excerpt">' . pick_h($excerpt) . '</p>';
    $html .= '<div class="card-foot">';
    $html .= '<span class="card-meta"><time datetime="' . pick_h($post['date']) . '">' . pick_h(pick_format_date($post['date'])) . '</time>';
    $html .= '<span class="sep" aria-hidden="true">·</span>' . (int) $minutes . '분 읽기</span>';
    $html .= '<span class="card-arrow" aria-hidden="true">→</span>';
    $html .= '</div>';
    $html .= '</article>';
    return $html;
}

function pick_pagination_html($baseUrl, $page, $totalPages, $params = array())
{
    if ($totalPages <= 1) {
        return '';
    }
    $build = function ($p) use ($baseUrl, $params) {
        $query = $params;
        if ($p > 1) {
            $query['page'] = $p;
        }
        return $baseUrl . (count($query) ? '?' . http_build_query($query) : '');
    };

    $html = '<nav class="pagination" aria-label="페이지 이동">';
    if ($page > 1) {
        $html .= '<a class="page-btn page-btn--nav" href="' . pick_h($build($page - 1)) . '" rel="prev">← 이전</a>';
    } else {
        $html .= '<span class="page-btn page-btn--nav is-disabled" aria-hidden="true">← 이전</span>';
    }

    $html .= '<span class="page-numbers">';
    $window = 2;
    $lastShown = 0;
    for ($p = 1; $p <= $totalPages; $p++) {
        $show = ($p === 1 || $p === $totalPages || abs($p - $page) <= $window);
        if (!$show) {
            continue;
        }
        if ($lastShown > 0 && $p - $lastShown > 1) {
            $html .= '<span class="page-gap" aria-hidden="true">…</span>';
        }
        if ($p === $page) {
            $html .= '<span class="page-btn is-current" aria-current="page">' . $p . '</span>';
        } else {
            $html .= '<a class="page-btn" href="' . pick_h($build($p)) . '">' . $p . '</a>';
        }
        $lastShown = $p;
    }
    $html .= '</span>';

    if ($page < $totalPages) {
        $html .= '<a class="page-btn page-btn--nav" href="' . pick_h($build($page + 1)) . '" rel="next">다음 →</a>';
    } else {
        $html .= '<span class="page-btn page-btn--nav is-disabled" aria-hidden="true">다음 →</span>';
    }
    $html .= '</nav>';
    return $html;
}

function pick_document($config, $meta, $bodyHtml)
{
    $siteName = $config['site_name'];
    $title = isset($meta['title']) && $meta['title'] !== '' ? $meta['title'] : $siteName . ' | ' . $config['site_tagline'];
    $desc = isset($meta['description']) && $meta['description'] !== '' ? $meta['description'] : $config['site_description'];
    $canonical = isset($meta['canonical']) ? $meta['canonical'] : '';
    $robots = isset($meta['robots']) ? $meta['robots'] : '';
    $ogType = isset($meta['og_type']) ? $meta['og_type'] : 'website';
    $ogImage = isset($meta['image']) && $meta['image'] !== ''
        ? pick_absolute_url($config, $meta['image'])
        : pick_absolute_url($config, $config['default_og_image']);
    $active = isset($meta['active']) ? $meta['active'] : '';
    $jsonLd = isset($meta['jsonld']) && is_array($meta['jsonld']) ? $meta['jsonld'] : array();
    $article = isset($meta['article']) && is_array($meta['article']) ? $meta['article'] : null;

    $html = "<!doctype html>\n";
    $html .= '<html lang="ko">' . "\n";
    $html .= "<head>\n";
    $html .= '<meta charset="utf-8">' . "\n";
    $html .= '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    $html .= '<title>' . pick_h($title) . "</title>\n";
    $html .= '<meta name="description" content="' . pick_h($desc) . '">' . "\n";
    if ($robots !== '') {
        $html .= '<meta name="robots" content="' . pick_h($robots) . '">' . "\n";
    }
    if ($canonical !== '') {
        $html .= '<link rel="canonical" href="' . pick_h($canonical) . '">' . "\n";
    }
    $html .= '<meta name="theme-color" content="#faf8f4">' . "\n";
    $html .= '<meta name="author" content="' . pick_h($config['author']) . '">' . "\n";

    if (!empty($config['google_site_verification'])) {
        $html .= '<meta name="google-site-verification" content="' . pick_h($config['google_site_verification']) . '">' . "\n";
    }
    if (!empty($config['naver_site_verification'])) {
        $html .= '<meta name="naver-site-verification" content="' . pick_h($config['naver_site_verification']) . '">' . "\n";
    }

    // Open Graph
    $html .= '<meta property="og:type" content="' . pick_h($ogType) . '">' . "\n";
    $html .= '<meta property="og:site_name" content="' . pick_h($siteName) . '">' . "\n";
    $html .= '<meta property="og:locale" content="ko_KR">' . "\n";
    $html .= '<meta property="og:title" content="' . pick_h($title) . '">' . "\n";
    $html .= '<meta property="og:description" content="' . pick_h($desc) . '">' . "\n";
    if ($canonical !== '') {
        $html .= '<meta property="og:url" content="' . pick_h($canonical) . '">' . "\n";
    }
    if ($ogImage !== '') {
        $html .= '<meta property="og:image" content="' . pick_h($ogImage) . '">' . "\n";
        $html .= '<meta property="og:image:width" content="1200">' . "\n";
        $html .= '<meta property="og:image:height" content="630">' . "\n";
    }
    if ($article !== null) {
        if (!empty($article['published'])) {
            $html .= '<meta property="article:published_time" content="' . pick_h($article['published']) . '">' . "\n";
        }
        if (!empty($article['modified'])) {
            $html .= '<meta property="article:modified_time" content="' . pick_h($article['modified']) . '">' . "\n";
        }
        if (!empty($article['section'])) {
            $html .= '<meta property="article:section" content="' . pick_h($article['section']) . '">' . "\n";
        }
        if (!empty($article['tags']) && is_array($article['tags'])) {
            foreach ($article['tags'] as $tag) {
                $html .= '<meta property="article:tag" content="' . pick_h($tag) . '">' . "\n";
            }
        }
    }

    // Twitter Card
    $html .= '<meta name="twitter:card" content="' . ($ogImage !== '' ? 'summary_large_image' : 'summary') . '">' . "\n";
    $html .= '<meta name="twitter:title" content="' . pick_h($title) . '">' . "\n";
    $html .= '<meta name="twitter:description" content="' . pick_h($desc) . '">' . "\n";
    if ($ogImage !== '') {
        $html .= '<meta name="twitter:image" content="' . pick_h($ogImage) . '">' . "\n";
    }

    $html .= '<link rel="icon" href="' . pick_asset('assets/favicon.svg') . '" type="image/svg+xml">' . "\n";
    $html .= '<link rel="alternate" type="application/rss+xml" title="' . pick_h($siteName) . ' RSS" href="/pick/rss.xml">' . "\n";
    $html .= '<link rel="stylesheet" href="' . pick_asset('assets/style.css') . '?v=1.0.0">' . "\n";

    if (!empty($config['adsense_client'])) {
        $client = $config['adsense_client'];
        $html .= '<meta name="google-adsense-account" content="' . pick_h($client) . '">' . "\n";
        $html .= '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . pick_h($client) . '" crossorigin="anonymous"></script>' . "\n";
    }

    foreach ($jsonLd as $ld) {
        if (!is_array($ld)) {
            continue;
        }
        $json = json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        if ($json !== false) {
            $html .= '<script type="application/ld+json">' . $json . "</script>\n";
        }
    }
    $html .= "</head>\n";

    $html .= '<body id="top">' . "\n";
    $html .= '<a class="skip-link" href="#main">본문으로 건너뛰기</a>' . "\n";

    // ── 헤더 ──
    $html .= '<header class="site-header">' . "\n";
    $html .= '  <div class="wrap header-inner">' . "\n";
    $html .= '    <a class="brand" href="/pick/" aria-label="' . pick_h($siteName) . ' 홈">' . "\n";
    $html .= '      <span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" focusable="false"><path fill="currentColor" d="M20.6 11.1 12.9 3.4A2 2 0 0 0 11.5 2.8H5A2.2 2.2 0 0 0 2.8 5v6.5c0 .5.2 1 .6 1.4l7.7 7.7a2 2 0 0 0 2.8 0l6.7-6.7a2 2 0 0 0 0-2.8Z"/><circle cx="7.6" cy="7.6" r="1.5" fill="#fff"/></svg></span>' . "\n";
    $html .= '      <span class="brand-text"><span class="brand-name">' . pick_h($siteName) . '</span><span class="brand-sub">' . pick_h($config['site_tagline']) . '</span></span>' . "\n";
    $html .= '    </a>' . "\n";
    $html .= '    <nav class="site-nav" aria-label="주요 메뉴">' . "\n";
    $html .= '      <a class="nav-link' . ($active === 'home' ? ' is-active' : '') . '" href="/pick/"' . ($active === 'home' ? ' aria-current="page"' : '') . '>홈</a>' . "\n";
    $html .= '      <details class="nav-menu">' . "\n";
    $html .= '        <summary class="nav-link">카테고리</summary>' . "\n";
    $html .= '        <div class="nav-dropdown">' . "\n";
    foreach ($config['categories'] as $slug => $c) {
        $isCurrent = ($active === 'category:' . $slug);
        $html .= '          <a href="/pick/category/' . pick_h(rawurlencode($slug)) . '"' . ($isCurrent ? ' aria-current="page"' : '') . '>' . pick_h($c['name']) . '</a>' . "\n";
    }
    $html .= "        </div>\n";
    $html .= "      </details>\n";
    $html .= '      <a class="nav-link' . ($active === 'about' ? ' is-active' : '') . '" href="/pick/about"' . ($active === 'about' ? ' aria-current="page"' : '') . '>소개</a>' . "\n";
    $html .= "    </nav>\n";
    $html .= "  </div>\n";
    $html .= "</header>\n";

    $html .= $bodyHtml;

    // ── 푸터 ──
    $year = !empty($config['copyright_year']) ? $config['copyright_year'] : date('Y');
    $html .= '<footer class="site-footer">' . "\n";
    $html .= '  <div class="wrap footer-top">' . "\n";
    $html .= '    <div class="footer-brand">' . "\n";
    $html .= '      <p class="footer-logo">' . pick_h($siteName) . '<span>' . pick_h($config['site_tagline']) . '</span></p>' . "\n";
    $html .= '      <p class="footer-desc">' . pick_h($config['site_description']) . '</p>' . "\n";
    $html .= "    </div>\n";
    $html .= '    <nav class="footer-nav" aria-label="사이트 정보">' . "\n";
    $html .= '      <a href="/pick/">홈</a><a href="/pick/about">사이트 소개</a><a href="/pick/privacy">개인정보처리방침</a><a href="/pick/rss.xml">RSS</a>' . "\n";
    $html .= "    </nav>\n";
    $html .= "  </div>\n";
    $html .= '  <div class="wrap footer-legal">' . "\n";
    $html .= '    <p>이 사이트의 일부 글은 쿠팡 파트너스 활동의 일환으로, 이에 따른 일정액의 수수료를 제공받을 수 있습니다.</p>' . "\n";
    $html .= '    <p>© ' . pick_h($year) . ' ' . pick_h($siteName) . '. 모든 글의 무단 복제·재배포를 금합니다.</p>' . "\n";
    $html .= "  </div>\n";
    $html .= "</footer>\n";

    $html .= "</body>\n</html>\n";
    return $html;
}

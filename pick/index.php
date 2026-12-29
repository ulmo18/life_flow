<?php
/**
 * pick.ulmo.kr — 초경량 PHP 블로그 프론트 컨트롤러
 * ------------------------------------------------------------
 * 모든 요청은 .htaccess 리라이트를 거쳐 이 파일 하나로 들어옵니다.
 *   /                      홈 (최신 글 · featured · 카테고리 칩 · 검색)
 *   /category/{slug}       카테고리 목록
 *   /?q=키워드              검색 결과 (?page=N 페이지 이동)
 *   /post/{slug}           글 상세
 *   /about, /privacy       정적 페이지
 *   /sitemap.xml, /robots.txt, /rss.xml
 * PHP 7.4 ~ 8.x 호환
 */
define('PICK_APP', true);
define('PICK_ROOT', __DIR__);

$config = require PICK_ROOT . '/config.php';
date_default_timezone_set($config['timezone']);
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require PICK_ROOT . '/includes/parser.php';
require PICK_ROOT . '/includes/posts.php';
require_once PICK_ROOT . '/includes/templates/layout.php';

/* ───────────────────────── 공통 함수 ───────────────────────── */

function pick_view($template, $vars = array())
{
    $file = PICK_ROOT . '/includes/templates/' . $template . '.php';
    if (!is_file($file)) {
        return '';
    }
    ob_start();
    extract($vars);
    include $file;
    return ob_get_clean();
}

function pick_html_headers($status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }
}

function pick_output_html($html, $status = 200)
{
    pick_html_headers($status);
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method !== 'HEAD') {
        echo $html;
    }
    exit;
}

function pick_breadcrumb_ld($items)
{
    $list = array();
    $pos = 1;
    foreach ($items as $it) {
        $entry = array('@type' => 'ListItem', 'position' => $pos, 'name' => $it[0]);
        if (!empty($it[1])) {
            $entry['item'] = $it[1];
        }
        $list[] = $entry;
        $pos++;
    }
    return array('@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list);
}

function pick_not_found($config, $published)
{
    $base = rtrim($config['base_url'], '/');
    $meta = array(
        'title' => '페이지를 찾을 수 없습니다 | ' . $config['site_name'],
        'description' => '요청하신 페이지를 찾을 수 없습니다.',
        'canonical' => '',
        'robots' => 'noindex,follow',
        'og_type' => 'website',
        'active' => '',
        'jsonld' => array(),
    );
    $inner = pick_view('404', array(
        'config' => $config,
        'recent' => array_slice($published, 0, 3),
    ));
    pick_output_html(pick_document($config, $meta, $inner), 404);
}

/** 목록 계열(홈·카테고리·검색) 공통 처리 */
function pick_render_listing($config, $published, $category, $query, $page)
{
    $base = rtrim($config['base_url'], '/');
    $perPage = isset($config['per_page']) ? (int) $config['per_page'] : 9;
    if ($perPage < 1) {
        $perPage = 9;
    }
    $isSearch = ($query !== '');
    $isCategory = ($category !== null) && !$isSearch;
    $isFiltered = $isSearch || $isCategory;

    if ($isSearch) {
        $items = pick_filter_posts($published, null, $query);
    } elseif ($isCategory) {
        $items = pick_filter_posts($published, $category['slug'], '');
    } else {
        $items = pick_ordered_for_home($published);
    }

    $total = count($items);
    $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
    if ($page < 1) {
        $page = 1;
    }
    if ($page > $totalPages) {
        pick_not_found($config, $published);
    }

    $slice = array_slice($items, ($page - 1) * $perPage, $perPage);
    $featured = null;
    if (!$isFiltered && $page === 1 && !empty($slice)) {
        $featured = $slice[0];
        $slice = array_slice($slice, 1);
    }

    if ($isSearch) {
        $sectionTitle = '검색 결과';
        $pageHeading = '‘' . $query . '’ 검색 결과';
        $pageSub = '총 ' . $total . '편의 글에서 찾았습니다.';
        $paginationBase = '/';
        $paginationParams = array('q' => $query);
        $title = '‘' . $query . '’ 검색 결과 | ' . $config['site_name'];
        $description = '‘' . $query . '’ 검색 결과 ' . $total . '편';
        $canonical = '';
        $robots = 'noindex,follow';
        $active = 'home';
    } elseif ($isCategory) {
        $sectionTitle = $category['name'] . ' 글';
        $pageHeading = $category['name'];
        $pageSub = $category['description'] !== '' ? $category['description'] : '';
        $paginationBase = '/pick/category/' . rawurlencode($category['slug']);
        $paginationParams = array();
        $title = $category['name'] . ($page > 1 ? ' (' . $page . '페이지)' : '') . ' | ' . $config['site_name'];
        $description = $category['description'] !== '' ? $category['description'] : $config['site_description'];
        $canonical = pick_category_url($config, $category['slug']) . ($page > 1 ? '?page=' . $page : '');
        $robots = $total > 0 ? 'index,follow' : 'noindex,follow';
        $active = 'category:' . $category['slug'];
    } else {
        $sectionTitle = '최신 글';
        $pageHeading = '최신 글';
        $pageSub = '';
        $paginationBase = '/';
        $paginationParams = array();
        $title = $page > 1
            ? '최신 글 (' . $page . '페이지) | ' . $config['site_name']
            : $config['site_name'] . ' | ' . $config['site_tagline'];
        $description = $config['site_description'];
        $canonical = $base . '/' . ($page > 1 ? '?page=' . $page : '');
        $robots = 'index,follow';
        $active = 'home';
    }

    $categoryCounts = pick_category_counts($published);
    $allCount = count($published);

    $inner = pick_view('home', array(
        'config' => $config,
        'posts' => $slice,
        'featured' => $featured,
        'category' => $category,
        'query' => $query,
        'page' => $page,
        'totalPages' => $totalPages,
        'totalCount' => $total,
        'allCount' => $allCount,
        'categoryCounts' => $categoryCounts,
        'isFiltered' => $isFiltered,
        'sectionTitle' => $sectionTitle,
        'pageHeading' => $pageHeading,
        'pageSub' => $pageSub,
        'paginationBase' => $paginationBase,
        'paginationParams' => $paginationParams,
    ));

    $jsonLd = array();
    if ($isCategory) {
        $jsonLd[] = array(
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $category['name'],
            'url' => pick_category_url($config, $category['slug']),
            'description' => $description,
            'inLanguage' => 'ko-KR',
            'isPartOf' => array('@type' => 'WebSite', 'name' => $config['site_name'], 'url' => $base . '/'),
        );
        $jsonLd[] = pick_breadcrumb_ld(array(
            array('홈', $base . '/'),
            array($category['name'], pick_category_url($config, $category['slug'])),
        ));
    } elseif (!$isSearch && $page === 1) {
        $jsonLd[] = array(
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $config['site_name'],
            'alternateName' => $config['site_tagline'],
            'url' => $base . '/',
            'description' => $config['site_description'],
            'inLanguage' => 'ko-KR',
            'potentialAction' => array(
                '@type' => 'SearchAction',
                'target' => array(
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $base . '/?q={search_term_string}',
                ),
                'query-input' => 'required name=search_term_string',
            ),
        );
        $jsonLd[] = array(
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $config['site_name'],
            'url' => $base . '/',
            'logo' => array(
                '@type' => 'ImageObject',
                'url' => pick_absolute_url($config, $config['default_og_image']),
            ),
        );
    }

    $meta = array(
        'title' => $title,
        'description' => $description,
        'canonical' => $canonical,
        'robots' => $robots,
        'og_type' => 'website',
        'active' => $active,
        'jsonld' => $jsonLd,
    );
    pick_output_html(pick_document($config, $meta, $inner), 200);
}

/* ───────────────────────── 요청 파싱 ───────────────────────── */

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    if (!headers_sent()) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo 'Method Not Allowed';
    exit;
}

$requestUri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/';
$published = pick_published_posts();
$rawPath = $requestUri;
$qpos = strpos($rawPath, '?');
if ($qpos !== false) {
    $rawPath = substr($rawPath, 0, $qpos);
}
// '//evil.com/' 처럼 scheme-relative 로 해석되는 요청·이중 슬래시는 즉시 404
if (strpos($rawPath, '//') !== false) {
    pick_not_found($config, $published);
}
$path = parse_url($requestUri, PHP_URL_PATH);
if (!is_string($path) || $path === '') {
    $path = $rawPath;
}
$path = rawurldecode($path);

// 비정상 경로(널 바이트·역슬래시·이중 슬래시·상위 경로)는 즉시 404
if (strpos($path, "\0") !== false || strpos($path, '\\') !== false || strpos($path, '//') !== false) {
    pick_not_found($config, $published);
}
if (preg_match('~(^|/)\.\.(/|$)~', $path)) {
    pick_not_found($config, $published);
}
if ($path !== '/pick' && trim($path, '/pick/') === 0) {
    $path = substr($path, 5);
}

$path = '/' . trim($path, '/');
if (strpos($path, '/index.php') === 0) {
    $rest = substr($path, strlen('/index.php'));
    $path = ($rest === '' || $rest === false) ? '/' : '/' . ltrim($rest, '/');
}

// 검색어 정리
$rawQ = isset($_GET['q']) && is_string($_GET['q']) ? $_GET['q'] : '';
$query = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $rawQ));
$query = pick_substr($query, 0, 60);

// 페이지 번호
$page = 1;
if (isset($_GET['page']) && is_string($_GET['page']) && preg_match('/^\d{1,4}$/', $_GET['page'])) {
    $page = (int) $_GET['page'];
    if ($page < 1) {
        $page = 1;
    }
}

/* ───────────────────────── 라우팅 ───────────────────────── */

// 1) 홈 / 검색
if ($path === '/') {
    pick_render_listing($config, $published, null, $query, $page);
}

// 2) 정적 페이지
if ($path === '/about' || $path === '/privacy') {
    $slug = ltrim($path, '/');
    $pg = pick_get_page($slug);
    if ($pg === null) {
        pick_not_found($config, $published);
    }
    $res = pick_render($pg['body']);
    $inner = pick_view('page', array('config' => $config, 'page' => $pg, 'html' => $res['html']));
    $base = rtrim($config['base_url'], '/');
    $url = $base . '/' . $slug;
    $meta = array(
        'title' => $pg['title'] . ' | ' . $config['site_name'],
        'description' => $pg['description'] !== '' ? $pg['description'] : $config['site_description'],
        'canonical' => $url,
        'robots' => 'index,follow',
        'og_type' => 'website',
        'active' => $slug === 'about' ? 'about' : '',
        'jsonld' => array(
            array(
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => $pg['title'],
                'url' => $url,
                'description' => $pg['description'],
                'inLanguage' => 'ko-KR',
                'dateModified' => pick_iso_datetime($pg['updated'], $config),
                'isPartOf' => array('@type' => 'WebSite', 'name' => $config['site_name'], 'url' => $base . '/'),
            ),
            pick_breadcrumb_ld(array(
                array('홈', $base . '/'),
                array($pg['title'], $url),
            )),
        ),
    );
    pick_output_html(pick_document($config, $meta, $inner), 200);
}

// 3) 피드
if ($path === '/sitemap.xml') {
    $pages = array(pick_get_page('about'), pick_get_page('privacy'));
    $xml = pick_build_sitemap($config, $published, $pages);
    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo $xml;
    exit;
}
if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo pick_build_robots($config);
    exit;
}
if ($path === '/rss.xml' || $path === '/feed') {
    header('Content-Type: application/rss+xml; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    echo pick_build_rss($config, $published);
    exit;
}
if ($path === '/favicon.ico') {
    header('Location: /pick/assets/favicon.svg', true, 301);
    exit;
}

// 4) 카테고리
if (preg_match('~^/category/([^/]+)$~', $path, $m)) {
    $catSlug = $m[1];
    if (!pick_valid_slug($catSlug) || !isset($config['categories'][$catSlug])) {
        pick_not_found($config, $published);
    }
    $category = pick_category_info($config, $catSlug);
    pick_render_listing($config, $published, $category, '', $page);
}

// 5) 글 상세
if (preg_match('~^/post/([^/]+)$~', $path, $m)) {
    $slug = $m[1];
    if (!pick_valid_slug($slug)) {
        pick_not_found($config, $published);
    }
    $post = pick_get_post($slug);
    if ($post === null || !empty($post['draft'])) {
        pick_not_found($config, $published);
    }

    $res = pick_render($post['body']);
    $html = $res['html'];
    $flags = $res['flags'];
    $showDisclosure = !empty($post['partner']) || !empty($flags['has_partner']);
    $category = pick_category_info($config, $post['category']);
    $plain = pick_plain_text($post['body']);
    $readingTime = pick_reading_time($plain);
    $related = pick_related_posts($post, $published, 3);
    list($prev, $next) = pick_post_neighbors($post, $published);

    $inner = pick_view('post', array(
        'config' => $config,
        'post' => $post,
        'html' => $html,
        'flags' => $flags,
        'showDisclosure' => $showDisclosure,
        'related' => $related,
        'prev' => $prev,
        'next' => $next,
        'category' => $category,
        'readingTime' => $readingTime,
    ));

    $base = rtrim($config['base_url'], '/');
    $postUrl = pick_post_url($config, $post);
    $catUrl = pick_category_url($config, $post['category']);
    $desc = $post['description'] !== '' ? $post['description'] : pick_excerpt($post['body'], 150);

    $jsonLd = array();
    $blogPosting = array(
        '@context' => 'https://schema.org',
        '@type' => 'BlogPosting',
        'headline' => $post['title'],
        'description' => $desc,
        'url' => $postUrl,
        'mainEntityOfPage' => array('@type' => 'WebPage', '@id' => $postUrl),
        'datePublished' => pick_iso_datetime($post['date'], $config),
        'dateModified' => pick_iso_datetime($post['updated'], $config),
        'inLanguage' => 'ko-KR',
        'articleSection' => $category['name'],
        'author' => array(
            '@type' => 'Person',
            'name' => $config['author'],
            'url' => !empty($config['author_url']) ? $config['author_url'] : $base . '/about',
        ),
        'publisher' => array(
            '@type' => 'Organization',
            'name' => $config['site_name'],
            'url' => $base . '/',
            'logo' => array(
                '@type' => 'ImageObject',
                'url' => pick_absolute_url($config, $config['default_og_image']),
            ),
        ),
    );
    if (!empty($post['tags'])) {
        $blogPosting['keywords'] = implode(', ', $post['tags']);
    }
    if ($post['image'] !== '') {
        $blogPosting['image'] = array(pick_absolute_url($config, $post['image']));
    } else {
        $blogPosting['image'] = array(pick_absolute_url($config, $config['default_og_image']));
    }
    $jsonLd[] = $blogPosting;

    $jsonLd[] = pick_breadcrumb_ld(array(
        array('홈', $base . '/'),
        array($category['name'], $catUrl),
        array($post['title'], $postUrl),
    ));

    if (!empty($flags['faqs'])) {
        $entities = array();
        foreach ($flags['faqs'] as $fq) {
            if ($fq['q'] === '' || $fq['a'] === '') {
                continue;
            }
            $entities[] = array(
                '@type' => 'Question',
                'name' => $fq['q'],
                'acceptedAnswer' => array('@type' => 'Answer', 'text' => $fq['a']),
            );
        }
        if (!empty($entities)) {
            $jsonLd[] = array(
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => $entities,
            );
        }
    }

    $meta = array(
        'title' => $post['title'] . ' | ' . $config['site_name'],
        'description' => $desc,
        'canonical' => $postUrl,
        'robots' => 'index,follow,max-image-preview:large',
        'og_type' => 'article',
        'image' => $post['image'] !== '' ? $post['image'] : $config['default_og_image'],
        'active' => 'category:' . $post['category'],
        'jsonld' => $jsonLd,
        'article' => array(
            'published' => pick_iso_datetime($post['date'], $config),
            'modified' => pick_iso_datetime($post['updated'], $config),
            'section' => $category['name'],
            'tags' => $post['tags'],
        ),
    );
    pick_output_html(pick_document($config, $meta, $inner), 200);
}

// 6) 그 밖의 경로는 404
pick_not_found($config, $published);

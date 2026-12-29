<?php
/**
 * pick.ulmo.kr — 글 로딩 · 정렬 · 필터 · 관련 글 · sitemap/RSS 생성
 * PHP 7.4 ~ 8.x 호환
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

function pick_posts_dir()
{
    return PICK_ROOT . '/content/posts';
}

function pick_pages_dir()
{
    return PICK_ROOT . '/content/pages';
}

/**
 * 슬러그 검증: 영문 소문자·숫자·하이픈만, 1~80자, 하이픈으로 시작 금지
 * (path traversal, 대문자 파일명, 인코딩 우회 차단)
 */
function pick_valid_slug($slug)
{
    return is_string($slug) && preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug) === 1;
}

function pick_truthy($v)
{
    if (is_bool($v)) {
        return $v;
    }
    if (is_int($v) || is_float($v)) {
        return $v !== 0;
    }
    $s = strtolower(trim((string) $v));
    return in_array($s, array('1', 'true', 'yes', 'on', 'y'), true);
}

function pick_normalize_date($value, $fallbackTs)
{
    $value = trim((string) $value);
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
        $datePart = substr($value, 0, 10);
        $y = (int) substr($datePart, 0, 4);
        $m = (int) substr($datePart, 5, 2);
        $d = (int) substr($datePart, 8, 2);
        if (checkdate($m, $d, $y)) {
            return $datePart;
        }
    }
    return date('Y-m-d', $fallbackTs ? $fallbackTs : time());
}

function pick_format_date($date, $style = 'dot')
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m)) {
        return (string) $date;
    }
    if ($style === 'ko') {
        return $m[1] . '년 ' . (int) $m[2] . '월 ' . (int) $m[3] . '일';
    }
    return $m[1] . '. ' . (int) $m[2] . '. ' . (int) $m[3] . '.';
}

function pick_iso_datetime($date, $config)
{
    try {
        $tz = new DateTimeZone($config['timezone']);
        $dt = new DateTime($date . ' 09:00:00', $tz);
        return $dt->format('c');
    } catch (Exception $e) {
        return $date;
    }
}

function pick_make_post($slug, $meta, $body, $path)
{
    $mtime = @filemtime($path) ? @filemtime($path) : time();
    $date = pick_normalize_date(isset($meta['date']) ? $meta['date'] : '', $mtime);
    $updated = pick_normalize_date(isset($meta['updated']) ? $meta['updated'] : '', $mtime);
    if ($updated < $date) {
        $updated = $date;
    }

    $tags = array();
    if (isset($meta['tags'])) {
        if (is_array($meta['tags'])) {
            $tags = $meta['tags'];
        } elseif (is_string($meta['tags']) && trim($meta['tags']) !== '') {
            $tags = preg_split('/\s*,\s*/', $meta['tags']);
        }
    }
    $cleanTags = array();
    foreach ($tags as $t) {
        $t = trim(strip_tags((string) $t));
        if ($t !== '' && !in_array($t, $cleanTags, true)) {
            $cleanTags[] = $t;
        }
    }
    $tags = array_slice($cleanTags, 0, 20);

    $title = isset($meta['title']) ? trim((string) $meta['title']) : '';
    if ($title === '') {
        $title = $slug;
    }
    $description = isset($meta['description']) ? trim((string) $meta['description']) : '';
    $category = isset($meta['category']) ? trim((string) $meta['category']) : '';
    if ($category === '') {
        $category = 'uncategorized';
    }

    $draft = false;
    if (array_key_exists('draft', $meta)) {
        $draft = pick_truthy($meta['draft']);
    } elseif (array_key_exists('published', $meta)) {
        $draft = !pick_truthy($meta['published']);
    }

    return array(
        'slug'        => $slug,
        'title'       => $title,
        'description' => $description,
        'date'        => $date,
        'updated'     => $updated,
        'category'    => $category,
        'tags'        => $tags,
        'image'       => isset($meta['image']) ? trim((string) $meta['image']) : '',
        'draft'       => $draft,
        'featured'    => pick_truthy(isset($meta['featured']) ? $meta['featured'] : false),
        'partner'     => pick_truthy(isset($meta['partner']) ? $meta['partner'] : false),
        'body'        => $body,
        'path'        => $path,
        'mtime'       => $mtime,
    );
}

function pick_load_all_posts()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = array();
    $dir = pick_posts_dir();
    $dirReal = realpath($dir);
    if ($dirReal === false || !is_dir($dirReal)) {
        return $cache;
    }
    $files = @scandir($dirReal);
    if (!is_array($files)) {
        return $cache;
    }
    foreach ($files as $f) {
        if (substr($f, -3) !== '.md') {
            continue;
        }
        $slug = substr($f, 0, -3);
        if (!pick_valid_slug($slug)) {
            continue;
        }
        $path = $dirReal . DIRECTORY_SEPARATOR . $f;
        $real = realpath($path);
        if ($real === false || strpos($real, $dirReal . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
            continue;
        }
        $raw = @file_get_contents($real);
        if ($raw === false) {
            continue;
        }
        list($meta, $body) = pick_parse_front_matter($raw);
        $cache[$slug] = pick_make_post($slug, $meta, $body, $real);
    }
    return $cache;
}

function pick_get_post($slug)
{
    if (!pick_valid_slug($slug)) {
        return null;
    }
    $all = pick_load_all_posts();
    return isset($all[$slug]) ? $all[$slug] : null;
}

function pick_sort_by_date_desc($a, $b)
{
    $cmp = strcmp($b['date'], $a['date']);
    if ($cmp !== 0) {
        return $cmp;
    }
    $cmp = strcmp($b['updated'], $a['updated']);
    if ($cmp !== 0) {
        return $cmp;
    }
    return strcmp($a['slug'], $b['slug']);
}

function pick_published_posts()
{
    $out = array();
    foreach (pick_load_all_posts() as $p) {
        if (empty($p['draft'])) {
            $out[] = $p;
        }
    }
    usort($out, 'pick_sort_by_date_desc');
    return $out;
}

/** 홈 1페이지 상단 featured 글을 맨 앞으로 (없으면 첫 글) */
function pick_ordered_for_home($published)
{
    $featuredIndex = null;
    foreach ($published as $idx => $p) {
        if (!empty($p['featured'])) {
            $featuredIndex = $idx;
            break;
        }
    }
    if ($featuredIndex !== null && $featuredIndex > 0) {
        $item = $published[$featuredIndex];
        array_splice($published, $featuredIndex, 1);
        array_unshift($published, $item);
    }
    return $published;
}

function pick_category_info($config, $slug)
{
    $slug = (string) $slug;
    if (isset($config['categories'][$slug])) {
        $c = $config['categories'][$slug];
        return array(
            'slug' => $slug,
            'name' => isset($c['name']) ? $c['name'] : $slug,
            'description' => isset($c['description']) ? $c['description'] : '',
        );
    }
    return array(
        'slug' => $slug,
        'name' => $slug === 'uncategorized' ? '기타' : $slug,
        'description' => '',
    );
}

function pick_category_url($config, $slug)
{
    return rtrim($config['base_url'], '/') . '/category/' . rawurlencode($slug);
}

function pick_post_url($config, $post)
{
    $slug = is_array($post) ? $post['slug'] : $post;
    return rtrim($config['base_url'], '/') . '/post/' . rawurlencode($slug);
}

function pick_absolute_url($config, $path)
{
    $path = trim((string) $path);
    if ($path === '') {
        return rtrim($config['base_url'], '/') . '/';
    }
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return rtrim($config['base_url'], '/') . '/' . ltrim($path, '/');
}

/** 카테고리별 공개 글 수 */
function pick_category_counts($published)
{
    $counts = array();
    foreach ($published as $p) {
        if (!isset($counts[$p['category']])) {
            $counts[$p['category']] = 0;
        }
        $counts[$p['category']]++;
    }
    return $counts;
}

/** 검색·카테고리 필터 (둘 다 null/'' 이면 전체 그대로) */
function pick_filter_posts($posts, $category = null, $query = '')
{
    $query = trim((string) $query);
    $out = array();
    foreach ($posts as $p) {
        if ($category !== null && $p['category'] !== $category) {
            continue;
        }
        if ($query !== '') {
            $haystack = $p['title'] . ' ' . $p['description'] . ' ' . implode(' ', $p['tags']) . ' ' . pick_plain_text($p['body']);
            if (pick_strpos_ci($haystack, $query) === false) {
                continue;
            }
        }
        $out[] = $p;
    }
    return $out;
}

function pick_related_posts($post, $published, $limit = 3)
{
    $same = array();
    $other = array();
    foreach ($published as $p) {
        if ($p['slug'] === $post['slug']) {
            continue;
        }
        if ($p['category'] === $post['category']) {
            $same[] = $p;
        } else {
            $other[] = $p;
        }
    }
    $postTags = $post['tags'];
    usort($other, function ($a, $b) use ($postTags) {
        $overlapA = count(array_intersect($a['tags'], $postTags));
        $overlapB = count(array_intersect($b['tags'], $postTags));
        if ($overlapA === $overlapB) {
            return pick_sort_by_date_desc($a, $b);
        }
        return $overlapB - $overlapA;
    });
    return array_slice(array_merge($same, $other), 0, $limit);
}

/** 이전(더 오래된) / 다음(더 최신) 글 */
function pick_post_neighbors($post, $published)
{
    $prev = null;
    $next = null;
    $n = count($published);
    for ($i = 0; $i < $n; $i++) {
        if ($published[$i]['slug'] === $post['slug']) {
            if (isset($published[$i + 1])) {
                $prev = $published[$i + 1]; // 더 오래된 글
            }
            if ($i > 0) {
                $next = $published[$i - 1]; // 더 최신 글
            }
            break;
        }
    }
    return array($prev, $next);
}

/** 정적 페이지 (about, privacy) */
function pick_get_page($slug)
{
    if (!pick_valid_slug($slug)) {
        return null;
    }
    $dir = realpath(pick_pages_dir());
    if ($dir === false) {
        return null;
    }
    $path = realpath($dir . DIRECTORY_SEPARATOR . $slug . '.md');
    if ($path === false || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    list($meta, $body) = pick_parse_front_matter($raw);
    $mtime = @filemtime($path) ? @filemtime($path) : time();
    $title = isset($meta['title']) && trim((string) $meta['title']) !== '' ? trim((string) $meta['title']) : $slug;
    return array(
        'slug' => $slug,
        'title' => $title,
        'description' => isset($meta['description']) ? trim((string) $meta['description']) : '',
        'updated' => pick_normalize_date(isset($meta['updated']) ? $meta['updated'] : (isset($meta['date']) ? $meta['date'] : ''), $mtime),
        'body' => $body,
    );
}

/* ───────────────────────── sitemap / robots / rss ───────────────────────── */

function pick_build_sitemap($config, $published, $pages)
{
    $base = rtrim($config['base_url'], '/');
    $urls = array();
    $today = date('Y-m-d');
    $urls[] = array('loc' => $base . '/', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0');

    $catLatest = array();
    foreach ($published as $p) {
        $urls[] = array(
            'loc' => pick_post_url($config, $p),
            'lastmod' => $p['updated'],
            'changefreq' => 'monthly',
            'priority' => '0.8',
        );
        if (!isset($catLatest[$p['category']]) || $catLatest[$p['category']] < $p['updated']) {
            $catLatest[$p['category']] = $p['updated'];
        }
    }
    foreach ($catLatest as $slug => $lastmod) {
        $urls[] = array(
            'loc' => pick_category_url($config, $slug),
            'lastmod' => $lastmod,
            'changefreq' => 'weekly',
            'priority' => '0.6',
        );
    }
    foreach ($pages as $pg) {
        if (!$pg) {
            continue;
        }
        $urls[] = array(
            'loc' => $base . '/' . $pg['slug'],
            'lastmod' => $pg['updated'],
            'changefreq' => 'yearly',
            'priority' => $pg['slug'] === 'privacy' ? '0.3' : '0.5',
        );
    }

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>' . pick_xml($u['loc']) . "</loc>\n";
        $xml .= '    <lastmod>' . pick_xml($u['lastmod']) . "</lastmod>\n";
        $xml .= '    <changefreq>' . pick_xml($u['changefreq']) . "</changefreq>\n";
        $xml .= '    <priority>' . pick_xml($u['priority']) . "</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>' . "\n";
    return $xml;
}

function pick_build_robots($config)
{
    $base = rtrim($config['base_url'], '/');
    $lines = array(
        'User-agent: *',
        'Allow: /',
        'Disallow: /api/',
        'Disallow: /includes/',
        'Disallow: /content/',
        'Disallow: /*?q=',
        '',
        'Sitemap: ' . $base . '/sitemap.xml',
    );
    return implode("\n", $lines) . "\n";
}

function pick_build_rss($config, $published)
{
    $base = rtrim($config['base_url'], '/');
    $limit = isset($config['rss_items']) ? (int) $config['rss_items'] : 20;
    $items = array_slice($published, 0, $limit);
    $lastBuild = count($published) > 0 ? $published[0]['updated'] . ' 09:00:00' : date('Y-m-d H:i:s');

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
    $xml .= "<channel>\n";
    $xml .= '  <title>' . pick_xml($config['site_name'] . ' — ' . $config['site_tagline']) . "</title>\n";
    $xml .= '  <link>' . pick_xml($base . '/') . "</link>\n";
    $xml .= '  <description>' . pick_xml($config['site_description']) . "</description>\n";
    $xml .= '  <language>ko</language>' . "\n";
    $xml .= '  <lastBuildDate>' . pick_xml(date(DATE_RSS, strtotime($lastBuild))) . "</lastBuildDate>\n";
    $xml .= '  <atom:link href="' . pick_xml($base . '/rss.xml') . '" rel="self" type="application/rss+xml"/>' . "\n";
    foreach ($items as $p) {
        $link = pick_post_url($config, $p);
        $desc = $p['description'] !== '' ? $p['description'] : pick_excerpt($p['body'], 160);
        $pub = date(DATE_RSS, strtotime($p['date'] . ' 09:00:00'));
        $xml .= "  <item>\n";
        $xml .= '    <title>' . pick_xml($p['title']) . "</title>\n";
        $xml .= '    <link>' . pick_xml($link) . "</link>\n";
        $xml .= '    <guid isPermaLink="true">' . pick_xml($link) . "</guid>\n";
        $xml .= '    <pubDate>' . pick_xml($pub) . "</pubDate>\n";
        foreach ($p['tags'] as $tag) {
            $xml .= '    <category>' . pick_xml($tag) . "</category>\n";
        }
        $xml .= '    <description>' . pick_xml($desc) . "</description>\n";
        $xml .= "  </item>\n";
    }
    $xml .= "</channel>\n</rss>\n";
    return $xml;
}

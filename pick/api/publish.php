<?php
/**
 * pick.ulmo.kr — 자동 발행 API (선택형)
 * ------------------------------------------------------------
 * POST /api/publish.php
 *   Authorization: Bearer <config.php 의 api.token 값>
 *   Content-Type: application/json
 *
 * 기본은 비활성입니다. config.php 에서
 *   'api' => array('enabled' => true, 'token' => '32자 이상 임의 문자열')
 * 로 바꾼 뒤에만 동작합니다. 토큰이 비어 있으면 항상 403.
 *
 * 요청 JSON 필드
 *   slug        (필수) 영문 소문자·숫자·하이픈 1~80자     예) "comet-hotpack-review"
 *   title       (필수) 글 제목
 *   content     (필수) 마크다운 본문 (숏코드 [product] [pros] [cons] [faq] [callout] 사용 가능)
 *   description (선택) 메타 설명 — 없으면 본문에서 150자 자동 추출
 *   date        (선택) YYYY-MM-DD — 없으면 오늘
 *   updated     (선택) YYYY-MM-DD — 없으면 오늘
 *   category    (선택) config.php categories 의 키 — 없으면 first category 또는 기존 값 유지
 *   tags        (선택) 문자열 배열 또는 "a, b, c"
 *   image       (선택) 대표 이미지 URL 또는 /assets/... 경로
 *   draft       (선택) true/false — 생략 시 기존 값 유지 (신규는 false)
 *   featured    (선택) true/false
 *   partner     (선택) true/false — 생략 시 쿠팡 링크·[product] 자동 감지
 *
 * 같은 slug 가 있으면 갱신(덮어쓰기)합니다. 파일은 content/posts/{slug}.md 에만 씁니다.
 */
define('PICK_APP', true);
define('PICK_ROOT', dirname(__DIR__));

$config = require PICK_ROOT . '/config.php';
date_default_timezone_set($config['timezone']);

require PICK_ROOT . '/includes/parser.php';
require PICK_ROOT . '/includes/posts.php';

function pick_api_out($status, $payload)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function pick_api_fail($status, $code, $message)
{
    pick_api_out($status, array('ok' => false, 'error' => $code, 'message' => $message));
}

function pick_api_auth_header()
{
    if (isset($_SERVER['HTTP_AUTHORIZATION']) && $_SERVER['HTTP_AUTHORIZATION'] !== '') {
        return $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] !== '') {
        return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (strtolower($k) === 'authorization') {
                    return $v;
                }
            }
        }
    }
    return '';
}

function pick_api_json_string($value)
{
    return json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function pick_api_build_markdown($data)
{
    $lines = array('---');
    $lines[] = 'title: ' . pick_api_json_string($data['title']);
    $lines[] = 'slug: ' . pick_api_json_string($data['slug']);
    $lines[] = 'description: ' . pick_api_json_string($data['description']);
    $lines[] = 'date: ' . pick_api_json_string($data['date']);
    $lines[] = 'updated: ' . pick_api_json_string($data['updated']);
    $lines[] = 'category: ' . pick_api_json_string($data['category']);
    $lines[] = 'tags: ' . json_encode(array_values($data['tags']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $lines[] = 'image: ' . pick_api_json_string($data['image']);
    $lines[] = 'draft: ' . ($data['draft'] ? 'true' : 'false');
    $lines[] = 'featured: ' . ($data['featured'] ? 'true' : 'false');
    $lines[] = 'partner: ' . ($data['partner'] ? 'true' : 'false');
    $lines[] = '---';
    $lines[] = '';
    return implode("\n", $lines) . "\n" . rtrim($data['content']) . "\n";
}

/* ── 1) 메서드 ── */
$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method !== 'POST') {
    if (!headers_sent()) {
        header('Allow: POST');
    }
    pick_api_fail(405, 'method_not_allowed', 'POST 요청만 허용됩니다.');
}

/* ── 2) API 활성화 여부 ── */
$apiEnabled = !empty($config['api']['enabled']);
$apiToken = isset($config['api']['token']) ? (string) $config['api']['token'] : '';
if (!$apiEnabled || trim($apiToken) === '') {
    pick_api_fail(403, 'api_disabled', '발행 API가 비활성화되어 있습니다. config.php 의 api.enabled 와 api.token 을 설정하세요.');
}

/* ── 3) 토큰 인증 ── */
$auth = pick_api_auth_header();
$expected = 'Bearer ' . $apiToken;
if ($auth === '' || !hash_equals($expected, $auth)) {
    if (!headers_sent()) {
        header('WWW-Authenticate: Bearer');
    }
    pick_api_fail(401, 'unauthorized', 'Authorization: Bearer <token> 헤더가 필요합니다.');
}

/* ── 4) 요청 본문 ── */
$raw = file_get_contents('php://input');
if ($raw === false) {
    pick_api_fail(400, 'empty_body', '요청 본문을 읽을 수 없습니다.');
}
if (strlen($raw) > 524288) {
    pick_api_fail(413, 'payload_too_large', '요청 본문이 너무 큽니다 (최대 512KB).');
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    pick_api_fail(400, 'invalid_json', '요청 본문이 올바른 JSON 객체가 아닙니다.');
}

/* ── 5) 필드 검증 ── */
$slug = isset($input['slug']) && is_string($input['slug']) ? trim($input['slug']) : '';
if (!pick_valid_slug($slug)) {
    pick_api_fail(422, 'invalid_slug', 'slug 는 영문 소문자·숫자·하이픈만 사용해 1~80자로 입력하세요. (하이픈으로 시작할 수 없습니다)');
}

$title = isset($input['title']) && is_string($input['title']) ? trim($input['title']) : '';
if ($title === '' || pick_strlen($title) > 200) {
    pick_api_fail(422, 'invalid_title', 'title 은 1~200자의 문자열이어야 합니다.');
}

$content = isset($input['content']) && is_string($input['content']) ? $input['content'] : '';
if (trim($content) === '' || strlen($content) > 524288) {
    pick_api_fail(422, 'invalid_content', 'content 는 비어 있지 않은 문자열이어야 합니다.');
}

$existing = pick_get_post($slug);
$isUpdate = ($existing !== null);

$today = date('Y-m-d');
$date = $today;
if (isset($input['date']) && is_string($input['date']) && trim($input['date']) !== '') {
    $date = trim($input['date']);
} elseif ($isUpdate) {
    $date = $existing['date'];
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    pick_api_fail(422, 'invalid_date', 'date 는 YYYY-MM-DD 형식이어야 합니다.');
}
list($dy, $dm, $dd) = array_map('intval', explode('-', $date));
if (!checkdate($dm, $dd, $dy)) {
    pick_api_fail(422, 'invalid_date', 'date 가 올바른 날짜가 아닙니다.');
}

$updated = $today;
if (isset($input['updated']) && is_string($input['updated']) && trim($input['updated']) !== '') {
    $updated = trim($input['updated']);
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $updated)) {
    pick_api_fail(422, 'invalid_updated', 'updated 는 YYYY-MM-DD 형식이어야 합니다.');
}
list($uy, $um, $ud) = array_map('intval', explode('-', $updated));
if (!checkdate($um, $ud, $uy)) {
    pick_api_fail(422, 'invalid_updated', 'updated 가 올바른 날짜가 아닙니다.');
}

// 카테고리
$categoryKeys = array_keys($config['categories']);
$category = $isUpdate ? $existing['category'] : (isset($categoryKeys[0]) ? $categoryKeys[0] : 'living');
if (array_key_exists('category', $input)) {
    if (!is_string($input['category']) || !isset($config['categories'][$input['category']])) {
        pick_api_fail(422, 'unknown_category', 'category 는 config.php categories 에 정의된 키여야 합니다: ' . implode(', ', $categoryKeys));
    }
    $category = $input['category'];
}

// 설명
$description = $isUpdate ? $existing['description'] : '';
if (array_key_exists('description', $input)) {
    if (!is_string($input['description'])) {
        pick_api_fail(422, 'invalid_description', 'description 은 문자열이어야 합니다.');
    }
    $description = trim(preg_replace('/\s+/u', ' ', $input['description']));
}
if ($description === '') {
    $description = pick_excerpt($content, 150);
}
if (pick_strlen($description) > 320) {
    $description = pick_substr($description, 0, 317) . '…';
}

// 태그
$tags = $isUpdate ? $existing['tags'] : array();
if (array_key_exists('tags', $input)) {
    $rawTags = $input['tags'];
    if (is_string($rawTags)) {
        $rawTags = preg_split('/\s*,\s*/', $rawTags);
    }
    if (!is_array($rawTags)) {
        pick_api_fail(422, 'invalid_tags', 'tags 는 문자열 배열 또는 "a, b" 형식이어야 합니다.');
    }
    $tags = array();
    foreach ($rawTags as $t) {
        if (!is_string($t) && !is_numeric($t)) {
            continue;
        }
        $t = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', strip_tags((string) $t)));
        $t = str_replace(',', ' ', $t);
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        if ($t === '') {
            continue;
        }
        $t = pick_substr($t, 0, 30);
        if (!in_array($t, $tags, true)) {
            $tags[] = $t;
        }
        if (count($tags) >= 20) {
            break;
        }
    }
}

// 이미지
$image = $isUpdate ? $existing['image'] : '';
if (array_key_exists('image', $input)) {
    if (!is_string($input['image'])) {
        pick_api_fail(422, 'invalid_image', 'image 는 URL 또는 /assets/... 경로 문자열이어야 합니다.');
    }
    $imgIn = trim($input['image']);
    if ($imgIn === '') {
        $image = '';
    } else {
        $safeImage = pick_safe_url($imgIn);
        if ($safeImage === '' || substr($safeImage, 0, 1) === '#') {
            pick_api_fail(422, 'invalid_image', 'image 는 http(s) URL 또는 / 로 시작하는 경로여야 합니다.');
        }
        $image = pick_substr($safeImage, 0, 500);
    }
}

// 불리언 필드
$draft = $isUpdate ? (bool) $existing['draft'] : false;
if (array_key_exists('draft', $input)) {
    $draft = pick_truthy($input['draft']);
}
$featured = $isUpdate ? (bool) $existing['featured'] : false;
if (array_key_exists('featured', $input)) {
    $featured = pick_truthy($input['featured']);
}

$autoPartner = (bool) preg_match('~https?://(?:[a-z0-9-]+\.)*coupang\.com\b~i', $content);
$partner = $autoPartner;
if (array_key_exists('partner', $input)) {
    $partner = pick_truthy($input['partner']);
}

/* ── 6) 파일 쓰기 (content/posts/{slug}.md 만) ── */
$postsDir = realpath(pick_posts_dir());
if ($postsDir === false || !is_dir($postsDir)) {
    pick_api_fail(500, 'storage_missing', 'content/posts 디렉터리를 찾을 수 없습니다.');
}
if (!is_writable($postsDir)) {
    pick_api_fail(500, 'storage_not_writable', 'content/posts 디렉터리에 쓰기 권한이 없습니다. (755 또는 775 확인)');
}
$target = $postsDir . DIRECTORY_SEPARATOR . $slug . '.md';
if (strpos($target, $postsDir . DIRECTORY_SEPARATOR) !== 0) {
    pick_api_fail(400, 'invalid_slug', '잘못된 경로입니다.');
}

$data = array(
    'slug' => $slug,
    'title' => $title,
    'description' => $description,
    'date' => $date,
    'updated' => $updated,
    'category' => $category,
    'tags' => $tags,
    'image' => $image,
    'draft' => $draft,
    'featured' => $featured,
    'partner' => $partner,
    'content' => $content,
);
$markdown = pick_api_build_markdown($data);

$tmp = $target . '.tmp-' . bin2hex(random_bytes(6));
$bytes = @file_put_contents($tmp, $markdown, LOCK_EX);
if ($bytes === false || $bytes !== strlen($markdown)) {
    @unlink($tmp);
    pick_api_fail(500, 'write_failed', '글 파일을 쓰지 못했습니다. 디스크 용량·권한을 확인하세요.');
}
@chmod($tmp, 0644);
if (!@rename($tmp, $target)) {
    @unlink($tmp);
    pick_api_fail(500, 'write_failed', '글 파일을 최종 위치로 옮기지 못했습니다.');
}
clearstatcache(true, $target);

pick_api_out($isUpdate ? 200 : 201, array(
    'ok' => true,
    'status' => $isUpdate ? 'updated' : 'created',
    'slug' => $slug,
    'url' => pick_post_url($config, $slug),
    'draft' => $draft,
    'category' => $category,
    'date' => $date,
    'updated_at' => $updated,
    'file' => 'content/posts/' . $slug . '.md',
));

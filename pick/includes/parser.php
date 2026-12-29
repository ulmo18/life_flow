<?php
/**
 * pick.ulmo.kr — 프론트매터 파서 · 안전한 마크다운 렌더러 · 숏코드 파서
 * ------------------------------------------------------------
 * PHP 7.4 ~ 8.x 호환 (PHP 8 전용 문법/함수 사용 안 함)
 * 보안 원칙:
 *   - 원문 HTML은 전부 이스케이프한다 (raw HTML 통과 없음).
 *   - 링크 URL은 http/https/mailto/사이트 내부 경로만 허용한다 (javascript: 등 차단).
 *   - 쿠팡 링크에는 자동으로 rel="sponsored nofollow noopener noreferrer" target="_blank" 부여.
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

/* ───────────────────────── 기본 헬퍼 ───────────────────────── */

function pick_h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pick_xml($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

function pick_normalize_newlines($text)
{
    $text = (string) $text;
    if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
        $text = substr($text, 3);
    }
    return str_replace(array("\r\n", "\r"), "\n", $text);
}

function pick_strlen($s)
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function pick_substr($s, $start, $length = null)
{
    if (function_exists('mb_substr')) {
        return $length === null ? mb_substr($s, $start, null, 'UTF-8') : mb_substr($s, $start, $length, 'UTF-8');
    }
    return $length === null ? substr($s, $start) : substr($s, $start, $length);
}

function pick_strtolower($s)
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

function pick_strpos_ci($haystack, $needle)
{
    if ($needle === '') {
        return 0;
    }
    if (function_exists('mb_stripos')) {
        return mb_stripos($haystack, $needle, 0, 'UTF-8');
    }
    return stripos($haystack, $needle);
}

/* ───────────────────────── 프론트매터 ───────────────────────── */

function pick_parse_front_matter($raw)
{
    $raw = pick_normalize_newlines($raw);
    $meta = array();
    $body = $raw;

    if (preg_match('/^---[ \t]*\n(.*?)\n(?:---|\.\.\.)[ \t]*(?:\n|$)/s', $raw, $m)) {
        $block = $m[1];
        $body = substr($raw, strlen($m[0]));
        $trim = trim($block);
        if ($trim !== '' && substr($trim, 0, 1) === '{') {
            $json = json_decode($trim, true);
            if (is_array($json)) {
                $meta = $json;
            }
        } else {
            $meta = pick_parse_yaml_lite($block);
        }
    }
    return array($meta, ltrim($body, "\n"));
}

/**
 * YAML-lite 파서: key: value / "따옴표" / [인라인, 배열] / - 블록 리스트 / true·false
 */
function pick_parse_yaml_lite($block)
{
    $out = array();
    $lines = explode("\n", $block);
    $pendingKey = null;

    foreach ($lines as $line) {
        if (trim($line) === '' || preg_match('/^\s*#/', $line)) {
            continue;
        }
        // "  - item" 형태의 리스트 항목
        if (preg_match('/^\s+-\s*(.*)$/', $line, $m) && $pendingKey !== null) {
            if (!is_array($out[$pendingKey])) {
                $out[$pendingKey] = array();
            }
            $item = trim($m[1]);
            if ($item !== '') {
                $out[$pendingKey][] = pick_yaml_scalar($item);
            }
            continue;
        }
        // 들여쓰기 없는 "- item" (key 바로 아래)도 허용
        if (preg_match('/^-\s+(.*)$/', $line, $m) && $pendingKey !== null && is_array($out[$pendingKey])) {
            $item = trim($m[1]);
            if ($item !== '') {
                $out[$pendingKey][] = pick_yaml_scalar($item);
            }
            continue;
        }
        if (preg_match('/^([A-Za-z0-9_-]+)\s*:\s*(.*)$/', $line, $m)) {
            $key = $m[1];
            $val = trim($m[2]);
            $pendingKey = null;
            if ($val === '') {
                $out[$key] = array(); // 리스트 또는 빈 값 → 아래에서 빈 문자열로 정리
                $pendingKey = $key;
            } else {
                $out[$key] = pick_yaml_scalar($val);
            }
        }
    }

    // 리스트 항목이 하나도 붙지 않은 빈 키는 빈 문자열로
    foreach ($out as $k => $v) {
        if (is_array($v) && count($v) === 0) {
            $out[$k] = '';
        }
    }
    if ($pendingKey !== null && is_array($out[$pendingKey]) && count($out[$pendingKey]) === 0) {
        $out[$pendingKey] = '';
    }
    return $out;
}

function pick_yaml_scalar($val)
{
    $val = trim((string) $val);
    if ($val === '') {
        return '';
    }
    $first = substr($val, 0, 1);
    $last = substr($val, -1);

    if ($first === '[' && $last === ']') {
        $json = json_decode($val, true);
        if (is_array($json)) {
            return $json;
        }
        return pick_parse_inline_list(substr($val, 1, -1));
    }
    if ($first === '"' && $last === '"' && strlen($val) >= 2) {
        $decoded = json_decode($val, true);
        if (is_string($decoded)) {
            return $decoded;
        }
        return substr($val, 1, -1);
    }
    if ($first === "'" && $last === "'" && strlen($val) >= 2) {
        return str_replace("''", "'", substr($val, 1, -1));
    }
    $low = strtolower($val);
    if ($low === 'true' || $low === 'yes' || $low === 'on') {
        return true;
    }
    if ($low === 'false' || $low === 'no' || $low === 'off') {
        return false;
    }
    if ($low === 'null' || $val === '~') {
        return null;
    }
    if (preg_match('/^-?\d+$/', $val)) {
        return (int) $val;
    }
    return $val;
}

function pick_parse_inline_list($inner)
{
    $items = array();
    $buf = '';
    $quote = null;
    $len = strlen($inner);
    for ($i = 0; $i < $len; $i++) {
        $ch = $inner[$i];
        if ($quote !== null) {
            $buf .= $ch;
            if ($ch === $quote) {
                $quote = null;
            }
            continue;
        }
        if ($ch === '"' || $ch === "'") {
            $quote = $ch;
            $buf .= $ch;
            continue;
        }
        if ($ch === ',') {
            $items[] = trim($buf);
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    if (trim($buf) !== '') {
        $items[] = trim($buf);
    }
    $out = array();
    foreach ($items as $it) {
        if ($it !== '') {
            $out[] = pick_yaml_scalar($it);
        }
    }
    return $out;
}

/* ───────────────────────── URL 안전 검사 ───────────────────────── */

function pick_is_coupang_host($host)
{
    $host = strtolower(trim((string) $host));
    if ($host === 'coupang.com') {
        return true;
    }
    return substr($host, -12) === '.coupang.com';
}

function pick_is_placeholder_url($url)
{
    $url = trim((string) $url);
    if ($url === '' || $url === '#') {
        return true;
    }
    return strpos($url, '#coupang-link-placeholder') === 0 || strpos($url, 'coupang-link-placeholder') === 0;
}

/**
 * 허용: http:// https:// mailto: , 사이트 내부 절대경로(/...), 페이지 내 앵커(#...)
 * 반환: 안전한 원본 URL 문자열 (출력 시 pick_h 로 이스케이프), 위험하면 ''
 */
function pick_safe_url($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    $decoded = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    if (preg_match('/[\x00-\x1F\x7F\s]/', $decoded)) {
        return '';
    }
    // 사이트 내부 경로 (//evil.com 같은 프로토콜 상대 주소는 거부)
    if (substr($decoded, 0, 1) === '/' && substr($decoded, 0, 2) !== '//') {
        return $decoded;
    }
    if (substr($decoded, 0, 1) === '#') {
        return $decoded;
    }
    if (preg_match('~^mailto:[^\s<>"\']+$~i', $decoded)) {
        return $decoded;
    }
    $parts = parse_url($decoded);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '';
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return '';
    }
    if (preg_match('~^https?://[^/]*@~i', $decoded)) {
        return ''; // user@host 형태의 주소 위장 차단
    }
    return $decoded;
}

/* ───────────────────────── 텍스트 유틸 ───────────────────────── */

function pick_plain_text($md)
{
    $md = pick_normalize_newlines($md);
    $md = preg_replace('~\[/?[a-zA-Z][^\]]*\]~', ' ', $md);
    $md = preg_replace('~!\[[^\]]*\]\([^)]*\)~', ' ', $md);
    $md = preg_replace('~\[([^\]]+)\]\([^)]*\)~', '$1', $md);
    $md = preg_replace('~`([^`]*)`~', '$1', $md);
    $md = preg_replace('{[*_#|>~`]}', ' ', $md);
    $md = html_entity_decode($md, ENT_QUOTES, 'UTF-8');
    $md = preg_replace('/\s+/u', ' ', $md);
    return trim($md);
}

function pick_excerpt($text, $length = 140)
{
    $plain = pick_plain_text($text);
    if (pick_strlen($plain) <= $length) {
        return $plain;
    }
    return rtrim(pick_substr($plain, 0, $length)) . '…';
}

function pick_reading_time($plainText)
{
    $chars = pick_strlen(trim($plainText));
    $minutes = (int) ceil($chars / 500);
    return $minutes < 1 ? 1 : $minutes;
}

/* ───────────────────────── 마크다운 + 숏코드 렌더러 ───────────────────────── */

/**
 * @param string $raw 마크다운 원문
 * @return array ['html' => string, 'flags' => array]
 *   flags: has_partner(bool), has_product(bool), faqs(array of ['q'=>string,'a'=>string])
 */
function pick_render($raw)
{
    $text = pick_normalize_newlines($raw);
    $flags = array('has_partner' => false, 'has_product' => false, 'faqs' => array());
    $blocks = array();
    $prefix = '@@PICKSC';
    if (strpos($text, $prefix) !== false) {
        $prefix = '@@PICK' . substr(md5(uniqid('', true)), 0, 6) . 'SC';
    }

    // 1) 장점 + 단점이 붙어 있으면 2단 박스로 묶는다
    $text = preg_replace_callback(
        '~\[pros\](.*?)\[/pros\]\s*\[cons\](.*?)\[/cons\]~is',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $pros = pick_render_inner($m[1], $flags);
            $cons = pick_render_inner($m[2], $flags);
            $html = '<div class="pros-cons">'
                . '<section class="box pros-box" aria-label="장점"><h3 class="box-title"><span class="box-icon" aria-hidden="true">+</span>장점</h3>' . $pros . '</section>'
                . '<section class="box cons-box" aria-label="단점"><h3 class="box-title"><span class="box-icon" aria-hidden="true">−</span>단점</h3>' . $cons . '</section>'
                . '</div>';
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );

    // 2) FAQ
    $text = preg_replace_callback(
        '~\[faq\b([^\]]*)\](.*?)\[/faq\]~is',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $attrs = pick_parse_attrs($m[1]);
            $q = isset($attrs['q']) ? trim($attrs['q']) : '';
            if ($q === '') {
                $q = '질문';
            }
            $answerHtml = pick_render_inner($m[2], $flags);
            $plainAnswer = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($answerHtml), ENT_QUOTES, 'UTF-8')));
            $flags['faqs'][] = array('q' => $q, 'a' => $plainAnswer);
            $html = '<details class="faq-item">'
                . '<summary><span class="faq-q" aria-hidden="true">Q</span><span class="faq-q-text">' . pick_h($q) . '</span></summary>'
                . '<div class="faq-answer">' . $answerHtml . '</div>'
                . '</details>';
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );

    // 3) callout
    $text = preg_replace_callback(
        '~\[callout\b([^\]]*)\](.*?)\[/callout\]~is',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $attrs = pick_parse_attrs($m[1]);
            $type = isset($attrs['type']) ? strtolower(trim($attrs['type'])) : 'info';
            if (!in_array($type, array('info', 'tip', 'warn'), true)) {
                $type = 'info';
            }
            $defaults = array('info' => '참고', 'tip' => '알아두면 좋은 팁', 'warn' => '주의하세요');
            $badges = array('info' => 'NOTE', 'tip' => 'TIP', 'warn' => 'CHECK');
            $title = isset($attrs['title']) && trim($attrs['title']) !== '' ? trim($attrs['title']) : $defaults[$type];
            $inner = pick_render_inner($m[2], $flags);
            $html = '<aside class="callout callout--' . $type . '" role="note">'
                . '<p class="callout-title"><span class="callout-badge" aria-hidden="true">' . $badges[$type] . '</span>' . pick_h($title) . '</p>'
                . '<div class="callout-body">' . $inner . '</div>'
                . '</aside>';
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );

    // 4) 단독 pros / cons
    $text = preg_replace_callback(
        '~\[pros\](.*?)\[/pros\]~is',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $inner = pick_render_inner($m[1], $flags);
            $html = '<section class="box pros-box box--single" aria-label="장점"><h3 class="box-title"><span class="box-icon" aria-hidden="true">+</span>장점</h3>' . $inner . '</section>';
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );
    $text = preg_replace_callback(
        '~\[cons\](.*?)\[/cons\]~is',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $inner = pick_render_inner($m[1], $flags);
            $html = '<section class="box cons-box box--single" aria-label="단점"><h3 class="box-title"><span class="box-icon" aria-hidden="true">−</span>단점</h3>' . $inner . '</section>';
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );

    // 5) 상품 카드 (self-closing)
    $text = preg_replace_callback(
        '~\[product\b([^\]]*?)/?\]~i',
        function ($m) use (&$blocks, $prefix, &$flags) {
            $attrs = pick_parse_attrs($m[1]);
            $html = pick_render_product($attrs, $flags);
            return pick_store_block($blocks, $prefix, $html);
        },
        $text
    );

    // 6) 남은 마크다운 본문은 전부 이스케이프한 뒤 블록 파싱
    $escaped = pick_h($text);
    $html = pick_render_blocks($escaped, $blocks, $prefix, $flags);

    // 7) 문단 안에 들어간 토큰이 남아 있으면 치환
    foreach ($blocks as $idx => $blockHtml) {
        $token = $prefix . $idx . 'END';
        if (strpos($html, $token) !== false) {
            $html = str_replace($token, $blockHtml, $html);
        }
    }

    return array('html' => $html, 'flags' => $flags);
}

function pick_store_block(&$blocks, $prefix, $html)
{
    $idx = count($blocks);
    $blocks[] = $html;
    return "\n\n" . $prefix . $idx . 'END' . "\n\n";
}

function pick_render_inner($raw, &$flags)
{
    $res = pick_render($raw);
    if (!empty($res['flags']['has_partner'])) {
        $flags['has_partner'] = true;
    }
    if (!empty($res['flags']['has_product'])) {
        $flags['has_product'] = true;
    }
    if (!empty($res['flags']['faqs'])) {
        $flags['faqs'] = array_merge($flags['faqs'], $res['flags']['faqs']);
    }
    return $res['html'];
}

function pick_parse_attrs($str)
{
    $attrs = array();
    if (preg_match_all('~([a-zA-Z_][a-zA-Z0-9_-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~', (string) $str, $m, PREG_SET_ORDER)) {
        foreach ($m as $one) {
            $val = '';
            if (isset($one[2]) && $one[2] !== '') {
                $val = $one[2];
            } elseif (isset($one[3])) {
                $val = $one[3];
            }
            $attrs[strtolower($one[1])] = $val;
        }
    }
    return $attrs;
}

function pick_render_product($attrs, &$flags)
{
    $title = isset($attrs['title']) ? trim($attrs['title']) : '';
    if ($title === '') {
        $title = '상품 정보';
    }
    $price = isset($attrs['price']) ? trim($attrs['price']) : '';
    $note = isset($attrs['note']) ? trim($attrs['note']) : '';
    $badge = isset($attrs['badge']) ? trim($attrs['badge']) : '';
    $image = isset($attrs['image']) ? trim($attrs['image']) : '';
    $cta = isset($attrs['cta']) && trim($attrs['cta']) !== '' ? trim($attrs['cta']) : '쿠팡에서 최저가 확인';
    $rawUrl = isset($attrs['url']) ? trim($attrs['url']) : '';

    $isPlaceholder = pick_is_placeholder_url($rawUrl);
    $url = $isPlaceholder ? '' : pick_safe_url($rawUrl);
    $isCoupang = false;
    if ($url !== '') {
        $parts = parse_url($url);
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $isCoupang = pick_is_coupang_host($host);
    }

    $html = '<aside class="product-card' . ($url === '' ? ' product-card--placeholder' : '') . '"'
        . ($isCoupang ? ' data-partner="1"' : '') . ' aria-label="추천 상품">';
    if ($badge !== '') {
        $html .= '<p class="product-badge">' . pick_h($badge) . '</p>';
    }
    $html .= '<div class="product-main">';
    $safeImg = pick_safe_url($image);
    if ($safeImg !== '') {
        $html .= '<img class="product-thumb" src="' . pick_h($safeImg) . '" alt="" loading="lazy" width="96" height="96">';
    }
    $html .= '<div class="product-info">';
    $html .= '<p class="product-title">' . pick_h($title) . '</p>';
    if ($note !== '') {
        $html .= '<p class="product-note">' . pick_h($note) . '</p>';
    }
    $html .= '</div></div>';

    $html .= '<div class="product-foot">';
    if ($price !== '') {
        $html .= '<p class="product-price">' . pick_h($price) . '</p>';
    }
    if ($url !== '') {
        $rel = $isCoupang ? 'sponsored nofollow noopener noreferrer' : 'nofollow noopener noreferrer';
        $html .= '<a class="btn btn-coupang" href="' . pick_h($url) . '" target="_blank" rel="' . $rel . '">'
            . pick_h($cta) . ' <span aria-hidden="true">→</span></a>';
        if ($isCoupang) {
            $flags['has_partner'] = true;
        }
        $flags['has_product'] = true;
    } else {
        $html .= '<span class="btn btn-placeholder" aria-disabled="true">상품 링크 준비 중</span>';
    }
    $html .= '</div>';

    if ($url !== '' && $isCoupang) {
        $html .= '<p class="product-footnote">쿠팡 파트너스 링크 · 가격·재고는 확인 시점 기준이며 달라질 수 있습니다.</p>';
    } elseif ($url === '') {
        $html .= '<p class="product-footnote">상품 링크를 준비 중입니다.</p>';
    }
    $html .= '</aside>';
    return $html;
}

/* ───────────────────────── 인라인 마크다운 ───────────────────────── */

function pick_render_inline($text, &$flags)
{
    $tokens = array();
    $seq = 0;

    // 인라인 코드
    $text = preg_replace_callback('~`([^`\n]+)`~', function ($m) use (&$tokens, &$seq) {
        $key = '@@PICKIN' . $seq . 'END@@';
        $seq++;
        $tokens[$key] = '<code>' . $m[1] . '</code>';
        return $key;
    }, $text);

    // 이미지
    $text = preg_replace_callback('~!\[([^\]]*)\]\(([^)\s]+)\)~', function ($m) use (&$tokens, &$seq) {
        $url = pick_safe_url($m[2]);
        if ($url === '') {
            return '';
        }
        $key = '@@PICKIN' . $seq . 'END@@';
        $seq++;
        $tokens[$key] = '<img class="md-img" src="' . pick_h($url) . '" alt="' . pick_h($m[1]) . '" loading="lazy" decoding="async">';
        return $key;
    }, $text);

    // 링크
    $text = preg_replace_callback('~\[([^\]]+)\]\(([^)\s]+)\)~', function ($m) use (&$tokens, &$seq, &$flags) {
        $url = pick_safe_url($m[2]);
        $label = $m[1];
        if ($url === '' || $url === '#') {
            return $label;
        }
        $isAnchor = substr($url, 0, 1) === '#';
        $isInternal = substr($url, 0, 1) === '/';
        $isMailto = stripos($url, 'mailto:') === 0;
        $host = '';
        if (!$isAnchor && !$isInternal && !$isMailto) {
            $parts = parse_url($url);
            $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        }
        $attrs = 'href="' . pick_h($url) . '"';
        if ($isAnchor || $isInternal || $isMailto) {
            $attrs .= ' class="md-link"';
        } elseif (pick_is_coupang_host($host)) {
            $attrs .= ' class="md-link coupang-link" target="_blank" rel="sponsored nofollow noopener noreferrer"';
            $flags['has_partner'] = true;
        } else {
            $attrs .= ' class="md-link" target="_blank" rel="nofollow noopener noreferrer"';
        }
        $key = '@@PICKIN' . $seq . 'END@@';
        $seq++;
        $tokens[$key] = '<a ' . $attrs . '>' . $label . '</a>';
        return $key;
    }, $text);

    // 굵게 / 취소선 / 기울임
    $text = preg_replace('~\*\*(?=\S)(.+?)(?<=\S)\*\*~su', '<strong>$1</strong>', $text);
    $text = preg_replace('{~~(?=\S)(.+?)(?<=\S)~~}u', '<del>$1</del>', $text);
    $text = preg_replace('~(?<![\p{L}\p{N}*])\*(?!\s)([^*\n]+?)(?<!\s)\*(?![\p{L}\p{N}*])~u', '<em>$1</em>', $text);

    return strtr($text, $tokens);
}

/* ───────────────────────── 블록 마크다운 ───────────────────────── */

function pick_is_quote_line($trim)
{
    // 본문은 미리 htmlspecialchars 로 이스케이프되므로 '>' 는 '&gt;' 로 들어온다.
    return substr($trim, 0, 1) === '>' || substr($trim, 0, 4) === '&gt;';
}

function pick_is_block_start($lines, $i)
{
    $count = count($lines);
    $trim = trim($lines[$i]);
    if ($trim === '') {
        return true;
    }
    if (preg_match('/^#{1,4}\s+/', $trim)) {
        return true;
    }
    if (preg_match('/^([-*_])(\s*\1){2,}$/', $trim)) {
        return true;
    }
    if (pick_is_quote_line($trim)) {
        return true;
    }
    if (preg_match('/^\s{0,3}[-*+]\s+/', $lines[$i]) || preg_match('/^\s{0,3}\d+[.)]\s+/', $lines[$i])) {
        return true;
    }
    if (strpos($lines[$i], '|') !== false && isset($lines[$i + 1]) && pick_is_table_separator($lines[$i + 1])) {
        return true;
    }
    if (preg_match('/^@@PICK[A-Za-z0-9]*SC\d+END$/', $trim)) {
        return true;
    }
    return false;
}

function pick_is_table_separator($line)
{
    return preg_match('/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/', $line) === 1
        && strpos($line, '|') !== false;
}

function pick_split_table_row($line)
{
    $line = trim($line);
    if (substr($line, 0, 1) === '|') {
        $line = substr($line, 1);
    }
    if (substr($line, -1) === '|') {
        $line = substr($line, 0, -1);
    }
    return array_map('trim', explode('|', $line));
}

function pick_unique_heading_id($text, &$used)
{
    $base = pick_slugify($text);
    if ($base === 'section') {
        $n = count($used) + 1;
        $base = 'section-' . $n;
    }
    $id = $base;
    $k = 2;
    while (isset($used[$id])) {
        $id = $base . '-' . $k;
        $k++;
    }
    $used[$id] = true;
    return $id;
}

function pick_render_blocks($text, $blocks, $prefix, &$flags)
{
    $lines = explode("\n", $text);
    $count = count($lines);
    $out = array();
    $usedIds = array();
    $tokenRegex = '/^' . preg_quote($prefix, '/') . '(\d+)END$/';
    $i = 0;

    while ($i < $count) {
        $line = $lines[$i];
        $trim = trim($line);
        if ($trim === '') {
            $i++;
            continue;
        }

        // 단독 숏코드 토큰 → 블록 그대로 출력
        if (preg_match($tokenRegex, $trim, $m)) {
            $idx = (int) $m[1];
            if (isset($blocks[$idx])) {
                $out[] = $blocks[$idx];
            }
            $i++;
            continue;
        }

        // 제목
        if (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/u', $trim, $m)) {
            $level = strlen($m[1]);
            if ($level < 2) {
                $level = 2;
            } elseif ($level > 4) {
                $level = 4;
            }
            $inner = pick_render_inline($m[2], $flags);
            $id = pick_unique_heading_id(strip_tags($inner), $usedIds);
            $out[] = '<h' . $level . ' id="' . pick_h($id) . '">' . $inner . '</h' . $level . '>';
            $i++;
            continue;
        }

        // 구분선
        if (preg_match('/^([-*_])(\s*\1){2,}$/', $trim)) {
            $out[] = '<hr>';
            $i++;
            continue;
        }

        // 인용
        if (pick_is_quote_line($trim)) {
            $quoteLines = array();
            while ($i < $count && pick_is_quote_line(trim($lines[$i]))) {
                $q = trim($lines[$i]);
                if (substr($q, 0, 4) === '&gt;') {
                    $q = substr($q, 4);
                } else {
                    $q = substr($q, 1);
                }
                if (substr($q, 0, 1) === ' ') {
                    $q = substr($q, 1);
                }
                $quoteLines[] = $q;
                $i++;
            }
            $parts = array();
            foreach ($quoteLines as $ql) {
                if (trim($ql) === '') {
                    $parts[] = '</p><p>';
                    continue;
                }
                $parts[] = pick_render_inline(trim($ql), $flags);
            }
            $out[] = '<blockquote><p>' . implode('<br>', $parts) . '</p></blockquote>';
            continue;
        }

        // 표
        if (strpos($line, '|') !== false && isset($lines[$i + 1]) && pick_is_table_separator($lines[$i + 1])) {
            $header = pick_split_table_row($line);
            $sepCells = pick_split_table_row($lines[$i + 1]);
            $aligns = array();
            foreach ($sepCells as $sep) {
                $sep = trim($sep);
                $left = substr($sep, 0, 1) === ':';
                $right = substr($sep, -1) === ':';
                if ($left && $right) {
                    $aligns[] = 'center';
                } elseif ($right) {
                    $aligns[] = 'right';
                } elseif ($left) {
                    $aligns[] = 'left';
                } else {
                    $aligns[] = '';
                }
            }
            $i += 2;
            $rows = array();
            while ($i < $count && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                $rows[] = pick_split_table_row($lines[$i]);
                $i++;
            }
            $cols = count($header);
            $html = '<div class="table-wrap" role="region" aria-label="표" tabindex="0"><table><thead><tr>';
            for ($c = 0; $c < $cols; $c++) {
                $cell = isset($header[$c]) ? $header[$c] : '';
                $align = isset($aligns[$c]) ? $aligns[$c] : '';
                $style = $align !== '' ? ' style="text-align:' . $align . '"' : '';
                $html .= '<th scope="col"' . $style . '>' . pick_render_inline($cell, $flags) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                for ($c = 0; $c < $cols; $c++) {
                    $cell = isset($row[$c]) ? $row[$c] : '';
                    $align = isset($aligns[$c]) ? $aligns[$c] : '';
                    $style = $align !== '' ? ' style="text-align:' . $align . '"' : '';
                    $html .= '<td' . $style . '>' . pick_render_inline($cell, $flags) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';
            $out[] = $html;
            continue;
        }

        // 순서 없는 목록
        if (preg_match('/^\s{0,3}[-*+]\s+/', $line)) {
            $items = array();
            while ($i < $count && preg_match('/^\s{0,3}[-*+]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = '<li>' . pick_render_inline(trim($m[1]), $flags) . '</li>';
                $i++;
            }
            $out[] = '<ul>' . implode('', $items) . '</ul>';
            continue;
        }

        // 순서 있는 목록
        if (preg_match('/^\s{0,3}\d+[.)]\s+/', $line)) {
            $items = array();
            while ($i < $count && preg_match('/^\s{0,3}\d+[.)]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = '<li>' . pick_render_inline(trim($m[1]), $flags) . '</li>';
                $i++;
            }
            $out[] = '<ol>' . implode('', $items) . '</ol>';
            continue;
        }

        // 문단
        $para = array();
        while ($i < $count) {
            $t = trim($lines[$i]);
            if ($t === '') {
                break;
            }
            if (!empty($para) && pick_is_block_start($lines, $i)) {
                break;
            }
            $para[] = pick_render_inline($t, $flags);
            $i++;
        }
        if (!empty($para)) {
            $out[] = '<p>' . implode('<br>', $para) . '</p>';
        }
    }

    return implode("\n", $out);
}

function pick_slugify($text)
{
    $text = trim(strip_tags((string) $text));
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);
    if ($text === null) {
        $text = '';
    }
    $text = trim($text, '-');
    $text = pick_strtolower($text);
    return $text === '' ? 'section' : $text;
}

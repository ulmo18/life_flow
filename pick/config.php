<?php
/**
 * pick.ulmo.kr 사이트 설정 파일
 * ------------------------------------------------------------
 * 이 파일은 웹에서 직접 열 수 없도록 .htaccess 로 막혀 있습니다.
 * 아래 값만 자기 사이트에 맞게 바꿔 FTP로 올리면 바로 운영됩니다.
 * PHP 7.4 ~ 8.x 공용 문법만 사용합니다.
 */
if (!defined('PICK_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
$isLocal = in_array($host, ['localhost:8080', '127.0.0.1:8080'], true);
$baseUrl = $isLocal ? 'http://'.$host.'/pick' : 'https://ulmo.kr/pick';

return array(

    // ── 사이트 기본 정보 ────────────────────────────────────
    'site_name'        => '울모픽',
    'site_tagline'     => '생활·가전 비교 노트',
    'site_description' => '실제 상품평과 직접 겪은 불편을 바탕으로 생활용품·가전을 비교하고, 사기 전에 확인할 기준을 정리합니다.',
    'base_url'         => $baseUrl,     // 끝에 슬래시를 넣지 마세요. (로컬 테스트 땐 임시로 바꿔도 됨)
    'language'         => 'ko',
    'timezone'         => 'Asia/Seoul',
    'author'           => '우리모',
    'author_url'       => $baseUrl.'/about',
    'contact_email'    => '',                          // 비워 두면 화면에 문의 이메일이 표시되지 않습니다.
    'default_og_image' => 'assets/og-default.png',     // 사이트 대표 OG 이미지 (1200×630 PNG)
    'copyright_year'   => '2026',
    'per_page'         => 9,                           // 홈 한 페이지에 보여줄 글 수
    'rss_items'        => 20,                          // RSS에 넣을 최근 글 수

    // ── 쿠팡 파트너스 대가성 고지 (제휴 링크가 있는 글 최상단에 자동 표시) ──
    'disclosure_text'  => '이 게시물은 쿠팡 파트너스 활동의 일환으로, 이에 따른 일정액의 수수료를 제공받습니다.',

    // ── 카테고리 (키: URL 슬러그 → 글 frontmatter의 category 값) ──
    'categories' => array(
        'living'     => array('name' => '생활용품',        'description' => '핫팩·방향제·수납 등 매일 쓰는 생활용품을 비교합니다.'),
        'kitchen'    => array('name' => '주방·수납',       'description' => '식기건조대·물막이·정리함 등 주방 살림의 선택 기준을 정리합니다.'),
        'appliances' => array('name' => '가전·디지털',     'description' => '청소기·조명·충전기 등 가전과 디지털 기기의 구매 기준입니다.'),
        'interior'   => array('name' => '집수리·인테리어', 'description' => '외풍 차단·수납·조명 등 집을 손볼 때 확인할 것을 정리합니다.'),
        'baby'       => array('name' => '육아·아기',       'description' => '아기 용품과 육아 살림을 꼼꼼히 비교합니다.'),
    ),

    // ── 검색엔진 소유 확인 메타태그 (따옴표 안 값만 붙여넣기, 비워 두면 미출력) ──
    'google_site_verification' => '',   // Google Search Console → HTML 태그 방식의 content 값
    'naver_site_verification'  => '',   // Naver Search Advisor → HTML 태그 방식의 content 값

    // ── Google AdSense (승인 후 'ca-pub-로 시작하는 ID' 입력, 비워 두면 미출력) ──
    'adsense_client' => '',

    // ── 자동 발행 API (/api/publish.php) ──────────────────
    // enabled 를 true 로 바꾸고 token 에 32자 이상의 임의 문자열을 넣으면
    // Authorization: Bearer <token> 요청으로 글을 생성·갱신할 수 있습니다.
    // 토큰이 비어 있거나 enabled 가 false 면 API는 항상 403 을 돌려줍니다.
    'api' => array(
        'enabled' => false,
        'token'   => '',
    ),
);

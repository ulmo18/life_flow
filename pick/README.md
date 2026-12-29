# 울모픽 (pick.ulmo.kr) — 초경량 PHP 블로그 MVP

쿠팡 파트너스 검색형 블로그를 위한 **무설치(flat-file) PHP** 사이트입니다. MySQL 없이 FTP 업로드만으로 동작하며, 글은 `content/posts/{slug}.md` 파일로 관리합니다.

- PHP 7.4 ~ 8.x 호환 · 외부 프레임워크/CDN 0개
- 클린 URL: `/`, `/category/{slug}`, `/post/{slug}`, `/about`, `/privacy`, `/sitemap.xml`, `/robots.txt`, `/rss.xml`
- 쿠팡 파트너스 고지 배너 자동 표시 + `rel="sponsored nofollow noopener noreferrer"` 자동 부여
- SEO: title/description/canonical/OG/Twitter/JSON-LD(BlogPosting·BreadcrumbList·FAQPage·WebSite) + sitemap/RSS
- 선택형 자동 발행 API: `POST /api/publish.php` (기본 비활성)

## 빠른 시작

1. `DEPLOY.md`를 순서대로 따라 카페24 `pick.ulmo.kr` 문서 루트에 업로드
2. `config.php`에서 사이트 정보·인증값 입력
3. `/about`, `/privacy` 확인 → 검색엔진 등록 → 쿠팡 파트너스 채널 등록

## 로컬에서 미리 보기 (PHP 8.x CLI)

```bash
php -S 127.0.0.1:8080 dev-router.php   # dev-router.php 예시는 아래 참고
```

`php -S`는 `.htaccess`를 읽지 않으므로, 아래 5줄짜리 라우터를 같은 폴더에 두고 접속하면 클린 URL까지 그대로 테스트할 수 있습니다. (운영 서버에는 올리지 않아도 됩니다.)

```php
<?php
// dev-router.php — 로컬 미리보기 전용 (운영 서버에는 올리지 않아도 됨)
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false; // assets 등 실제 파일(정적 파일·api/publish.php)은 그대로 서빙
}
require __DIR__ . '/index.php';
```

## 라이선스·사용

이 사이트 코드는 `ulmo.kr`(우리모) 운영용으로 제작되었습니다.

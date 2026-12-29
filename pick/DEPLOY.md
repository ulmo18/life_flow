# pick.ulmo.kr 배포 가이드 (카페24 `hubdnc` 호스팅 · PHP · DB 불필요)

> 이 패키지는 **FTP 업로드만으로 바로 동작**하는 초경량 PHP 블로그입니다. MySQL 설정이 필요 없고, 글은 `content/posts/{slug}.md` 파일로 관리합니다.
> PHP 7.4 ~ 8.x 호환 / 외부 라이브러리·CDN 0개 / Apache `.htaccess` 클린 URL.

## 0. 한눈에 보는 순서

1. 카페24에 서브도메인 `pick.ulmo.kr`을 만들고 **문서 루트(Document Root)** 폴더를 확인
2. 이 패키지의 **내용물**을 그 문서 루트에 FTP 업로드 (숨김 파일 `.htaccess` 포함!)
3. `http://pick.ulmo.kr` 먼저 정상 확인 → Let's Encrypt 인증서 발급·적용 → `.htaccess` HTTPS 리다이렉트 주석 해제
4. `config.php`에 문의 이메일·검색엔진 인증값·(원하면) API 토큰 입력
5. Google Search Console · Naver Search Advisor 등록 후 `sitemap.xml` 제출
6. 쿠팡 파트너스 **활동 채널 `https://pick.ulmo.kr`** 등록·심사
7. 샘플 글 확인(1·3번 글은 실링크, 2번 글은 초안) → 실링크 교체·새 글 발행

---

## 1. 카페24 서브도메인 `pick.ulmo.kr` 연결과 문서 루트

1. **카페24 호스팅 관리(나의서비스관리 → 호스팅 관리 → `hubdnc` 계정)** 에 로그인합니다.
2. **도메인 관리 / 서브도메인 관리** 메뉴에서 서브도메인을 추가합니다.
   - 서브도메인 이름: `pick` → 결과 주소 `pick.ulmo.kr`
   - `ulmo.kr`이 이미 이 호스팅에 연결되어 있다면 서브도메인 추가만으로 끝나는 경우가 많습니다.
3. **DNS가 다른 곳에 있는 경우** (가비아·Cloudflare 등에서 `ulmo.kr` DNS를 관리):
   - `pick` 호스트에 대해 **CNAME** 레코드를 카페24가 안내하는 호스팅 기본 주소(관리 화면에 표시되는 `hubdnc.cafe24.com` 등 실제 값)로 추가합니다.
   - TTL 300~3600초, 전파에 몇 분~수십 분 걸릴 수 있습니다. `ping pick.ulmo.kr` 또는 `nslookup pick.ulmo.kr`로 확인.
4. **문서 루트 확인** — 서브도메인마다 별도 폴더가 지정됩니다. 보통 `/home/계정ID/public_html/pick` 같은 경로이며, 카페24 파일 관리자·FTP에서 해당 폴더를 열면 확인할 수 있습니다.
   - ⚠️ **`ulmo.kr` 루트 폴더(하루흐름이 있는 곳)에 올리면 안 됩니다.** 반드시 `pick.ulmo.kr`에 연결된 폴더의 **루트**에 올리세요.
5. 업로드 전 `http://pick.ulmo.kr`을 열어 기본 페이지(또는 빈 화면)가 뜨는지 확인합니다.

---

## 2. FTP 업로드와 권한

### 2-1. 업로드

- **접속 정보**: 카페24 호스팅 관리 → FTP/SSH 접속 정보에 표시된 호스트·아이디·비밀번호·포트(기본 21, SFTP 22가 열려 있으면 SFTP 권장).
- `pick-ulmo-kr-mvp.zip`을 컴퓨터에서 압축 해제한 뒤, **`pick-ulmo-kr/` 폴더 안의 내용물 전체**를 문서 루트에 업로드합니다.

```
문서 루트(= pick.ulmo.kr 루트)
├── index.php
├── config.php
├── .htaccess          ← 숨김 파일! 반드시 올라가야 함
├── api/publish.php
├── includes/…         ← .htaccess 포함
├── content/…          ← .htaccess 포함
├── assets/…           ← .htaccess 포함
├── DEPLOY.md
└── README.md
```

- **zip을 서버에서 바로 풀 경우**: 문서 루트에 zip을 올려 압축 해제하면 `pick-ulmo-kr/` 폴더가 한 겹 더 생길 수 있습니다. 그럴 때는 `pick-ulmo-kr/index.php`가 문서 루트에 **바로** 오도록 옮기거나, 도메인 문서 루트를 `pick-ulmo-kr/` 폴더로 지정하세요.
- **숨김 파일**: FileZilla 기준 `서버(S) → 숨김 파일 표시`를 켜야 `.htaccess`가 보이고 전송됩니다. `.htaccess`가 누락되면 클린 URL·보안 차단이 모두 작동하지 않습니다.

### 2-2. 권한

| 대상 | 권한 | 비고 |
| --- | --- | --- |
| 폴더 전체 | `755` | |
| 파일 전체(`*.php`, `*.css`, `*.png`, `*.svg`, `*.md`) | `644` | |
| `content/posts`, `content/pages` | `755` (안 되면 `775`) | API 자동 발행을 쓸 때 PHP가 글 파일을 써야 함 |
| `config.php` | `644` | `.htaccess`로 웹 접근 차단됨 |

- `777`은 사용하지 마세요. 카페24는 PHP가 계정 소유자와 같은 사용자로 실행되는 경우가 대부분이라 `755`로 충분합니다. API에서 `storage_not_writable` 오류가 나면 `775`로 올려 보세요.

### 2-3. 업로드 직후 확인

- `http://pick.ulmo.kr/` → 홈(울모픽)이 뜨면 성공입니다.
- 안 뜨면 9장 “문제 해결”을 보세요.

---

## 3. HTTPS 적용 (Let's Encrypt · RSA 키)

> ⚠️ `.htaccess`의 HTTPS 리다이렉트는 **기본 주석 처리**되어 있습니다. 인증서 적용·확인 전에 주석을 풀면 사이트에 들어갈 수 없게 됩니다.

### 방법 A — 카페24 관리 화면 (가장 간단)

1. 호스팅 관리 → **보안(SSL) 관리 / 무료 SSL(Let's Encrypt) 신청**
2. 도메인 `pick.ulmo.kr` 선택 → 신청 → 발급 대기(수 분~1시간)
3. 발급 완료 후 해당 도메인에 인증서가 적용됐는지 `https://pick.ulmo.kr`로 확인합니다. 카페24가 보통 자동 갱신합니다.

### 방법 B — 서버에서 certbot으로 직접 발급 (SSH/루트 접근이 가능할 때)

**브리프 기준: RSA 키(`--key-type rsa`)로 통일**합니다. 공유호스팅 중계 장비나 오래된 클라이언트가 ECDSA 인증서를 지원하지 않는 경우가 있어, 기존 `ulmo.kr`과 같은 계열로 맞추면 문제가 줄어듭니다.

**(1) `pick.ulmo.kr`만 별도 인증서로 발급 (권장 · 단순)**

```bash
sudo certbot certonly --key-type rsa --webroot \
  -w /home/계정ID/public_html/pick \
  -d pick.ulmo.kr \
  --cert-name pick.ulmo.kr
```

- `-w` 뒤에는 실제 `pick.ulmo.kr` 문서 루트 경로를 넣습니다.
- HTTP-01 챌린지를 위해 80 포트가 열려 있고 `http://pick.ulmo.kr/.well-known/acme-challenge/…`가 문서 루트를 향해야 합니다.
- `--cert-name pick.ulmo.kr`을 지정하면 기존 `ulmo.kr` 인증서와 파일이 섞이지 않습니다.

**(2) 기존 `ulmo.kr` 인증서에 도메인을 함께 넣기**

```bash
sudo certbot certonly --key-type rsa --expand --webroot \
  -w /경로/공통웹루트 \
  -d ulmo.kr -d www.ulmo.kr -d pick.ulmo.kr
```

- 기존 인증서가 ECDSA로 발급돼 있으면 `--key-type rsa`만으로는 갱신되지 않을 수 있습니다. 그때는 별도 `--cert-name pick.ulmo.kr` 발급(방법 1)이 안전합니다.
- 사이트별로 웹루트가 다르면 한 번에 `--expand` 하지 말고 별도 발급하세요.

**(3) 와일드카드 `*.ulmo.kr`로 묶는 경우**

```bash
sudo certbot certonly --key-type rsa --manual --preferred-challenges dns \
  -d 'ulmo.kr' -d '*.ulmo.kr'
```

- 와일드카드는 **DNS-01 챌린지**만 가능해 DNS TXT 레코드를 직접 넣어야 합니다(또는 DNS 제공자 플러그인 사용).
- `pick.ulmo.kr` 하나만 필요하면 방법 1이 훨씬 간단합니다.

**적용 후**

- 발급된 인증서(`privkey.pem`, `fullchain.pem`)를 카페24 관리 화면의 SSL 등록 칸에 붙여넣거나, 서버 Apache 설정에 연결합니다.
- 자동 갱신 확인: `sudo certbot renew --dry-run`
- 확인: `curl -I https://pick.ulmo.kr` → `HTTP/2 200`, 브라우저 자물쇠 표시.

**HTTPS 리다이렉트 켜기**

`.htaccess`의 아래 두 줄에서 `#`을 지웁니다.

```apache
RewriteCond %{HTTPS} !=on
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
```

그다음 `http://pick.ulmo.kr` → `https://pick.ulmo.kr`로 301 되는지 확인하세요.

---

## 4. `config.php` 설정

FTP로 `config.php`를 열어 필요한 값만 고칩니다. (PHP 문법: 문자열은 작은따옴표, 끝에 쉼표)

| 항목 | 설명 |
| --- | --- |
| `site_name`, `site_tagline`, `site_description` | 사이트 이름·부제·소개 (기본값 `울모픽 | 생활·가전 비교 노트`) |
| `base_url` | `https://pick.ulmo.kr` 유지 (끝에 `/` 없이) |
| `author`, `author_url` | 글쓴이 표시 이름·소개 링크 |
| `contact_email` | 넣으면 `/about`·`/privacy` 하단에 문의 이메일이 자동 표시 |
| `categories` | 카테고리 slug → 이름·설명. 글 frontmatter의 `category`와 일치해야 함 |
| `per_page` | 홈 한 페이지 글 수(기본 9) |
| `google_site_verification` | Google Search Console HTML 태그 인증의 `content` 값 |
| `naver_site_verification` | Naver Search Advisor HTML 태그 인증의 `content` 값 |
| `adsense_client` | 애드센스 승인 후 `ca-pub-…` 입력 (비우면 광고 스크립트 미출력) |
| `api.enabled`, `api.token` | 자동 발행 API (7-2장) |

> `config.php`는 `.htaccess`로 직접 접근이 차단되어 있고, 파일 첫 줄에 `defined('PICK_APP')` 검사도 들어 있습니다. 그래도 내용을 공개 저장소·스크린샷에 올리지 마세요.

---

## 5. 검색엔진 등록 (Google Search Console · Naver Search Advisor)

### Google Search Console

1. <https://search.google.com/search-console> → **속성 추가** → **URL 접두어** `https://pick.ulmo.kr`
2. **소유권 확인 → HTML 태그**: `<meta name="google-site-verification" content="여기 값">`의 **content 값만** 복사해 `config.php`의 `google_site_verification`에 붙여넣고 저장 → 콘솔에서 **확인**.
   - DNS TXT 방식도 가능하지만 meta 방식이 간단합니다.
3. **Sitemaps** → `sitemap.xml` 입력 → 제출 → `https://pick.ulmo.kr/sitemap.xml` 읽기 성공 확인.
4. **URL 검사**에서 홈과 대표 글의 색인을 요청합니다.

### Naver Search Advisor

1. <https://searchadvisor.naver.com> → **사이트 등록** → `https://pick.ulmo.kr`
2. **소유확인 → HTML 태그**: meta 태그의 `content` 값을 `config.php`의 `naver_site_verification`에 붙여넣기 → 저장 → 확인.
   - HTML 파일 업로드 방식만 제공되면, 받은 인증 파일을 문서 루트에 그대로 올리세요(`.htaccess`의 정적 파일 서비스 규칙이 그대로 통과시킵니다).
3. **요청 → 사이트맵 제출**: `sitemap.xml` (RSS 제출에 `rss.xml`도 입력 가능)
4. **진단/수집 현황**에서 오류가 없는지 확인합니다.

### 함께 확인

- `https://pick.ulmo.kr/robots.txt` → `Sitemap:` 줄이 보이는지
- `https://pick.ulmo.kr/rss.xml` → 최신 글이 들어 있는지
- 색인 반영은 보통 며칠 걸립니다.

---

## 6. 쿠팡 파트너스 활동 채널 등록·승인

1. <https://partners.coupang.com> 로그인 → **채널 관리(활동 채널)** → 채널 추가/등록
2. URL에 **`https://pick.ulmo.kr`** 입력 → 등록·심사 요청
3. 승인 전 사이트 상태 점검

| 점검 항목 | 이 패키지에서 확인할 점 |
| --- | --- |
| 사이트가 실제로 열리는가 | `https://pick.ulmo.kr` 200 |
| 글이 있는가 | 1번 글(`comet-hotpack-100g-30-review`) 공개, 3번 글 공개 |
| 사이트 소개·개인정보처리방침 | `/about`, `/privacy` 준비됨 |
| 대가성 문구 | 쿠팡 링크가 있는 글 **최상단**에 고정 배너 자동 표시 |
| 링크 속성 | 모든 쿠팡 링크에 `rel="sponsored nofollow noopener noreferrer" target="_blank"` 자동 부여 |
| 실제 링크만 사용 | 1번 글 `https://link.coupang.com/a/jLOALHzLUG` · 3번 글 `https://link.coupang.com/a/jwLtuSiNHM`(120×210 고정 `…/jwLpczUXeK`) — 모두 실제 발급 링크 |
| 초안 글 | 2번 글(`stainless-dish-rack-2tier-guide`)은 `draft: true` + `#coupang-link-placeholder` 상태라 공개되지 않음 |

4. **승인 후 체크리스트**

- [ ] 새 글의 쿠팡 링크가 모두 **내 계정 단축 링크(`https://link.coupang.com/a/…`)** 인지 확인
- [ ] 제휴 글이면 본문 첫 화면에 고지 문구가 보이는지 (frontmatter `partner: true` 또는 쿠팡 링크 존재 시 자동으로 붙음)
- [ ] 브라우저 소스에서 쿠팡 링크에 `rel="sponsored nofollow noopener noreferrer"`가 붙었는지 확인
- [ ] 2번 초안 글을 공개할 때는 `[product … url="#coupang-link-placeholder"]`를 실링크로 바꾸고 `draft: false`
- [ ] 등록한 채널(`https://pick.ulmo.kr`)에만 링크 게시 — 카페·단톡방·타인 게시글 댓글 도배 금지
- [ ] 미등록 채널(새로 만든 SNS 등)에 링크를 올리기 전에는 파트너스에 채널을 먼저 추가

---

## 7. 새 글 쓰기 · 자동 발행 API · 노션 연동

### 7-1. 파일로 직접 쓰기

`content/posts/{slug}.md` 파일 하나를 추가하면 끝입니다. **파일명이 곧 URL**입니다.

- 파일명/slug 규칙: 영문 소문자, 숫자, 하이픈만. 1~80자. 하이픈으로 시작하면 안 됩니다. (`/^[a-z0-9][a-z0-9-]{0,79}$/`)
  - 예: `comet-hotpack-100g-30-review.md` → `https://pick.ulmo.kr/post/comet-hotpack-100g-30-review`
- 파일 예시

```markdown
---
title: "글 제목"
description: "검색 결과·SNS에 보일 1~2문장 요약 (150자 안팎)"
date: "2026-12-30"
updated: "2026-12-30"
category: "living"
tags: ["핫팩", "겨울용품"]
image: ""
draft: false
featured: false
partner: true
---

본문은 마크다운으로 씁니다. **굵게**, *기울임*, [링크](https://example.com), 표, 목록, 인용 모두 지원합니다.

[product title="상품명" price="7,970원" note="상품평 3,000개 · 로켓배송" url="https://link.coupang.com/a/XXXX" badge="추천" cta="쿠팡에서 확인"]

[pros]
- 장점 1
- 장점 2
[/pros]
[cons]
- 단점 1
- 단점 2
[/cons]

[faq q="질문입니다?"]
답변입니다. 굵게 같은 인라인 마크다운도 됩니다.
[/faq]

[callout type="tip" title="알아두면 좋은 팁"]
짧은 팁 문단.
[/callout]
```

| 필드 | 설명 |
| --- | --- |
| `title` | 글 제목 (없으면 slug가 제목이 됨) |
| `description` | 메타 설명·카드 요약. 없으면 본문에서 자동 추출 |
| `date` / `updated` | `YYYY-MM-DD`. 없으면 파일 수정일 |
| `category` | `config.php`의 categories 키 (`living`, `kitchen`, `appliances`, `interior`, `baby`) |
| `tags` | `["태그1", "태그2"]` 또는 `태그1, 태그2` |
| `image` | 대표 이미지 URL 또는 `/assets/…` (비우면 기본 OG 이미지 사용) |
| `draft` | `true`면 목록·sitemap·RSS에서 숨기고 404. `published: false`도 같은 뜻 |
| `featured` | `true`면 홈 1페이지 상단 ‘에디터 픽’으로 |
| `partner` | `true`면 대가성 배너 강제 표시 (쿠팡 링크가 있으면 이 값 없이도 자동 감지) |

**숏코드**

| 숏코드 | 용도 |
| --- | --- |
| `[product title="" price="" note="" url="" badge="" cta="" image=""]` | 쿠팡 상품 카드. `url`이 쿠팡 링크면 자동으로 `rel="sponsored …"` + 상단 대가성 배너 표시. `url="#coupang-link-placeholder"` 또는 빈값이면 링크 없는 ‘준비 중’ 카드(배너 없음) |
| `[pros] … [/pros]` + 바로 이어서 `[cons] … [/cons]` | 장점/단점 2단 박스 (하나만 써도 단독 박스로 표시) |
| `[faq q="질문"]답변[/faq]` | FAQ 토글(`<details>`) + FAQPage JSON-LD 자동 포함 |
| `[callout type="tip|info|warn" title="제목"]내용[/callout]` | 강조 박스 |

**마크다운 지원**: 제목(`##`, `###`), 문단(줄바꿈은 `<br>`), **굵게**, *기울임*, ~~취소선~~, `인라인 코드`, [링크](url), ![이미지](url), 글머리/번호 목록, 인용(`>`), 표(`| a | b |`), 구분선(`---`). **원문 HTML은 전부 이스케이프**되어 `<script>` 같은 태그가 그대로 실행되지 않습니다.

### 7-2. 자동 발행 API (`api/publish.php`)

기본은 **비활성**입니다. `config.php`에서 아래처럼 바꿉니다.

```php
'api' => array(
    'enabled' => true,
    'token'   => '여기에_32자_이상_임의_문자열',   // 예: openssl rand -hex 32 결과
),
```

- 토큰이 비어 있거나 `enabled`가 `false`면 **항상 403**
- `Authorization: Bearer <token>`이 틀리면 **401**
- POST 이외 메서드는 **405**

**요청 예시**

```bash
curl -X POST https://pick.ulmo.kr/api/publish.php \
  -H "Authorization: Bearer 여기에_토큰" \
  -H "Content-Type: application/json" \
  --data @post.json
```

`post.json`

```json
{
  "slug": "hotpack-restock-note",
  "title": "핫팩 재입고 정리 — 12월 마지막 주 가격",
  "content": "## 이번 주 가격\n\n본문 마크다운…\n\n[product title=\"코멧 핫팩 100g 30개\" price=\"7,970원\" url=\"https://link.coupang.com/a/jLOALHzLUG\"]",
  "description": "검색에 보일 요약",
  "date": "2026-12-30",
  "updated": "2026-12-30",
  "category": "living",
  "tags": ["핫팩", "가격"],
  "draft": true,
  "featured": false
}
```

**응답 예시 (신규 201 / 갱신 200)**

```json
{"ok":true,"status":"created","slug":"hotpack-restock-note","url":"https://pick.ulmo.kr/post/hotpack-restock-note","draft":true,"category":"living","date":"2026-12-30","updated_at":"2026-12-30","file":"content/posts/hotpack-restock-note.md"}
```

- 같은 `slug`로 다시 보내면 **갱신**(덮어쓰기)됩니다. 보내지 않은 필드는 기존 값 유지(신규는 기본값). 단, `partner`는 보내지 않으면 **본문의 쿠팡 링크 유무로 자동 결정**됩니다(쿠팡 링크가 없어지면 고지 배너도 사라짐 — 강제로 켜려면 `"partner": true`).
- `description`을 생략하면 본문에서 150자 자동 추출합니다.
- 파일은 `content/posts/{slug}.md` **안에만** 씁니다. slug 검증 실패 시 422.
- `draft: true`로 먼저 올리고 확인한 뒤 `draft: false`로 다시 보내 공개하는 흐름을 권장합니다.
- 토큰이 유출되면 `config.php`에서 새 토큰으로 교체하세요.

### 7-3. 노션 자동화 연동 (향후)

노션 `대기` 글을 스케줄 작업이 읽어 이 API로 넘기면, 지금의 네이버 블로그 파이프라인과 같은 방식으로 운영할 수 있습니다.

1. 노션 DB에서 상태가 `대기`인 행을 읽습니다.
2. JSON으로 변환해 `POST /api/publish.php` (처음에는 `draft: true` 권장)
3. 필드 매핑 예

| 노션 속성 | API 필드 |
| --- | --- |
| 제목 | `title` |
| 슬러그(없으면 영문 키워드+날짜로 생성) | `slug` |
| 본문 페이지 | `content` |
| 카테고리(생활용품·주방·가전·집수리·육아) | `category` (`living`·`kitchen`·`appliances`·`interior`·`baby`) |
| 태그 | `tags` |
| 상태 `대기/공개` | `draft: true/false` |

- 노션 본문에 쿠팡 링크를 넣을 때는 **반드시 파트너스 단축 링크**만. 확정 링크가 없으면 `#coupang-link-placeholder`로 두면 ‘준비 중’ 카드가 되고 대가성 배너는 붙지 않습니다.
- 한글 제목 그대로는 slug가 될 수 없으니(영문 소문자·숫자·하이픈만), `YYYYMMDD-키워드` 형태의 영문 slug를 자동 생성하는 규칙을 두세요.

---

## 8. 배포 후 점검 체크리스트

| 주소 | 기대 결과 |
| --- | --- |
| `https://pick.ulmo.kr/` | 200 · 홈(에디터 픽 + 최신 글 + 카테고리 칩 + 검색) |
| `/post/comet-hotpack-100g-30-review` | 200 · 본문 최상단 주황 고지 배너 · 상품 카드 버튼 `rel="sponsored nofollow noopener noreferrer"` |
| `/post/front-door-draft-curtain-check` | 200 · 고지 배너 · 상품 카드 |
| `/post/stainless-dish-rack-2tier-guide` | **404** (`draft: true`라서 숨김) |
| `/category/living` | 200 · 해당 카테고리 글 |
| `/category/interior` | 200 |
| `/category/없는카테고리` | 404 |
| `/?q=핫팩` | 200 · 검색 결과 |
| `/?q=zzzz` | 200 · “검색 결과가 없습니다” |
| `/about`, `/privacy` | 200 |
| `/sitemap.xml` | 200 · XML · 공개 글·카테고리·about·privacy 포함 (초안 글은 없음) |
| `/robots.txt` | 200 · `Sitemap: https://pick.ulmo.kr/sitemap.xml` |
| `/rss.xml` | 200 · RSS 2.0 |
| `/없는주소` | 404 |
| `/config.php` | 403 |
| `/content/posts/comet-hotpack-100g-30-review.md` | 403 |
| `/includes/parser.php` | 403 |
| `/post/..%2f..%2fconfig.php`, `/post/%2e%2e%2fconfig` | 404 |
| `/api/publish.php` (GET) | 405 |
| `/api/publish.php` (POST, 토큰 없음) | 403 (`api_disabled`) |
| `/assets/style.css` | 200 · `text/css` |
| `http://pick.ulmo.kr/` (HTTPS 켠 뒤) | 301 → `https://` |

---

## 9. 문제 해결

| 증상 | 원인·해결 |
| --- | --- |
| 모든 페이지 500 오류 | `.htaccess` 지시어가 호스팅에서 막힌 경우. `mod_headers`/`mod_expires` 블록을 통째로 주석 처리하거나 카페24에 문의. `Options -Indexes`가 막히면 `Options` 줄을 지우세요. |
| 모든 주소가 404 | ① `.htaccess` 미업로드(숨김 파일) ② `mod_rewrite` 꺼짐 ③ `RewriteBase /`가 문서 루트와 불일치. 파일 매니저에서 `.htaccess` 존재 확인. |
| 홈은 뜨는데 CSS·이미지 없음 | `assets/` 폴더가 문서 루트 바로 아래 있는지 확인. `https://pick.ulmo.kr/assets/style.css` 직접 열기. |
| 한글 깨짐 | 파일을 UTF-8(BOM 없음)로 저장. FTP 전송 모드를 **바이너리**로. |
| 글이 404 | ① 슬러그 규칙 위반(대문자·한글·공백) ② `draft: true` ③ 확장자 `.md` 아님 ④ 파일명과 URL 불일치. |
| 수정했는데 화면이 그대로 | 브라우저 캐시. 강력 새로고침. CSS를 바꿨으면 `includes/templates/layout.php`의 `style.css?v=1.0.0` 버전을 올리세요. |
| API 403 | `config.php`의 `api.enabled`가 `true`이고 `api.token`이 비어 있지 않은지 확인. |
| API 401 | `Authorization: Bearer <토큰>` 헤더 확인. `.htaccess`의 `E=HTTP_AUTHORIZATION` 줄이 있는지 확인. |
| API 500 `storage_not_writable` | `content/posts` 권한을 `775`로. |
| 오류 내용이 안 보임 | 카페24 호스팅 관리의 오류 로그(에러 로그) 확인. `config.php`는 `display_errors`를 켜지 않아도 됩니다. |

---

## 10. 파일 구조

```
pick-ulmo-kr/
├── index.php                     # 단일 프론트 컨트롤러 (라우팅·메타·JSON-LD)
├── config.php                    # 사이트 설정 (웹 접근 차단)
├── .htaccess                     # 클린 URL · HTTPS 리다이렉트(주석) · 차단 · 보안 헤더 · 캐시/압축
├── api/
│   └── publish.php               # 토큰 인증 자동 발행 API (기본 비활성)
├── includes/
│   ├── .htaccess                 # 직접 접근 차단
│   ├── parser.php                # 프론트매터 + 안전 마크다운 + 숏코드
│   ├── posts.php                 # 글 로딩·정렬·필터·관련 글·sitemap/robots/rss
│   └── templates/
│       ├── layout.php            # 문서 셸·헤더·푸터·카드·페이지네이션
│       ├── home.php              # 홈·카테고리·검색
│       ├── post.php              # 글 상세 (+ 고지 배너)
│       ├── page.php              # /about, /privacy
│       └── 404.php               # 404
├── assets/
│   ├── .htaccess
│   ├── style.css                 # 단일 경량 CSS (외부 요청 0)
│   ├── favicon.svg
│   └── og-default.png            # 기본 OG 이미지 1200×630
├── content/
│   ├── .htaccess                 # 직접 접근 차단
│   ├── posts/
│   │   ├── comet-hotpack-100g-30-review.md   # 공개 · 실링크
│   │   ├── front-door-draft-curtain-check.md # 공개 · 실링크
│   │   └── stainless-dish-rack-2tier-guide.md# 초안(draft) · placeholder
│   └── pages/
│       ├── about.md
│       └── privacy.md
├── DEPLOY.md                     # 이 문서
└── README.md
```

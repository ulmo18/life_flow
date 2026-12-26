# 전송 보안과 브라우저 응답 설정

## 세션 ID 보호

모든 PHP 진입점에서 세션 시작 전 strict mode와 쿠키 전용 세션을 설정한다. 서버가 발급하지 않은 세션 ID와 URL의 세션 ID는 사용하지 않고 새 ID를 발급한다. 이미 발급된 세션은 유지하며 로그인 시 기존의 세션 ID 재발급을 계속 사용한다. `LIFEFLOW_HTTP_SECURITY_TEST=1 php tests/http_session_strict_mode.php`는 로컬 HTTP에서 일반 로그인과 Google 직접 진입점의 미발급 ID 거부, 정상 세션 유지, 쿠키 속성을 확인한다. 실제 운영 서버와 Google 인증 완료는 별도 검증이 필요하다.

## 로그인 유지 토큰

자동 로그인은 기존 토큰을 검증한 뒤 DB 트랜잭션에서 해당 토큰을 한 번만 소비하고 새 토큰을 저장한 경우에만 세션을 인증한다. 만료·잘못된 검증값·비활성 계정·세션 버전 변경을 거부하며 교체 실패는 토큰 소비를 롤백한다. 틀린 검증값만으로 다른 기기의 토큰을 삭제하지 않는다. 동시에 같은 토큰이 도착하면 한 요청만 인증하고, 나머지 응답이 성공한 요청의 새 쿠키를 지우지 않도록 이미 소비된 토큰의 쿠키를 지우지 않는다. 따라서 오래된 쿠키는 만료까지 남을 수 있지만 인증에는 사용할 수 없다.

`tests/remember_token_rotation.php`는 SQLite와 명시적으로 지정한 MySQL 테스트 DB에서 검증·재사용·만료·충돌 롤백을 확인한다. `tests/http_remember_rotation.php`는 로컬 MySQL과 Apache에서 같은 쿠키의 동시 요청 및 교체된 쿠키를 확인한다. MySQL 테스트에는 `LIFEFLOW_ROTATION_TEST_MYSQL=1`과 정확한 테스트 DB 이름의 `LIFEFLOW_HTTP_TEST_DATABASE`가 필요하며 운영 DB에서 실행하지 않는다. 테스트 계정은 종료 시 비활성화한다.

## 오류 로그의 개인정보

일정·회고·루틴·목표·반복 할 일·인증 등에서 직접 처리한 예외는 원문 대신 오류 영역과 데이터베이스 오류의 유효한 SQLSTATE만 기록한다. 처리되지 않은 PHP 예외에도 일반 오류 응답과 정제된 로그를 사용한다. `tests/security_log_redaction.php`는 테스트용 개인정보 문자열이 포함된 DB 예외와 미처리 예외가 로그 및 응답에 노출되지 않는지 확인한다.

Docker의 Apache 설정(`docker/apache-site.conf`)은 접근 로그에 원래 요청 경로·메서드·상태와 응답 크기를 남기되 쿼리 문자열, Referer 및 User-Agent를 기록하지 않는다. 변경 사항은 이미 실행 중인 컨테이너에는 자동 적용되지 않으며 이미지를 다시 빌드하고 컨테이너를 교체해야 한다. 로그에 남는 IP 주소와 URL 경로 역시 개인정보를 포함할 수 있으므로 접근 권한과 보존 기간을 설정한다.

`.dockerignore`는 실제 `.env`, Git 이력, 저장된 로그와 SQLite DB를 새 이미지의 빌드 문맥에서 제외한다. Compose 개발 환경은 프로젝트 폴더를 마운트하므로 로컬 `.env`를 계속 사용한다. 이미지만 별도로 실행할 때는 애플리케이션이 요구하는 `.env`를 런타임에 안전하게 마운트해야 하며, 환경 변수를 전달하는 것만으로는 현재 bootstrap의 파일 요구를 충족하지 못한다. 이미 빌드한 이미지의 복사본은 이 설정으로 소급 제거되지 않는다.

이 조치가 기존 로그를 삭제하거나 모든 PHP 경고와 서버 로그를 정제하지는 않는다. 별도 운영 웹 서버·프록시와 Apache 오류 로그는 영향을 받지 않으므로 쿼리 문자열과 인증 정보가 기록되는지 독립적으로 점검해야 한다. PHP 시작 오류, 외부 서비스 및 기존 로그도 운영 환경에서 별도로 점검한다.

## 웹 루트에 잘못 놓인 파일

Apache용 `.htaccess`는 `.env` 계열과 일반적인 DB 덤프·로그·백업 파일, Git/SVN/Mercurial 내부 경로를 차단한다. 웹 루트 밖에 비밀 파일을 두는 것이 우선이며 모든 가능한 파일명을 차단하는 것은 아니다. 이 규칙은 Apache에서 해당 `.htaccess`와 `AllowOverride`가 활성화된 경우에만 동작한다. 다른 서버나 배포 경로에는 동등한 차단 설정과 직접 확인이 필요하다. `LIFEFLOW_PUBLIC_FILE_TEST=1 php tests/http_public_file_protection.php`는 테스트 서버의 로컬 공개 폴더에 무해한 임시 파일을 만들고 403 및 정상 페이지·정적 파일 응답을 확인한 후 삭제한다. 운영 서버에서 실행하지 않는다.

## 발행 회고 기록 격리

발행 회고의 계획, 실제 일정, 루틴, 메모, 목표 관련 스냅샷은 조회할 때 회고 ID와 요청자의 사용자 ID를 함께 검사한다. `tests/retrospect_snapshot_ownership.php`는 각 유형에 대해 소유자는 조회하고 다른 계정은 조회할 수 없는지 확인한다. 이는 전체 기능의 계정 간 접근 검증을 완료했다는 뜻은 아니다.

## 일정 및 메모 계정 격리 테스트

`tests/calendar_memo_ownership.php`는 격리된 메모리 SQLite 데이터베이스에서 두 계정을 만든다. 다른 계정의 실제 일정 조회·수정·시간 변경·태그 변경·삭제·계획 전환과 할 일 및 계획 블록 연결을 거부하는지, 메모 조회·수정·삭제·복원·휴지통 비우기가 계정별로 분리되는지 확인한다. 대상의 원래 데이터와 정상 소유자의 메모 복원도 확인한다. `tests/saved_locations.php`는 일정 위치의 소유권과 저장 실패 롤백을 별도로 확인한다. 이 테스트들은 저장소 계층의 특정 사례에 한정되며 MySQL, 실제 HTTP 요청 및 모든 엔드포인트의 격리 검증을 대체하지 않는다.

`tests/http_calendar_memo_ownership.php`는 명시적으로 지정한 MySQL 테스트 DB와 컨테이너 로컬 HTTP 서버에서 두 임시 계정의 일정·메모 조회 및 일부 변경 차단, 소유자 삭제, 여러 메뉴의 JSON API에 대한 CSRF 거부를 검사한다. `LIFEFLOW_HTTP_SECURITY_TEST=1`과 실제 설정된 테스트 DB 이름을 정확히 지정한 `LIFEFLOW_HTTP_TEST_DATABASE`가 있어야 실행되며 운영 DB에서 실행하지 않는다. 테스트 종료 시 임시 계정은 비활성화하고 쿠키 파일은 삭제하지만 테스트 기록은 DB에 남는다. 일정·할 일·루틴·회고·목표·반복 할 일·태그·설정의 JSON API는 잘못된 CSRF 요청에 표준 HTTP 403을 반환하며 기존 오류 메시지를 유지한다. 일반 폼은 기존 오류 안내와 리디렉션을 유지한다.

애플리케이션 응답에는 `nosniff`, 프레임 삽입 차단, 제한된 리퍼러 정책과 `no-store`가 적용된다. CSP는 프레임 삽입, base URL, 폼 전송 대상만 제한한다. 지도 SDK와 기존 인라인 코드가 있으므로 스크립트 제한이나 완전한 XSS 방어가 적용된 것은 아니다. 정적 파일과 웹 서버 자체의 오류 응답에도 필요한 헤더를 적용하려면 웹 서버 설정을 별도로 확인한다.

운영 환경에서는 HTTPS를 웹 서버 또는 로드밸런서에서 종료하고 HTTP 요청을 HTTPS로 전환한다. PHP의 시작 오류를 포함한 오류 내용은 사용자에게 노출되지 않도록 운영 서버의 PHP 설정도 확인한다. 애플리케이션 설정은 `.env` 또는 환경 변수에서 관리한다.

- `APP_REQUIRE_HTTPS=1`: 안전한 요청으로 판별되지 않은 요청을 거부한다. 기본값은 로컬 개발을 위해 `0`이다.
- `APP_TRUSTED_PROXIES`: TLS를 종료하는 신뢰 가능한 프록시의 **정확한 IP 주소**를 쉼표로 구분한다. CIDR은 지원하지 않는다. 해당 주소에서 온 `X-Forwarded-Proto: https`만 인정한다. 프록시는 클라이언트가 보낸 같은 헤더를 제거하고 직접 덮어써야 하며, 외부에서 PHP 서버에 직접 접속하지 못하게 해야 한다.
- `APP_ENABLE_HSTS=1`: HTTPS 응답에 1년 HSTS를 추가한다. 기본값은 `0`이며 HTTPS와 인증서 갱신, 모든 필요한 접근 경로를 검증한 뒤에만 활성화한다. 브라우저에 저장된 HSTS는 즉시 되돌릴 수 없다.

HTTPS 요청의 세션 및 로그인 유지 쿠키에는 Secure가 적용된다. 신뢰 프록시와 HTTPS 설정을 바꾼 뒤에는 로그인, 자동 로그인, 로그아웃 및 Google 로그인과 지도 기능을 실제 배포 경로에서 확인한다. Android WebView와 외부 연동도 별도 확인이 필요하다. 로그인 제한의 IP 기준은 별도의 서버 측 IP 설정이 없다면 프록시 주소일 수 있으므로 운영 구성에 맞게 확인한다.

## 로그인 화면에서 배포 버전 확인

GitHub Actions가 Cafe24에 업로드할 커밋을 `config/deploy-version.php`에 기록한다. 일반 `/login`의 하단 저작권 문구 옆에 `version <커밋 앞 12자리>`를 옅은 글씨로 표시한다. 이 표시는 누구나 확인할 수 있으며 확인 코드나 환경 변수 설정은 필요 없다. 버전 파일이 없으면 표시를 생략한다.

배포 후 운영 로그인 화면의 버전을 성공한 GitHub Actions 배포의 커밋과 대조한다. 개발 환경에서 확인하려면 로컬 `config/deploy-version.php`에 `<?php return ['commit' => '1234567890abcdef'];`처럼 기록하고 `http://localhost:8080/login`을 연다. 로컬 버전 파일은 Git에서 제외한다.

## Google 계정 연결

Cafe24 웹 루트가 프로젝트가 배포된 `/www`인 경우 루트 `.htaccess`가 `/assets/…`와 `/auth/google/login.php`를 `public/`의 해당 파일로 내부 연결한다. 웹 루트가 `public/`인 환경에서는 파일이 기존 공개 주소에서 직접 제공된다. 배포 후 `/assets/css/app.css`의 HTTP 200 및 CSS 응답과 Google 로그인 시작 주소의 리디렉션을 확인한다.

운영 서버의 `/www/.env`에 `GOOGLE_REDIRECT_URI=https://ulmo.kr/auth/google/callback`을 설정하고 Google Cloud OAuth 클라이언트의 승인된 리디렉션 URI에 같은 주소를 등록한다. FTP 워크플로는 `.env`를 배포에서 제외하므로 로컬 개발 설정과 운영 설정을 각각 관리한다.

Google 토큰 교환과 사용자 정보 조회에는 웹 PHP의 cURL 확장을 사용한다. Cafe24에서 기본적으로 꺼져 있는 `allow_url_fopen` 설정은 그대로 둔다. 배포 후 새 브라우저 세션에서 Google 로그인을 시작해 계정 선택 후 하루흐름으로 돌아와 로그인이 완료되는지 확인한다. [카페24 웹호스팅 설정 안내](https://help.cafe24.com/faq/web-hosting/introduce/setup-management/php_allow_url_fopen_setting_change)

`Google 사용자 정보를 가져오지 못했습니다.`가 표시되면 앱의 `storage/logs/php-error.log`에서 같은 시각의 `[google_oauth]` 줄을 확인한다. `PHP cURL unavailable`이면 운영 웹 PHP의 cURL 확장을 확인한다. `token endpoint` 또는 `userinfo endpoint`의 `cURL error`는 숫자 코드로 연결이나 인증서 문제를 확인한다. `token endpoint HTTP 401 (invalid_client)` 등 클라이언트 오류는 운영 클라이언트 ID와 시크릿이 같은 OAuth 클라이언트에 속하는지 확인한다. `invalid_grant`는 새 로그인 시도에서도 반복되는지와 콜백 주소가 일치하는지 확인한다. 로그인 코드, 토큰, 시크릿, 응답 본문은 기록하지 않는다.

이미 연결된 Google 계정은 provider 사용자 ID로 로그인한다. 새 Google 계정의 이메일이 기존 계정과 같더라도 자동으로 연결하거나 로그인하지 않으며, 기존 로그인 방법을 안내한다. 기존 계정에 Google 로그인을 명시적으로 연결하는 기능은 아직 제공하지 않는다. 과거 자동 연결을 일괄 해제하지 않으므로 기존 연결의 신뢰성을 별도로 점검해야 한다. `tests/google_account_linking.php`는 콜백 의존성을 대체해 동일 이메일·비활성·신규·기존 연결 분기를 확인하며 실제 Google 인증은 확인하지 않는다.

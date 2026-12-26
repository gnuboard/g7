# 그누보드7 설치 가이드

그누보드7(G7)을 설치하는 방법을 안내합니다.

---

## 시스템 요구사항

| 항목 | 요구사항 |
|------|---------|
| **PHP** | 8.2 이상 (필수 확장 16개 포함 — 기능별 선택 확장은 별도) |
| **데이터베이스** | MySQL 8.0+ 또는 MariaDB 10.3+ (utf8mb4) |
| **Composer** | 2.x |
| **Redis** | 6.0+ (프로덕션 권장, 선택) |

> 상세 요구사항은 [docs/requirements.md](docs/requirements.md)를 참조하세요.

---

## 방법 1: 웹 서버에서 바로 구동

Apache, Nginx 등 웹 서버가 이미 구동 중인 환경에서 설치합니다.

### 1단계: 소스 코드 다운로드

웹 서버의 루트 디렉토리(또는 원하는 위치)에서 실행합니다.

```bash
git clone https://github.com/gnuboard/g7.git
```

### 2단계: 웹 서버 설정

웹 서버의 DocumentRoot(또는 Virtual Host)를 `g7/public` 디렉토리로 설정합니다.

**Apache 예시** (Virtual Host):

```apache
<VirtualHost *:80>
    ServerName example.com
    DocumentRoot /var/www/g7/public

    <Directory /var/www/g7/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

**Apache + mod_fcgid 환경 추가 설정** (PHP 8.5 NTS Windows 등 mod_php 미제공 빌드):

`fcgid.conf` 에 다음 1줄을 추가 후 Apache 재시작. 미설정 시 mod_fcgid 의 default 64KB 출력 버퍼가 인스톨러 SSE 스트림과 폴링 응답을 스크립트 종료 시점까지 보관하여 설치 진행 상황이 화면에 실시간 반영되지 않는다.

```apache
FcgidOutputBufferSize 0
```

**Nginx 예시**:

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/g7/public;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

#### 정적 파일 최적화 블록을 함께 쓰는 경우

아래처럼 확장자로 캐시 규칙을 거는 블록(aaPanel · CyberPanel · Plesk 기본 템플릿에
포함되어 있습니다)을 함께 사용한다면 주의가 필요합니다.

```nginx
location ~* \.(js|css|json|png|jpg|svg|woff2?)$ {
    expires max;
    access_log off;
}
```

nginx 는 **정규식 location 을 프리픽스 location(`location /`)보다 먼저** 매칭합니다.
G7 은 일부 동적 엔드포인트에 `.js` · `.css` · `.json` 확장자를 쓰므로, 위 블록 안에
PHP 핸들러가 없으면 그 요청들이 `try_files ... /index.php` 폴백에 닿지 못하고
nginx 가 직접 파일을 찾다가 404 를 반환합니다. 증상은 **모든 페이지가 백지**입니다.

해결 방법은 두 가지이며, 아무것도 하지 않아도 G7 이 스스로 복구합니다.

1. **그대로 두기** — 브라우저가 자산 로드 실패를 감지하면 확장자 없는 주소로 자동
   전환합니다. 설치 마법사도 설치 시점에 이를 감지해 설정에 반영합니다.
   설치 후 확정하려면 `php artisan g7:asset-url-mode extensionless` 를 실행하거나
   관리자 > 환경설정 > 일반에서 "자산 파일 주소 방식" 을 변경하세요.
   (검색엔진 봇은 JavaScript 를 실행하지 않으므로, SEO 를 쓴다면 이 확정을 권장합니다.)

2. **`/api/` 를 정규식 블록보다 우선시키기** — `^~` 는 정규식 location 보다 우선하므로
   아래 블록을 추가하면 `/api/` 요청이 항상 PHP 로 갑니다. 확장자 기반 캐시 최적화를
   정적 파일에만 그대로 유지할 수 있습니다.

```nginx
location ^~ /api/ {
    try_files $uri $uri/ /index.php?$query_string;
}
```

서버가 동적 응답을 가로채는지는 아래 두 요청을 비교해 확인할 수 있습니다.
첫 번째만 실패하면 가로채는 것입니다.

```bash
curl -i https://example.com/api/system/asset-probe.js
curl -i https://example.com/api/system/asset-probe
```

### 3단계: 설치 마법사 실행

브라우저에서 접속합니다.

```
http://도메인/install
```

설치 마법사의 안내에 따라 DB 정보 입력 및 관리자 계정을 생성합니다.

---

## 방법 2: 로컬 개발 서버 (PHP 내장 서버)

로컬 환경에서 개발/테스트 목적으로 빠르게 구동합니다.

### 1단계: 소스 코드 다운로드

```bash
git clone https://github.com/gnuboard/g7.git
```

### 2단계: 프로젝트 디렉토리로 이동

```bash
cd g7
```

### 3단계: Composer 의존성 설치 (선택)

```bash
composer install --no-dev --optimize-autoloader
```

> 이 단계는 생략해도 됩니다 — `vendor/` 가 없으면 설치 마법사가 운영용 구성(`--no-dev`)으로 자동 설치합니다.
>
> 개발용 패키지가 포함되는 `composer install`(옵션 없음)의 결과를 운영 사이트에 그대로 쓰지 마세요. 이미 그렇게 설치했다면 위 명령을 한 번 더 실행하면 개발용 패키지만 제거됩니다.

### 4단계: 환경 설정 파일 생성

```bash
cp .env.example .env
```

### 5단계: 개발 서버 실행

```bash
php artisan serve
```

### 6단계: 설치 마법사 실행

브라우저에서 접속합니다.

```
http://localhost:8000/install
```

설치 마법사의 안내에 따라 DB 정보 입력 및 관리자 계정을 생성합니다.

---

## 방법 3: ZIP 파일 다운로드

Git이 설치되지 않은 환경에서 설치합니다.

### 1단계: GitHub 접속

브라우저에서 아래 주소로 접속합니다.

```
https://github.com/gnuboard/g7
```

### 2단계: 릴리스 다운로드

1. 페이지 우측의 **Releases** 섹션을 클릭합니다.
2. 최신 릴리스를 선택합니다.
3. 하단의 **Source code (zip)** 을 다운로드합니다.

### 3단계: 압축 해제

다운로드한 ZIP 파일을 원하는 위치에 압축 해제합니다.

### 4단계: Composer 의존성 설치 (선택)

터미널에서 압축 해제된 디렉토리로 이동한 후 실행합니다. 이 단계는 생략해도 됩니다 — `vendor/` 가 없으면 설치 마법사가 운영용 구성(`--no-dev`)으로 자동 설치합니다.

```bash
cd g7-버전명
composer install --no-dev --optimize-autoloader
```

> 개발용 패키지가 포함되는 `composer install`(옵션 없음)의 결과를 운영 사이트에 그대로 쓰지 마세요. 이미 그렇게 설치했다면 위 명령을 한 번 더 실행하면 개발용 패키지만 제거됩니다.

### 5단계: 환경 설정 파일 생성

```bash
cp .env.example .env
```

### 6단계: 설치 진행

환경에 따라 선택합니다.

**웹 서버가 있는 경우:**

- DocumentRoot를 `public` 디렉토리로 설정한 후 브라우저에서 `http://도메인/install` 접속

**로컬에서 구동하는 경우:**

```bash
php artisan serve
```

브라우저에서 `http://localhost:8000/install` 접속

설치 마법사의 안내에 따라 DB 정보 입력 및 관리자 계정을 생성합니다.

---

## 방법 4: 공유 호스팅

Composer 실행이 불가능한 공유 호스팅 환경에서의 설치 방법입니다. 배포 압축 파일에 동봉된 의존성 묶음([Vendor 번들 시스템](docs/extension/vendor-bundle.md))으로 Composer 없이 의존성을 배치합니다.

### 설치를 확인한 호스팅

| 호스팅 | 요금제 | 결과 |
|--------|--------|------|
| 닷홈 | 1.5G 웹호스팅 | 설치 성공 — 서버 명령(`exec`·`proc_open`·`shell_exec`)이 막힌 환경, [방법 6](#방법-6-cli-없는-호스팅) |
| 닷홈 | 무료호스팅 | **설치 불가** — PHP `zip` 확장(`ZipArchive`)을 지원하지 않아 의존성 묶음을 풀 수 없습니다 |
| 가비아 | 웹호스팅 리눅스(PHP) 베이직 | 설치 성공 |
| Cafe24 | 뉴아우토반 호스팅 일반형 | 설치 성공 — SSH 사용, 아래 [Cafe24](#cafe24) 절차 |

요금제 이름·사양은 확인 당시 기준입니다. 같은 업체라도 요금제마다 PHP 확장 구성이 다를 수 있으니, 요금제를 고르기 전에 PHP `zip` 확장이 켜져 있는지 확인합니다.

### 내 계정에 맞는 절차

| 계정에서 쓸 수 있는 것 | 따라갈 절차 |
|------------------------|-------------|
| SSH 접속과 PHP 명령줄 | 아래 [Cafe24](#cafe24) 절차 — 다른 업체도 같은 순서로 진행합니다. 웹 루트 이름은 업체마다 다릅니다(`www`·`public_html` 등) |
| 서버 명령을 쓸 수 없음 (설치 2단계 「실행 방식」이 **CLI 없이 설치합니다**) | [방법 6: CLI 없는 호스팅](#방법-6-cli-없는-호스팅) |
| FTP 만 있음 | [방법 8: FTP 만 있는 호스팅](#방법-8-ftp-만-있는-호스팅--브라우저로-압축-풀기) 으로 올린 뒤 방법 6 |
| 문서 루트를 `public/` 으로 바꿀 수 없음 | [방법 7: 문서 루트 고정](#방법-7-문서-루트-고정--심볼릭-링크-불가-호스팅) 의 배치 |

### 메모리 한도가 작은 호스팅

PHP 메모리 한도(`memory_limit`)가 256M 이하인 호스팅에서도 손으로 한도를 올리지 않고 설치할 수 있습니다(7.2.3).

- **한도를 자동으로 올립니다** — 템플릿·모듈·플러그인의 화면(레이아웃)을 등록하기 직전에 PHP 메모리 한도를 512M 까지 올립니다. 올리기만 하고, 호스팅이 한도를 잠가 두었으면 바꾸지 않습니다.
- **번들 확장은 변환을 건너뛸 수 있습니다** — 한도를 올리지 못했거나 남은 실행 시간이 모자라면, 함께 배포된 번들 확장은 화면 소스(`.g7.html`)를 변환하지 않고 함께 들어 있는 `.json` 으로 등록합니다. 등록되는 화면은 같고 설치 시간이 크게 줄어듭니다. 결과 창·명령 출력에 안내 한 줄이 나오고 활동 로그에 남습니다.
  - 대상: 확장 파일이 번들 원본과 같고 모든 `.g7.html` 에 짝 `.json` 이 있을 때만입니다. 직접 고친 확장·번들이 아닌 확장은 그대로 변환·검사합니다.
  - `.env` 에 `LAYOUT_INSTALL_SOURCE` 를 적었거나(값이 `auto` 여도) 명령에 `--layout-source` 를 주면 자동으로 바꾸지 않습니다 — 적은 값이 이깁니다.
- **그래도 모자라면 멈추고 알립니다** — 한도를 올리지 못했고 남은 메모리가 필요 추정보다 작으면, 중간에 죽지 않고 「메모리가 부족합니다 (메모리 한도 …, 남은 메모리 …, 필요 추정 …)」 오류로 멈춥니다. 이때는 터미널에서 `php -d memory_limit=512M artisan template:install <식별자>` 처럼 한도를 올려 실행하거나, 호스팅 제어판의 PHP 메모리 한도를 512M 이상으로 올린 뒤 다시 시도합니다.

### Cafe24

#### 검증 환경

본 가이드는 Cafe24 [**뉴아우토반 호스팅 일반형**](https://hosting.cafe24.com/?controller=new_product_page&page=newautobahn) 요금제를 기준으로 합니다. 동일 계열의 상위 요금제(비즈니스형 등)는 더 넉넉한 리소스를 제공하므로 그대로 적용 가능합니다.

| 항목 | 일반형 사양 |
|------|-------------|
| 월 요금 | 1,500원 (할인가 1,350원) |
| 웹 용량 | 1.4GB (FullSSD) |
| 트래픽 | 4GB/일 (약 120GB/월) |
| DB | MariaDB 10.x (InnoDB), 서버 공간 내 무제한 |
| PHP | 8.4 / 8.2 / 7.4 (Rocky OS 기준) |
| 접속 | FTP / SFTP / SSH 지원 |

> 웹 용량 1.4GB 는 G7 코어 + 기본 확장 설치에 충분하지만, 업로드 파일이 많아질 경우 더 큰 요금제를 권장합니다.

#### 사전 준비

- SSH 접속이 허용된 Cafe24 호스팅 계정 (일반형 이상)
- SFTP 클라이언트 (FileZilla, WinSCP, Cyberduck 등)
- Cafe24 관리자 페이지에서 PHP 버전을 **8.2 또는 8.4**로 설정
- Cafe24 관리자 페이지에서 생성한 MariaDB DB (utf8mb4)

#### 1단계: GitHub Release에서 배포 패키지 다운로드

[https://github.com/gnuboard/g7/releases](https://github.com/gnuboard/g7/releases) 접속하여 최신 릴리스의 **Assets** 섹션에서 배포 패키지를 다운로드합니다.

#### 2단계: SFTP로 ZIP 파일 업로드

다운로드한 ZIP 파일을 SFTP로 홈 디렉토리 바로 아래에 업로드합니다.

```text
~/                  ← Cafe24 계정의 홈 디렉토리
├── www             ← 기존 심볼릭 링크 또는 디렉토리 (3단계에서 갱신)
└── g7-release.zip  ← 업로드한 ZIP 파일
```

#### 3단계: SSH 접속 후 압축 해제 및 심볼릭 링크 갱신

SSH 접속 후 홈 디렉토리에서 ZIP 압축 해제와 웹 루트 심볼릭 링크 갱신을 함께 진행합니다.

```bash
cd ~

# 업로드한 ZIP 압축 해제 (파일명은 실제 다운로드한 이름으로 교체)
unzip g7-release.zip

# 압축 해제 결과 확인 — 루트 디렉토리가 g7이 아니면 이름 변경
ls -la
# g7 이 이미 있는지 먼저 확인합니다 (있으면 mv 가 그 안으로 옮기므로 먼저 다른 이름으로 옮겨 두세요)
ls -ld g7
# (필요 시, <버전> 은 압축 해제된 폴더 이름) mv -T g7-<버전> g7

# ZIP 파일 정리 (선택)
rm g7-release.zip
```

압축 해제 후 디렉토리 구조는 다음과 같아야 합니다.

```text
~/
├── www             ← 기존 www (Cafe24 기본은 디렉토리) — 아래에서 링크로 교체
└── g7/
    ├── app/
    ├── bootstrap/
    ├── public/
    ├── storage/
    ├── vendor-bundle.zip
    ├── .env.example
    └── ...
```

Cafe24의 웹 루트는 홈 디렉토리 아래 `www`(심볼릭 링크 또는 디렉토리)이며, 이를 `g7/public/`으로 연결해야 합니다.

```bash
cd ~

# 기존 www 상태 확인 — 출력 첫 글자가 l 이면 심볼릭 링크, d 이면 디렉토리입니다
ls -ld www

# 기존 www 는 지우지 않고 시각을 붙인 이름으로 보관합니다 (링크·디렉토리 모두 같은 명령)
mv -T www www.bak-$(date +%Y%m%d%H%M%S)

# 새 심볼릭 링크 생성
ln -s g7/public www

# 결과 확인 (아래와 같은 형태여야 합니다 — 끝에 / 가 없습니다)
ls -ld www
# lrwxrwxrwx 1 user user 9 ... www -> g7/public
```

**주의**: `www/` 나 `rm -rf www/` 처럼 이름 끝에 `/` 를 붙이면 링크가 아니라 링크가 가리키는 대상 안을 다룹니다(지우면 대상 안의 파일이 지워집니다). Tab 자동완성은 끝에 `/` 를 붙이므로, 위 명령은 `www` 그대로 입력하세요. 보관한 `www.bak-…` 은 새 사이트가 정상 동작하는 것을 확인한 뒤 필요 없으면 지웁니다.

> 본 가이드의 모든 쉘 명령은 `cd ~` 또는 `cd ~/g7` 컨텍스트 진입 후 `./` 상대경로로 실행하므로, Cafe24 계정의 홈 디렉토리 절대경로를 몰라도 됩니다.

#### 4단계: 웹 인스톨러 실행

브라우저에서 도메인으로 접속합니다.

```text
http://도메인/install
```

설치 마법사의 각 단계를 진행합니다.

| Step | 작업 |
|------|------|
| 0. 환영 | 언어 선택 및 `storage` 권한 검증 — 권한 부족 시 인스톨러가 상대경로 기반 명령을 자동 안내 |
| 1. 라이선스 | 동의 |
| 2. 요구사항 | PHP 8.2+ 및 필수 확장 확인 + 권장 항목(OPcache · Composer 의존성 구성) 안내 |
| 3. 환경 설정 | DB 정보 + 관리자 계정 + **Vendor 설치 방식** 선택 |
| 4. 확장 선택 | 템플릿/모듈/플러그인 선택 (의존성 자동 해결) |
| 5. 설치 실행 | "설치 시작" 버튼 클릭 후 진행 상황 모니터링 |

`.env` 파일 생성과 `storage` / `bootstrap/cache` / `public/build` 쓰기 권한 부여는 인스톨러가 환경(소유자 일치 여부 등)에 맞춰 Step 0 및 이후 단계에서 자동 안내하므로, 사전 SSH 작업으로 수행할 필요 없습니다.

**Step 2 — Composer 의존성 구성 (선택 항목):**

이미 `vendor/` 가 준비되어 있으면 설치 마법사는 그것을 그대로 씁니다. 이때 그 `vendor/` 가 개발용 패키지까지 포함한 설치(`composer install`, 옵션 없음)인지 확인해 알려 줍니다.

- **운영용 구성 (개발용 패키지 없음)**: 권장 상태입니다. 조치가 필요 없습니다.
- **개발용 패키지 N개 포함**: 설치는 그대로 진행됩니다. 운영에 사용할 서버라면 설치를 마친 뒤 프로젝트 루트에서 `composer install --no-dev --optimize-autoloader` 를 한 번 실행하세요. 그대로 두면 이후 코어 업데이트가 `vendor/` 를 교체할 때 이전 패키지 목록 캐시와 어긋나 업데이트가 중단될 수 있습니다.
- **vendor 없음**: 설치 마법사가 운영용 구성으로 자동 설치하므로 조치가 필요 없습니다.

이 항목은 설치를 차단하지 않습니다.

**Step 3 — Vendor 설치 방식 선택:**

- **자동 (권장)**: 환경을 자동 감지하여 번들 모드로 폴백합니다.
- **번들 Vendor 사용**: `vendor-bundle.zip`을 명시적으로 선택합니다 (Cafe24 권장).

#### Cafe24 환경 체크리스트

설치 중 문제가 발생하면 아래 항목을 확인합니다.

- [ ] `php -v` 출력이 8.2 이상인가? (Cafe24 관리자에서 PHP 버전 변경 가능)
- [ ] `php -m` 출력에 필수 확장 16개([docs/requirements.md §1.4](docs/requirements.md#14-php-확장-모듈) — `pdo_mysql`, `mbstring`, `openssl`, `zip` 등)가 포함되어 있는가?
- [ ] `~/www`가 `g7/public`를 올바르게 가리키는가? (`ls -ld ~/www` 출력이 `www -> g7/public` 인지 확인)
- [ ] `vendor-bundle.zip`이 `~/g7/` 디렉토리에 존재하는가?
- [ ] 웹 인스톨러 Step 3에서 "Vendor 설치 방식"을 **번들 Vendor 사용** 또는 **자동**으로 선택했는가?
- [ ] DB 접속 정보(호스트/포트/계정)가 Cafe24 관리자 정보와 일치하는가?

#### Cafe24 에서 업데이트

설치 뒤 코어를 올릴 때의 절차입니다. 공유 호스팅은 명령줄의 `php` 가 관리자에서 고른 PHP 와 다르거나, 사이트 용량 한도가 디스크 여유보다 먼저 차는 경우가 있어 아래 순서로 확인합니다.

1. **실행할 PHP 확인** — `which php; php -v` 로 명령줄 PHP 판을 봅니다. 8.2 미만이면 관리자에서 고른 PHP 의 전체 경로로 실행합니다(예: `/usr/local/php84/bin/php artisan …`). 그누보드7 은 8.2 미만 PHP 로 `artisan` 을 실행하면 바로 멈추고 전체 경로로 다시 실행하라고 안내합니다. 업데이트가 띄우는 하위 작업도 같은 PHP 로 돌게 하려면 `.env` 에 `PHP_BINARY=/usr/local/php84/bin/php` 처럼 적어 둡니다. 화면과 명령이 안내하는 명령도 이 경로로 나옵니다.
2. **먼저 점검** — `php artisan core:doctor` 가 PHP 판·서명 확인 방식·새 버전 조회·공간·쓰기 권한·배치(앱 루트 위치)·지난 실패를 한 번에 보여 줍니다. 막힘(❌)이 있으면 종료 코드 1 로 끝나고, 할 일을 명령으로 안내합니다. 출력에는 비밀값이 들어가지 않으므로 질문 게시판에 그대로 붙여도 됩니다.
3. **공간 확보** — 7.2.2 기준으로 내려받는 ZIP 약 110 MB, 풀린 파일 약 318 MB, `vendor` 약 99 MB 가 들고, 백업은 업데이트 대상 전체를 복사합니다.
   - `php artisan storage:prune-leftovers --dry-run --days=0` 로 지울 수 있는 잔존물과 크기를 먼저 봅니다(`--dry-run` 을 빼면 지웁니다).
   - 사이트 용량 한도가 있는 요금제는 `.env` 에 `G7_UPDATE_DISK_BUDGET=<MB>`(요금제의 용량)를 적어 두면, 디스크 여유 대신 「한도 − 사이트 사용량」으로 판정합니다.
   - **지우면 안 되는 것**: 앱 루트(`~/g7`) 안의 `vendor`·`storage`·`.env`·`bootstrap` 등 전부. `~/www` 는 `~/g7/public` 을 가리키는 링크일 뿐이므로 `~/www` 만 보고 나머지를 지우면 사이트가 멈춥니다.
   - **지워도 되는 것**: 설치에 쓴 ZIP 원본, 앱 루트의 `vendor-bundle.zip`(설치 마법사를 다시 돌릴 때만 필요), 위 명령이 보여 주는 잔존물, 정상 업데이트 뒤의 오래된 코어 백업.
   - 공간이 모자라면 업데이트는 사이트를 바꾸기 전에 「공간이 부족합니다 — 필요 약 …, 여유 …」로 멈춥니다.
4. **7.2.1 · 7.2.2 사이트에서 7.2.3 으로 올릴 때** — 업데이트는 **지금 설치된 판의 업데이터**가 돕니다. 위 2–3 의 점검·공간 안내와 아래 정리 동작은 7.2.3 에 들어 있으므로 이번 한 번은 아래처럼 올립니다.
   - **먼저 `.env` 에 `PHP_BINARY=<PHP 8.2+ 전체 경로>`(예: `PHP_BINARY=/usr/local/php84/bin/php`)를 적습니다.** 7.2.1·7.2.2 업데이터는 업그레이드 스텝 같은 하위 작업을 이 값(기본 `php`, 곧 명령줄의 `php`)으로 띄웁니다. 명령줄 `php` 가 8.2 미만인 서버에서 비워 두면 하위 작업이 옛 PHP 로 떠 「PHP 8.2 이상이 필요합니다」로 멈춥니다. 관리자 화면으로 올릴 때도 같습니다.
   - 관리자 화면: 환경설정 > 업데이트 → 「고급 › 직접 올린 ZIP 으로 업데이트」. 서버에 `sodium` 확장이 없으면 시작할 때 「서명을 확인할 수 없음」 확인이 나오고, **미서명으로 계속** 으로 진행합니다.
   - 명령줄: `/usr/local/php84/bin/php artisan core:update --zip=<올린 ZIP 경로> --allow-unsigned`.
   - 환경설정 > 보안의 「미서명 패키지 차단」이 켜져 있으면 위 확인이 막히므로 이번 업데이트 동안만 끄고, 끝나면 다시 켭니다.
   - 실패 뒤 점검 화면에 머물면 `/usr/local/php84/bin/php artisan up` 으로 풉니다.
5. **종료 코드 75 를 받으면** — 업그레이드 스텝을 새 프로세스로 이어야 해서 멈춘 것입니다. 출력된 `… artisan core:execute-upgrade-steps …` 명령을 실행합니다. 7.2.3 부터는 그 명령에 지금 실행 중인 PHP 경로가 들어 있어 그대로 치면 되고, 7.2.1·7.2.2 업데이터가 낸 명령은 `php artisan …` 이므로 앞의 `php` 를 1번의 전체 경로로 바꿔 칩니다.

7.2.3 부터 파일을 바꾸기 전 단계(내려받기·서명 확인·백업·점검 켜기)에서 실패하면, 받은 파일과 이번 백업을 지우고 점검 모드를 풀며 「사이트는 업데이트 전 그대로입니다」로 끝납니다. 복원 절차는 파일을 적용한 뒤 실패했을 때만 안내합니다.

---

## 방법 5: 터미널 설치 (브라우저 없이)

SSH 로 접속한 서버나 배포 스크립트에서 웹 설치 마법사와 같은 설치를 터미널로 진행합니다. 단계(언어 → 라이선스 → 요구사항 → 환경 설정 → 확장 선택 → 설치)와 검사 규칙은 웹 마법사와 같습니다. 소스 코드를 받는 1~3단계는 방법 1·3 과 같고, 웹 서버 설정은 설치 뒤에 해도 됩니다.

### 대화형 설치

프로젝트 루트에서 실행하면 웹 마법사와 같은 질문을 차례로 묻습니다. 비밀번호는 화면에 보이지 않게 입력받습니다.

```bash
cd /path/to/g7
php g7-install
```

`vendor/` 가 준비되어 있으면 `php artisan core:install` 도 같은 설치를 실행합니다.

> 요구사항 검사는 이 명령을 실행한 **터미널 PHP 의 설정**을 기준으로 합니다. 웹서버가 쓰는 PHP(PHP-FPM·Apache 모듈 등)는 `php.ini`·설치된 확장·`disable_functions` 가 다를 수 있으므로, 터미널 검사를 통과했더라도 설치 뒤 웹 화면에서 오류가 나면 웹서버 PHP 의 확장·설정을 따로 확인하세요.

### 비대화형 설치 (자동화)

옵션·환경변수·설정 파일만으로 끝까지 진행합니다. 입력 우선순위는 **명령줄 옵션 > 환경변수(`G7_INSTALL_*`) > 설정 파일(`--config=파일.json`) > 웹 마법사 기본값** 입니다.

```bash
export G7_INSTALL_DB_PASSWORD='DB 비밀번호'
export G7_INSTALL_ADMIN_PASSWORD='관리자 비밀번호'

php g7-install --no-interaction --accept-license \
  --db-host=127.0.0.1 --db-database=g7 --db-username=g7 \
  --app-name="내 사이트" --app-url=https://example.com \
  --admin-email=admin@example.com --admin-name=관리자 \
  --site-language=ko
```

- 비밀값(DB·관리자 비밀번호, GitHub 토큰)은 **명령줄 인자로 받지 않습니다**(프로세스 목록·셸 기록에 남기 때문). 환경변수(`G7_INSTALL_DB_PASSWORD`·`G7_INSTALL_ADMIN_PASSWORD`·`G7_INSTALL_DB_READ_PASSWORD`·`G7_INSTALL_GITHUB_TOKEN`) 또는 파일 옵션(`--db-password-file`·`--admin-password-file` 등, 파일 끝 개행 하나는 지웁니다)을 씁니다. 설정 파일(`--config`)에도 비밀값을 넣을 수 없습니다.
- 확장은 `--admin-template`·`--user-template`·`--modules=a,b`·`--plugins=a,b`·`--language-packs=a,b` 로 고르고, `--all-extensions` 는 웹 마법사의 「전체 선택」과 같습니다. 고르지 않으면 웹 기본값(관리자 템플릿 첫 번째)을 쓰고, 필요한 의존 확장은 웹 마법사처럼 자동으로 채웁니다.
- 접두사가 같은 기존 테이블이 있으면 `--drop-existing-tables` 를 줘야 진행합니다(삭제 대상은 그 접두사의 테이블뿐입니다).
- 진행을 프로그램으로 읽으려면 `--output=json` 을 줍니다. 한 줄에 이벤트 하나(`{"event": …}`)를 냅니다. 설치 단계의 진행 이벤트(`connected`·`task_start`·`task_complete`·`log`·`completed`·`error`·`aborted`·`rollback_failed`)는 이름·필드가 웹 진행 화면과 같고, 그 앞 단계와 마무리는 터미널 전용 이벤트 `step`·`info`·`warning`·`requirements`·`extensions`·`reinstall`·`summary` 로 나옵니다.
- 전체 옵션은 `php g7-install --help` 로 봅니다.

### 옵션·환경변수 표

같은 값을 명령줄 옵션, 환경변수, 설정 파일(`--config=파일.json`) 어느 쪽으로든 줄 수 있습니다(앞쪽이 우선). 켜고 끄는 옵션의 환경변수는 `1`/`0`(또는 `true`/`false`)로 줍니다. 「(비밀)」 행은 명령줄 값으로 받지 않고 환경변수나 파일 옵션으로만 받으며, 설정 파일에도 넣을 수 없습니다.

| 옵션 | 환경변수 | 설정 파일 키 | 내용 |
|------|----------|--------------|------|
| `--locale` | `G7_INSTALL_LOCALE` | `locale` | 설치 화면 언어 `ko`·`en` |
| `--accept-license` | `G7_INSTALL_ACCEPT_LICENSE` | `accept_license` | 라이선스 동의 (비대화형 필수) |
| `--db-host` | `G7_INSTALL_DB_HOST` | `db_write_host` | DB 호스트 |
| `--db-port` | `G7_INSTALL_DB_PORT` | `db_write_port` | DB 포트 |
| `--db-database` | `G7_INSTALL_DB_DATABASE` | `db_write_database` | DB 이름 |
| `--db-username` | `G7_INSTALL_DB_USERNAME` | `db_write_username` | DB 계정 (root 등 최고권한 계정 불가) |
| `--db-password-file` | `G7_INSTALL_DB_PASSWORD` | — | (비밀) DB 비밀번호 |
| `--db-prefix` | `G7_INSTALL_DB_PREFIX` | `db_prefix` | 테이블 접두사 |
| `--use-read-db` | `G7_INSTALL_USE_READ_DB` | `use_read_db` | 읽기 전용 DB 사용 |
| `--db-read-host` | `G7_INSTALL_DB_READ_HOST` | `db_read_host` | 읽기 DB 호스트 |
| `--db-read-port` | `G7_INSTALL_DB_READ_PORT` | `db_read_port` | 읽기 DB 포트 |
| `--db-read-database` | `G7_INSTALL_DB_READ_DATABASE` | `db_read_database` | 읽기 DB 이름 |
| `--db-read-username` | `G7_INSTALL_DB_READ_USERNAME` | `db_read_username` | 읽기 DB 계정 |
| `--db-read-password-file` | `G7_INSTALL_DB_READ_PASSWORD` | — | (비밀) 읽기 DB 비밀번호 |
| `--drop-existing-tables` | `G7_INSTALL_DROP_EXISTING_TABLES` | `drop_existing_tables` | 같은 접두사의 기존 테이블 삭제 동의 |
| `--app-name` | `G7_INSTALL_APP_NAME` | `app_name` | 사이트 이름 |
| `--app-url` | `G7_INSTALL_APP_URL` | `app_url` | 사이트 주소 (터미널 설치는 필수) |
| `--admin-email` | `G7_INSTALL_ADMIN_EMAIL` | `admin_email` | 관리자 이메일 |
| `--admin-name` | `G7_INSTALL_ADMIN_NAME` | `admin_name` | 관리자 이름 |
| `--admin-password-file` | `G7_INSTALL_ADMIN_PASSWORD` | — | (비밀) 관리자 비밀번호 (8바이트 이상) |
| `--admin-language` | `G7_INSTALL_ADMIN_LANGUAGE` | `admin_language` | 관리자 언어 |
| `--site-language` | `G7_INSTALL_SITE_LANGUAGE` | `site_language` | 사이트 기본 언어 |
| `--core-pending-path` | `G7_INSTALL_CORE_PENDING_PATH` | `core_update_pending_path` | 코어 업데이트 임시 폴더 |
| `--github-url` | `G7_INSTALL_GITHUB_URL` | `core_update_github_url` | 코어 업데이트 저장소 주소 |
| `--github-token-file` | `G7_INSTALL_GITHUB_TOKEN` | — | (비밀) GitHub 토큰 |
| `--asset-url-mode` | `G7_INSTALL_ASSET_URL_MODE` | `asset_url_mode` | 자산 주소 방식 `extension`·`extensionless` (생략하면 사이트에 직접 물어 정함) |
| `--php-binary` | `G7_INSTALL_PHP_BINARY` | `php_binary` | PHP 실행 파일 (생략하고 기본 `php` 를 쓸 수 없으면 찾은 PHP 를 자동 선택) |
| `--composer-binary` | `G7_INSTALL_COMPOSER_BINARY` | `composer_binary` | Composer 실행 파일 (생략하면 찾은 `composer.phar` 를 사용) |
| `--vendor-mode` | `G7_INSTALL_VENDOR_MODE` | `vendor_mode` | 의존 패키지 설치 방식 `auto`·`composer`·`bundled` |
| `--admin-template` | `G7_INSTALL_ADMIN_TEMPLATE` | `extensions.admin_templates` | 관리자 템플릿 (정확히 1개) |
| `--user-template` | `G7_INSTALL_USER_TEMPLATE` | `extensions.user_templates` | 사용자 템플릿 (0~1개, `none` 가능) |
| `--modules=a,b` | `G7_INSTALL_MODULES` | `extensions.modules` | 모듈 |
| `--plugins=a,b` | `G7_INSTALL_PLUGINS` | `extensions.plugins` | 플러그인 |
| `--language-packs=a,b` | `G7_INSTALL_LANGUAGE_PACKS` | `extensions.language_packs` | 언어팩 |
| `--all-extensions` | `G7_INSTALL_ALL_EXTENSIONS` | `all_extensions` | 웹 마법사의 「전체 선택」 |
| `--config` | `G7_INSTALL_CONFIG` | — | 설정 파일(JSON) 경로 |
| `--output` | `G7_INSTALL_OUTPUT` | — | 출력 형식 `text`·`json` |
| `--no-interaction` · `-n` | `G7_INSTALL_NO_INTERACTION` | — | 묻지 않고 진행 (터미널이 아니면 자동) |
| `--resume` | `G7_INSTALL_RESUME` | — | 멈춘 터미널 설치 이어서 하기 |
| `--reset-state` | `G7_INSTALL_RESET_STATE` | — | 남은 설치 진행 상태를 지우고 처음부터 (DB 는 그대로) |
| `--takeover` | `G7_INSTALL_TAKEOVER` | — | 멈춘 웹 설치를 터미널로 넘겨받기 |
| `--skip-if-installed` | `G7_INSTALL_SKIP_IF_INSTALLED` | — | 이미 설치됐으면 종료 코드 0 으로 끝내기 |
| `--web-user` · `--web-group` | `G7_INSTALL_WEB_USER` · `G7_INSTALL_WEB_GROUP` | — | root 로 실행할 때 설치 뒤 소유권을 넘길 웹서버 계정·그룹 |
| `--reinstall` | `G7_INSTALL_REINSTALL` | — | 설치된 사이트 다시 설치 |
| `--delete-vendor` · `--delete-extensions` · `--delete-settings` · `--delete-uploads` | `G7_INSTALL_DELETE_VENDOR` · `G7_INSTALL_DELETE_EXTENSIONS` · `G7_INSTALL_DELETE_SETTINGS` · `G7_INSTALL_DELETE_UPLOADS` | — | 다시 설치할 때 함께 지울 대상 |

### 종료 코드

| 코드 | 뜻 |
|------|----|
| 0 | 설치 완료(경고 포함) · `--skip-if-installed` 로 이미 설치된 사이트를 건너뜀 |
| 1 | 설치 작업 실패 · 재설치 초기화 실패 (`--resume` 으로 이어 설치) |
| 2 | 입력·검증 오류 (아무것도 바꾸지 않음) |
| 3 | 이미 설치된 사이트 |
| 4 | 요구사항 미충족 |
| 5 | 충돌 — 다른 터미널 설치 실행 중 · 웹 마법사가 진행 중인 설치 |
| 6 | 사용자 중단 (Ctrl+C) — `--resume` 으로 이어 설치 |
| 7 | root 로 실행했는데 `--web-user` 가 없음 |

설치가 끝났는데 일부 선택 작업(언어팩·캐시·정적 파일 게시·사이트맵 만들기)이 실패하면 종료 코드 0 과 함께 `[g7-install-warnings]` 표식 줄과 경고 목록을 출력합니다.

### 중단·재개와 웹 마법사와의 관계

- 중간에 멈춘 터미널 설치는 `php g7-install --resume` 으로 이어 갑니다. 처음부터 다시 하려면 `--reset-state` 를 줍니다.
- 웹 마법사로 진행 중인 설치는 덮어쓰지 않고 종료 코드 5 로 멈춥니다. 브라우저를 닫았고 이어서 터미널로 끝내려면 `--takeover` 를 줍니다(웹 설치 작업이 15초 안에 움직였으면 넘겨받지 않습니다). `--reset-state` 도 같은 규칙이라 웹 설치의 진행 상태는 `--takeover` 와 함께 줄 때만 지웁니다. 터미널 설치는 브라우저 복구 링크로 가져갈 수 없습니다.

### root 로 실행할 때

root 로 실행하면 설치가 만든 파일이 root 소유가 되어 웹서버가 쓰지 못하므로, 웹서버 계정을 지정해야 합니다.

```bash
sudo php g7-install --web-user=www-data   # 그룹이 다르면 --web-group=그룹
```

설치가 끝나면 쓰기가 필요한 폴더(`storage`·`bootstrap/cache` 등)의 소유권을 그 계정으로 넘기고, `.env` 는 그룹 읽기만 열어 둡니다. 소유권을 바꾸지 못하면 직접 실행할 명령을 출력합니다. Windows 에서는 이 옵션을 무시합니다.

### 다시 설치하기

설치된 사이트를 처음부터 다시 설치합니다. 지울 범위를 옵션으로 고릅니다.

```bash
php g7-install --reinstall --drop-existing-tables \
  [--delete-vendor] [--delete-extensions] [--delete-settings] [--delete-uploads] \
  [설치 옵션…]
```

- 항상 지우는 것: 설치 완료 표식, `.env` 의 `INSTALLER_COMPLETED` 줄(나머지 줄은 유지), 설치 진행 상태, 부트스트랩 캐시, 정적 게시 파일, 애플리케이션 파일 캐시(`storage/framework/cache/data`). 테이블은 설치 단계가 접두사가 같은 테이블만 지웁니다.
- 확장을 남기면(`--delete-extensions` 없음) 남아 있는 설치본 버전이 그대로 쓰입니다(번들 새 버전이 아님). 업로드를 남기면 DB 가 비워져 고아 파일이 됩니다.
- 설정을 남기면(`--delete-settings` 없음) 기존 `APP_KEY` 를 이어 써 남은 설정의 암호화 값을 계속 읽습니다.
- 입력·DB 검사를 모두 통과한 뒤에만 지우고, 하나라도 지우지 못하면 설치를 시작하지 않습니다(종료 1). 대화형은 현재 `APP_URL` 을 그대로 입력해야 진행합니다.

### 설치 뒤 터미널 운영 명령

| 명령 | 용도 |
|------|------|
| `php artisan user:reset-password [이메일]` | 메일 없이 관리자 비밀번호 재설정. 이메일을 생략하면 최고관리자가 대상 (비밀번호는 `G7_RESET_PASSWORD`·`--password-file`·숨김 입력·`--generate`) |
| `php artisan settings:get [키]` · `settings:set 키 값` | 환경설정 조회·지정 (관리자 화면 저장과 같은 검증, `--plugin=`·`--module=`) |
| `php artisan module:install 식별자 --with-dependencies` | 의존 확장까지 함께 설치·활성화 (`plugin:install`·`template:install` 도 같음) |
| `php artisan module:install 식별자 --with-language-packs=all` | 그 확장의 번들 언어팩을 함께 설치·활성화 (`plugin:install`·`template:install` 도 같음). 값은 `none`(기본, 설치 안 함) · `all`(관리자 설치 창에 보이는 후보 전부) · 쉼표로 나눈 언어팩 식별자(후보에 없는 식별자가 있으면 설치하지 않고 실패). 언어팩 설치는 확장 설치 뒤에 하며, 언어팩 하나가 실패해도 확장 설치는 되돌리지 않고 경고만 냅니다 |

### 최고관리자 비밀번호를 잊었을 때

메일 재설정을 쓸 수 없거나 이메일도 기억나지 않으면 서버 터미널(SSH, Docker 는 `docker compose exec -it 서비스명 bash`)에서 프로젝트 루트로 가 실행합니다. DB 를 직접 고치지 마세요 — 비밀번호 정책 검사, 잠금 해제, 모든 기기 로그아웃, 활동 로그가 빠집니다.

```bash
php artisan user:reset-password
```

- 이메일 없이 실행하면 최고관리자 계정(여럿이면 목록에서 고름)을 보여 주고 「이 계정의 비밀번호를 재설정할까요?」에 `yes` 로 답하면 새 비밀번호를 두 번 입력받습니다. 이메일을 알면 `php artisan user:reset-password 이메일` 로 바로 지정합니다.
- 로그인 실패로 잠긴 상태도 함께 풀리고, 모든 기기에서 로그아웃됩니다. 새 비밀번호로 관리자 로그인(`/admin/login`)하세요.
- 질문에 답할 수 없는 실행(`--no-interaction`, 콘솔 없는 원격 명령)은 아무것도 바꾸지 않고 최고관리자 이메일을 보여 줍니다. 그 이메일을 지정하고 비밀번호는 환경변수 `G7_RESET_PASSWORD` 나 `--password-file` 로 넘깁니다.
- 인증 앱(2단계 인증)도 잃었다면 결과에 나오는 인증 앱 초기화 명령을 이어서 실행합니다.

### 관리자 화면에 들어갈 수 없을 때

보안 설정을 켠 뒤 관리자 화면이 막혔다면 서버 터미널에서 그 설정만 끕니다. 설정을 되돌린 뒤 관리자 화면에서 원인을 고치고 다시 켭니다.

| 증상 | 원인이 된 설정 | 끄는 방법 |
|------|----------------|-----------|
| 관리자 화면이 접속 IP 를 보여 주는 403 화면으로 막힘 | 환경설정 > 보안 > 접근 제한(관리자 IP 제한) | `php artisan security:ip-restriction --disable` |
| 관리자 화면이 깨지거나 단추가 동작하지 않음(스크립트 정책 강제) | 환경설정 > 보안 > 콘텐츠 보안 정책(CSP) — 스크립트 | `.env` 에 `G7_CSP_MODE=off` 를 적고 `php artisan config:clear` |
| 관리자 화면 모양이 깨짐(스타일 정책 강제) | 같은 카드의 스타일 정책 | `.env` 에 `G7_CSP_STYLE_MODE=off` 를 적고 `php artisan config:clear` |
| http↔https 이동이 끝없이 반복됨 | 환경설정 > 보안 > HTTPS 강제 적용 | `php artisan settings:set security.force_https false` |
| 화면·파일이 비어 나옴(웹서버 파일 위임 설정 오류) | 환경설정 > 드라이버 > 웹서버 파일 위임 | `php artisan settings:set drivers.file_delegation none` |
| 메일 인증번호·비밀번호 재설정 메일이 오지 않음(메일 채널을 끔) | 환경설정 > 알림의 메일 채널 | `storage/app/settings/notifications.json` 에서 `mail` 채널의 `is_active` 를 `true` 로 고치고 `php artisan cache:clear` |

`G7_CSP_MODE`·`G7_CSP_STYLE_MODE` 를 `.env` 에 적어 두면 관리자 화면의 모드 선택이 잠깁니다. 원인을 고친 뒤에는 그 줄을 지우고 `php artisan config:clear` 를 다시 실행합니다.

### Docker Compose 로 설치

컨테이너를 처음 띄울 때 터미널 설치를 한 번 실행하고, 다시 띄울 때는 설치를 건너뛰는 구성입니다. 설치 단계(`install`)는 끝나면 멈추고, 웹 서버(`web`)는 설치 단계가 성공한 뒤에 뜹니다. 아래처럼 폴더를 만들고 소스를 `g7` 에 받습니다.

```text
mysite/
├── compose.yaml
├── docker/
│   └── Dockerfile
└── g7/          ← git clone https://github.com/gnuboard/g7.git g7
```

`docker/Dockerfile`:

```dockerfile
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql zip gd intl \
    && rm -rf /var/lib/apt/lists/*

# 문서 루트를 public/ 으로, .htaccess 사용
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && a2enmod rewrite headers

WORKDIR /var/www/html
```

`compose.yaml`:

```yaml
services:
  db:
    image: mysql:8.4
    environment:
      MYSQL_DATABASE: g7
      MYSQL_USER: g7
      MYSQL_PASSWORD: ${G7_DB_PASSWORD:?G7_DB_PASSWORD 를 설정하세요}
      MYSQL_RANDOM_ROOT_PASSWORD: "yes"
    volumes:
      - db-data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "127.0.0.1", "--silent"]
      interval: 5s
      retries: 30

  # 한 번 실행되고 끝나는 설치 단계 — 이미 설치된 사이트면 건너뛰고 0 으로 끝난다
  install:
    build: ./docker
    volumes:
      - ./g7:/var/www/html
    environment:
      G7_INSTALL_DB_PASSWORD: ${G7_DB_PASSWORD}
      G7_INSTALL_ADMIN_PASSWORD: ${G7_ADMIN_PASSWORD:?G7_ADMIN_PASSWORD 를 설정하세요}
    entrypoint: ["php", "g7-install"]
    command:
      - --no-interaction
      - --accept-license
      - --skip-if-installed
      - --web-user=www-data
      - --vendor-mode=bundled
      - --db-host=db
      - --db-database=g7
      - --db-username=g7
      - --app-url=http://localhost:8080
      - --admin-email=admin@example.com
    depends_on:
      db:
        condition: service_healthy

  web:
    build: ./docker
    ports:
      - "8080:80"
    volumes:
      - ./g7:/var/www/html
    depends_on:
      install:
        condition: service_completed_successfully

volumes:
  db-data:
```

```bash
cd mysite
cp g7/.env.example g7/.env
export G7_DB_PASSWORD='DB 비밀번호'
export G7_ADMIN_PASSWORD='관리자 비밀번호'
docker compose up -d --build
docker compose logs -f install   # 설치 진행 확인 — 끝나면 http://localhost:8080
```

- 설치 단계는 root 로 실행되므로 `--web-user=www-data` 로 쓰기 폴더의 소유권을 웹 서버 계정에 넘깁니다. 엔트리포인트를 셸 없이(`["php", "g7-install"]`) 적어 `docker compose stop` 의 종료 신호가 설치 프로세스에 바로 갑니다.
- 다시 `docker compose up -d` 하거나 `down` 뒤에 올려도(DB 볼륨 `db-data` 와 `g7/` 폴더 유지) 설치 단계는 「이미 설치된 사이트입니다 — 설치를 건너뜁니다.」 로 0 을 내고 끝납니다.
- 주소를 바꾸려면 `--app-url` 과 `ports` 를 함께 고칩니다. `--vendor-mode=bundled` 는 소스에 포함된 vendor 묶음을 쓰므로 컨테이너에 Composer 가 없어도 됩니다.

자세한 내용은 [docs/backend/installer-cli.md](docs/backend/installer-cli.md) 를 봅니다.

---

## 방법 6: CLI 없는 호스팅

SSH 가 없거나, 있어도 PHP 를 명령줄로 실행할 수 없는 계정(`exec`·`proc_open`·`shell_exec` 가 막힌 호스팅)을 위한 방법입니다. 설치부터 예약 작업 연결·코어 업데이트까지 **브라우저만으로** 끝냅니다.

파일을 어디에 두는지는 이 방법이 정하지 않습니다. 문서 루트를 `public/` 으로 바꿀 수 있으면 [방법 1](#방법-1-웹-서버에서-바로-구동), 바꿀 수 없으면 [방법 7](#방법-7-문서-루트-고정--심볼릭-링크-불가-호스팅), FTP 밖에 없으면 [방법 8](#방법-8-ftp-만-있는-호스팅--브라우저로-압축-풀기) 의 배치를 그대로 쓰고 **그 위에 이 절의 설정을 얹습니다.**

### 내 계정이 여기에 해당하는가

설치 화면 **2단계(요구사항)** 의 「실행 방식」 항목이 **CLI 없이 설치합니다** 로 표시되면 이 방법의 대상입니다. 그 항목은 실패가 아니라 정보이며, 판정 근거(막혀 있는 함수 이름, PHP 실행 파일 확인 결과)를 함께 보여 줍니다.

미리 확인하려면 호스팅 제어판의 PHP 설정에서 `disable_functions` 에 `exec`·`proc_open`·`shell_exec` 가 들어 있는지 봅니다.

이 방법으로 설치를 확인한 호스팅과 요금제는 [방법 4 「설치를 확인한 호스팅」](#설치를-확인한-호스팅) 에 있습니다.

### 준비물

- **배포 압축 파일** — 의존성 묶음(`vendor-bundle.zip`)이 함께 들어 있습니다. Composer 를 실행할 수 없으므로 이 묶음이 없으면 설치할 수 없습니다.
- **PHP `zip` 확장** — 그 묶음을 푸는 데 씁니다. 명령줄을 쓸 수 없는 환경에서는 필수 확장입니다.

### 설치 절차

1. 배치는 위에 적은 대로 방법 1·7·8 중 하나를 따릅니다.
2. 브라우저에서 `http://도메인/install` 을 엽니다.
3. **2단계 요구사항** — 「실행 방식」 항목이 정보(파랑)로 표시되고 설치는 그대로 진행됩니다. 이 항목이 빨강이면 의존성 묶음이 없거나 `zip` 확장이 없는 것입니다.
4. **3단계 환경 설정** — 두 가지를 확인합니다.

   | 선택 항목 | 이 환경에서의 값 |
   |-----------|------------------|
   | 실행 방식 | 「자동으로 판단」 그대로 둡니다. 감지 결과가 항목 옆에 표시됩니다. 특정 방식으로 고정하고 싶을 때만 바꿉니다. |
   | Vendor 설치 방식 | 「동봉된 묶음 사용」으로 **고정**됩니다. 「Composer 실행」과 「자동」이 함께 잠기는데, 자동으로 두면 서버가 어차피 묶음으로 보정하므로 화면과 실제 동작이 갈리지 않게 하기 위한 것입니다. |

5. **5단계 설치 실행** — 한 번의 요청이 한 가지 작업만 처리하고 다음 작업으로 넘어갑니다. 서버의 실행 시간 제한에 걸리지 않으며, 새로고침하거나 브라우저를 닫았다 들어와도 **처리한 지점부터 이어서** 진행합니다.

### 설치 후 반드시 할 것 — 예약 작업 연결

오래된 데이터 정리·사이트맵 생성처럼 정해진 시각에 도는 작업은 서버 예약 실행(cron)이 담당합니다. 그것을 걸 수 없는 계정에서는 **주소 호출**로 대신합니다. 이 연결을 하지 않으면 그 작업들이 오류 없이 그냥 실행되지 않습니다.

1. 관리자 페이지 → **환경설정 > 시스템 > 예약 작업** 으로 갑니다.
2. **호출 주소** 의 [보기] 를 눌러 주소를 확인하고 복사합니다. 주소에 사이트마다 다른 비밀 번호가 들어 있으므로 외부에 공개하지 않습니다.
3. 호스팅 제어판의 예약 실행이나 외부 크론 서비스에 그 주소를 **5~15분 주기**로 등록합니다.
4. 등록 후 같은 화면의 **마지막 실행**·**실행 이력** 에 기록이 쌓이는지 확인합니다.

| 항목 | 설명 |
|------|------|
| 호출 주기가 성긴 경우 | 정해진 시각을 지나쳐도 그 사이에 돌았어야 할 작업을 따라잡아 한 번씩 실행합니다. |
| 최소 간격 | 그보다 자주 부르면 그 호출은 실행 없이 넘어가고, 밀린 작업은 다음 호출에서 함께 처리됩니다. |
| 허용 주소 | 비우면 제한이 없습니다. 크론 서비스의 접속 주소가 고정이라면 넣어 둡니다. |
| 번호 재발급 | 주소가 유출되었을 때 씁니다. 재발급하면 **기존 주소는 즉시 무효**가 되므로 등록해 둔 주소도 함께 바꿔야 합니다. |
| 예약 실행 수단이 전혀 없는 경우 | 같은 화면의 「방문자 접속 시 실행」을 켭니다(기본 꺼짐). 방문자가 없으면 실행되지 않으므로 마지막 수단입니다. |

예약 작업이 며칠째 실행되지 않으면 관리자 대시보드에 경고가 표시됩니다. 명령줄을 쓸 수 있는 서버에서 `php artisan g7:schedule-run` 으로 같은 러너를 부를 수도 있습니다.

### 알림·백그라운드 작업

이 환경에서는 큐 워커(`php artisan queue:work`)를 상시 띄울 수 없으므로, 설치 프로그램이 큐 연결을 **요청 안에서 즉시 처리**하는 방식으로 설정합니다. 별도 조치가 필요 없는 대신 수신자가 많은 알림은 그만큼 요청이 길어집니다. 발송은 대상 인원과 실제 발송 건수가 함께 기록되므로, 서버 시간 제한으로 뒷부분이 누락되었는지 확인할 수 있습니다.

### 코어·확장 업데이트

관리자 페이지 → **환경설정 > 업데이트** 탭에서 버튼으로 진행합니다. 절차는 아래 [업그레이드](#업그레이드) 절의 [방법 1: 관리자 화면에서 업데이트](#방법-1-관리자-화면에서-업데이트-cli-없는-환경-포함) 를 봅니다.

- 확장(모듈·플러그인·템플릿)과 언어팩은 각 관리 화면의 업데이트 기능을 그대로 씁니다.
- 새 버전을 서버가 직접 내려받을 수 없는 경우(외부 접속 차단)에는 릴리스 ZIP 을 FTP 로 올려 두고 지정할 수 있습니다.

### 이 환경에서 쓸 수 없는 것

| 기능 | 이 환경에서 |
|------|-------------|
| 큐 워커 상시 실행 | 쓸 수 없습니다 — 요청 안에서 즉시 처리로 대체됩니다. |
| WebSocket 실시간 알림 | 쓸 수 없습니다. 상시 실행 프로세스가 필요합니다. |
| `php artisan` 명령 전반 | 쓸 수 없습니다. 대응하는 기능은 관리자 화면에 있습니다. |

### 확인 목록

- [ ] 설치 화면 2단계의 「실행 방식」 항목이 정보(파랑)로 표시되었는가?
- [ ] 3단계에서 Vendor 설치 방식이 「동봉된 묶음 사용」이었는가?
- [ ] 환경설정 > 시스템 > 예약 작업의 호출 주소를 실제 예약 서비스에 등록했는가?
- [ ] 등록 후 「마지막 실행」에 기록이 남는가?
- [ ] 환경설정에 「업데이트」 탭이 보이는가? (코어 업데이트 권한이 있는 계정에만 보입니다)

---

## 방법 7: 문서 루트 고정 · 심볼릭 링크 불가 호스팅

문서 루트를 `public/` 으로 바꿀 수 없는 호스팅(관리 화면에 그 설정이 없거나 고정된 계정)을 위한 배치입니다. 배포 압축 파일의 **내용물**을 문서 루트 바로 아래에 두면 설치가 시작됩니다.

> **전제: 웹 서버가 프로젝트 루트를 보호하도록 설정되어 있어야 합니다.** 이 배치는 프로젝트 루트에 놓이는 보호·위임 규칙으로 성립합니다. 그 규칙이 없으면 `.env` 를 비롯한 설정 파일이 웹에 그대로 노출됩니다. 웹 인스톨러가 실제 응답으로 이를 판정해 진행을 막습니다(아래 「웹 노출 점검」).

### 배치 3종 비교

| 배치 | 문서 루트 | 보안 | 비고 |
|------|-----------|------|------|
| 표준 | `g7/public` | 가장 안전 | 문서 루트를 바꿀 수 있으면 언제나 이쪽을 씁니다 |
| **이 방법** | `g7` (프로젝트 루트) | 보호 규칙으로 확보 | 서버별 보호 설정 필요 (아래 표) |
| 비권장 | 상위 디렉토리 | **위험** | 프로젝트 루트가 웹에 열려 `.env` 가 노출됩니다 |

### 사이트를 하위 주소에 두는 경우

사이트가 문서 루트 바로 아래(`https://example.com/`)가 아니라 하위 주소(`https://example.com/g7/`)에 있어도 됩니다. 아래 두 가지 형태를 모두 지원하며, 설치 화면·관리자·사용자 화면이 모두 그 주소 안에서 동작합니다.

| 형태 | 예 | 비고 |
|------|-----|------|
| 문서 루트 안의 실제 폴더 | 문서 루트가 `/var/www/html` 이고 사이트가 `/var/www/html/g7` | 별도 설정 없이 그대로 동작합니다 |
| 웹 서버의 별칭(alias) | Apache `Alias /g7 "/srv/g7"` 처럼 문서 루트 밖 폴더를 그 주소에 붙이는 설정 | 별칭 설정에도 프로젝트 루트 `.htaccess` 가 적용되도록(`AllowOverride` 허용) 해야 합니다 |

하위 주소의 폴더 이름은 사이트 안 주소의 첫 단어와 같으면 안 됩니다(`admin`, `api`, `install`, `login`, `board`, `shop` 등 — 설치한 확장이 쓰는 주소 포함). 사이트는 주소가 폴더 이름으로 시작하면 이미 하위 주소가 붙은 것으로 보고 다시 붙이지 않으므로, 예를 들어 `/admin` 에 설치하면 관리자 화면 주소(`/admin/users`)가 하위 주소 없이 만들어집니다. `g7`, `site` 처럼 겹치지 않는 이름을 씁니다.

별칭 형태에서는 웹 서버가 진입 스크립트에 마운트 위치를 알려 주지 않는 경우가 있어, 프로젝트 루트 `.htaccess` 의 위임 규칙이 그 값을 대신 전달합니다. 이 규칙을 지우거나 직접 작성한 규칙으로 대체하면 설치 화면·미설치 안내의 이동 링크가 사이트 밖 주소를 가리키게 됩니다. 주소 정리(끝의 `/` 보정, `/public/…` → 정본 주소)는 `public/.htaccess` 가 소유하므로, 그쪽 규칙을 지우면 그 주소 정리가 사라집니다.

리버스 프록시가 하위 주소의 앞부분을 벗겨서 넘기는 배치(프록시는 `/g7/install/` 을 받고 서버는 `/install/` 을 보는 형태)에서는 설치 화면이 사이트 주소를 알 수 없어 웹 노출 점검이 「측정 불가」로 표시됩니다. 프록시가 `X-Forwarded-Prefix: /g7` 헤더로 벗긴 접두사를 알려 주도록 설정하면 설치 화면이 그 값을 앞에 붙여 점검합니다(값은 `/` 로 시작하는 경로만 인정합니다).

### 서버별 보호 설정

압축을 풀기만 해도 보호가 켜지는 서버가 있고, 서버 설정을 직접 고쳐야 하는 서버가 있습니다. 후자는 **설정을 적용하고 서버를 재시작(reload)해야** 이 배치를 쓸 수 있습니다.

| 웹 서버 | 보호 설정 파일 | 압축 해제만으로 성립 |
|---------|----------------|----------------------|
| Apache · LiteSpeed · OpenLiteSpeed | 프로젝트 루트 `.htaccess` (동봉) | 예 |
| IIS | 프로젝트 루트 `web.config` (동봉) | 예 — 단 **URL Rewrite 모듈 필요**(아래) |
| nginx | `deploy/nginx/g7-layout2.conf` (설정 조각) | 아니오 — 서버 블록에 넣고 reload |
| Caddy | `deploy/caddy/g7-layout2.caddyfile` (설정 조각) | 아니오 — Caddyfile 에 넣고 reload |
| 그 밖의 서버 | — | 아니오 — 위 조각을 참고해 같은 규칙을 직접 작성 |

네 파일은 모두 **같은 것을 막습니다**: 숨김 파일(`.env`·`.git` 등), 민감 디렉토리(`app`·`config`·`storage`·`vendor` 등), 민감 확장자의 최상위 파일(`composer.json`·`*.log` 등), 확장자가 없는 최상위 파일(`artisan`). 각 파일 머리말에 `.htaccess` 규칙과의 대응표가 들어 있습니다.

#### Apache — 보호 규칙이 요구하는 모듈

동봉된 `.htaccess` 의 보호 규칙은 `mod_alias` 와 `mod_access_compat` 을 씁니다. 저가형 공유 호스팅에서 흔한 제한적 `AllowOverride` 설정에서도 평가되도록 고른 수단이라, 이 모듈이 꺼져 있으면 **그 규칙만 조용히 아무 일도 하지 않습니다**(오류가 나지 않습니다).

- `mod_alias` 가 없으면 — 숨김 파일 차단이 파일 이름만 보게 되어 `/foo/.bar` 같은 하위 경로의 점 파일이 걸러지지 않고, `mod_rewrite` 도 함께 없는 서버에서는 민감 디렉토리 차단이 적용되지 않습니다.
- `mod_access_compat` 이 없으면 — `mod_rewrite` 도 없는 서버에서 `composer.json`·`artisan` 같은 최상위 파일의 차단이 적용되지 않습니다.

두 모듈 모두 대부분의 배포판에서 기본으로 켜져 있습니다. 확인은 `apachectl -M | grep -E 'alias|access_compat'` 로 합니다. 설치 화면의 **웹 노출 점검**이 실제 응답으로 이 상태까지 판정하므로, 점검이 「보호 확인됨」이면 결과적으로 문제가 없습니다.

#### IIS — URL Rewrite 모듈이 필요합니다

동봉된 `web.config` 의 `<rewrite>` 섹션은 Microsoft 가 제공하는 무료 확장 **URL Rewrite 2.x** 가 설치되어 있어야 읽힙니다. 모듈이 없으면 IIS 가 이 파일을 파싱하지 못하고 `HTTP 500.19 — 인식할 수 없는 구성 섹션 'rewrite'` 로 **사이트 전체가 멈춥니다.** Apache 의 `<IfModule>` 같은 조건부 감싸기가 IIS 에는 없어 부분 적용이 되지 않습니다.

모듈이 없다면 둘 중 하나를 택합니다.

1. [URL Rewrite 모듈](https://www.iis.net/downloads/microsoft/url-rewrite)을 설치합니다.
2. `web.config` 를 지우고 **표준 배치**로 옮깁니다 — 사이트의 실제 경로를 `public` 폴더로 지정하면 프로젝트 루트가 웹에 열리지 않습니다.

   다만 그 배치에도 **URL Rewrite 모듈은 여전히 필요합니다.** G7 은 모든 주소를 `public/index.php` 하나로 보내는 방식이라, 재작성 규칙이 없으면 첫 화면 말고는 전부 404 가 됩니다. 그리고 그 배치용 `web.config` 는 이 배포본에 들어 있지 않습니다 — `public` 폴더에 직접 만들어 넣어야 하며, 최소한 ㉠ 실제 파일이 아닌 요청을 `index.php` 로 보내는 재작성 규칙, ㉡ 기본 문서 `index.php`, ㉢ 응답 헤더 `X-Content-Type-Options: nosniff` 세 가지를 담습니다. Apache 는 같은 배치에서 `public/.htaccess` 가 동봉되어 이 작업이 필요 없지만, IIS 에는 그에 해당하는 파일이 없습니다.

> 처음 올릴 때는 아래 「확인 목록」을 직접 확인해 주세요.
>
> 아래 두 가지는 정적 검토로만 확인했고 실제 응답을 재지 못했습니다. 문제가 보이면 해당 규칙을 지우거나 좁혀서 쓰십시오.
>
> - **확장자 차단 범위**: `web.config` 의 `<fileExtensions>` 는 주소 **전 구간**에 걸립니다. 형제 서버(Apache·nginx·Caddy)의 같은 목록은 최상위 한 칸만 봅니다. 그래서 첨부 파일 허용 확장자를 넓혔다면, IIS 에서만 `/storage/...` 아래의 그 파일들이 열리지 않을 수 있습니다.
> - **`..` 이 든 주소**: `<denyUrlSequences>` 의 `..` 규칙은 IIS 에만 있습니다. 파일 이름이나 주소 조각에 점 두 개가 연달아 들어가는 정상 주소(`a..b.png` 등)가 이 서버에서만 거부될 수 있습니다.

#### nginx · Caddy — 설정 조각을 넣고 reload 합니다

이 두 서버에는 Apache `.htaccess` 같은 디렉토리별 설정 파일이 없어, 파일을 동봉하는 것만으로는 보호가 켜지지 않습니다. 서버 블록의 `root` 를 직접 `g7/public` 으로 지정할 수 있다면 그렇게 하는 쪽이 언제나 더 안전합니다(= 표준 배치). 관리 패널이 사이트 디렉토리를 고정해 두고 블록 추가만 허용하는 경우에 아래 조각을 씁니다.

```nginx
server {
    listen 80;
    server_name example.com;
    root  /var/www/g7;          # 프로젝트 루트 (= 문서 루트)
    index index.php;

    include /var/www/g7/deploy/nginx/g7-layout2.conf;
}
```

`include` 는 **다른 location 블록보다 앞**에 둡니다. 위 「정적 파일 최적화 블록을 함께 쓰는 경우」에서 설명한 대로 nginx 는 정규식 location 을 설정에 적힌 순서대로 평가하므로, 관리 패널이 넣어 두는 정적 최적화 블록이 먼저 나오면 그 블록이 프로젝트 루트에서 파일을 직접 읽습니다.

적용 후 reload 하고, 아래 「확인 목록」으로 실제 응답을 확인합니다. 인스톨러의 「웹 노출 점검」도 같은 확인을 자동으로 수행합니다.

```bash
nginx -t && nginx -s reload
```

Caddy 는 조각을 Caddyfile 에 넣은 뒤 문법을 먼저 확인하고 reload 합니다.

```bash
caddy validate --config /etc/caddy/Caddyfile && caddy reload --config /etc/caddy/Caddyfile
```

> Caddy 조각은 동봉된 nginx 조각과 같은 구조를 Caddy 문법으로 옮긴 것입니다. 처음 올릴 때는 아래 네 가지를 직접 확인해 주세요.
>
> 1. `/.env` · `/composer.json` · `/artisan` · `/storage/logs/` 아래 로그 · `/.git/HEAD` 를 브라우저로 열어 **파일 내용이 보이지 않는지** 확인합니다. 판정 기준은 응답 코드가 아니라 내용입니다 — 이 조각에서는 같은 요청이 `403` 으로도 `404` 로도 끝날 수 있고(Caddy 가 설정에 적힌 순서가 아니라 자기 고정 순서로 규칙을 적용하므로, 차단 규칙과 위임 규칙 중 어느 쪽이 먼저 응답하는지가 갈립니다) **둘 다 보호가 켜진 상태**입니다. 내용이 한 줄이라도 보이면 그때가 실패입니다.
> 2. `/.well-known/acme-challenge/` 아래 임의 주소가 `403` 이 **아닌지** 확인합니다. 여기가 막히면 SSL 인증서 자동 갱신이 조용히 실패하고, 인증서가 만료되기 전까지 아무 증상이 없습니다.
> 3. `/public/favicon.ico` 를 열어 `/favicon.ico` 로 이동하는지, `/app` · `/storage/` 에서 이동이 반복되지 않는지 확인합니다.
>
> 4. `/public//evil.example/p` 와 `/public/\evil.example/p` 를 열어 이동 주소(`Location`)가 **사이트 밖을 가리키지 않는지** 확인합니다. `//` 로 시작하는 이동 주소는 브라우저가 「다른 사이트의 시작」으로 읽습니다. 세 서버(Apache, nginx, Caddy)의 정본 주소 규칙은 경로에 `//` 가 든 주소를 규칙 밖으로 밀어내 이 형태를 막습니다 — Caddy 조각의 그 조건은 위와 같은 이유로 아직 실제 응답을 재지 못했습니다. 브라우저는 `/\` 도 `//` 와 같게 읽는데, 세 서버의 규칙은 `//` 리터럴만 봅니다. 이 형태는 아직 **어느 서버에서도 실제 응답을 재지 못했습니다** — nginx 를 포함해서입니다.
>
>     curl -sI 'http://호스트/public//evil.example/p' | grep -i location
>     curl -sI 'http://호스트/public/\evil.example/p' | grep -i location
>
>    `Location` 이 `//evil.example/p` 나 `/\evil.example/p` 처럼 나오면 알려 주세요. 그 서버의 규칙에 조건을 하나 더 세워야 합니다. 조각을 임의로 고치지는 마세요 — 그 문법은 잘못 적으면 규칙이 통째로 꺼지거나 설정 로드 자체가 실패합니다.

> 조각을 손봤다면 `caddy validate` 를 먼저 돌립니다. Caddy 의 `path_regexp` 는 Go 표준 정규식(RE2)이라 전방탐색(`(?!…)`) 같은 문법을 쓸 수 없고, 문법 오류가 있으면 `caddy reload` 가 거부되어 조각이 반영되지 않은 채(= 보호가 켜지지 않은 채) 남습니다. 새로 시작하는 경우에는 Caddy 자체가 뜨지 않습니다.

### 설치 절차

1. 배포 압축 파일을 해제한 뒤, 생긴 폴더 **안의 내용물**을 문서 루트 바로 아래로 옮깁니다. 배포 압축 파일은 최상위에 `g7-<버전>` 같은 폴더가 한 겹 있으므로, 폴더째로 올리면 프로젝트 루트가 문서 루트보다 한 단 아래에 놓여 **위 표의 「비권장」 배치**가 됩니다(설정 파일이 웹에 열립니다).

   옮긴 뒤 문서 루트 바로 아래에 `index.php`·`.htaccess`·`app`·`public` 이 보이면 맞게 놓인 것입니다. 이 중 `index.php` 와 `.htaccess` 가 진입과 보호를 담당합니다.

   문서 루트에 호스팅 업체가 만들어 둔 `index.html` 같은 기존 파일이 있으면 옮기기 전에 다른 폴더로 옮겨 두세요. 웹 서버가 `index.html` 을 `index.php` 보다 먼저 응답해 설치 화면 대신 그 페이지가 열릴 수 있습니다.
2. 브라우저로 사이트 주소를 엽니다. 설치 화면으로 이동합니다.
3. 요구사항 단계의 **웹 노출 점검** 결과를 확인합니다.
   - **보호 확인됨** — 그대로 진행합니다.
   - **노출됨** — 설정 파일이 웹에서 열리는 상태입니다. 진행이 막힙니다. 문서 루트를 `public/` 으로 바꾸거나, 위 「서버별 보호 설정」에서 쓰는 서버에 맞는 조치를 하고(Apache 는 `.htaccess` 사용 활성화, nginx·Caddy 는 설정 조각 적용 후 reload, IIS 는 URL Rewrite 모듈 설치) **[다시 검증]** 으로 실제 응답을 다시 재야 합니다.
   - **판정 불능** — 자동으로 판정할 수 없었습니다. 사유는 화면이 알려 줍니다(점검 요청이 닿지 못함 / 기준 주소가 열리지 않음 / 일부 대상을 준비하지 못함 등). 화면에 표시되는 주소를 브라우저에서 직접 열어, 그 파일의 내용이 보이지 않는 것을 확인한 뒤 체크하면 진행됩니다. 판정 기준은 응답 코드가 아니라 보이는 내용입니다 — 오류 화면(404·403)은 물론, 설치 안내 팝업이나 사이트 화면이 뜨는 것도 파일이 서빙되지 않았다는 뜻이므로 정상입니다(문서 루트를 바꿀 수 없는 배치에서는 이쪽이 정상 응답입니다).
   - **열려야 하는데 열리지 않은 주소** 가 함께 표시되면 보호가 잘 되어 있다는 뜻이 아니라, 웹 서버가 요청을 애플리케이션으로 넘기지 못하고 있다는 뜻입니다. 그 상태로 설치를 마치면 첫 화면 외의 거의 모든 주소가 열리지 않습니다.
4. 나머지는 다른 방법과 같습니다.

### 공개 파일 링크

공개 파일(`storage/app/public`)은 보통 `public/storage` 링크를 통해 웹 서버가 직접 서빙합니다. 링크를 만들 수 없는 호스팅에서는 애플리케이션이 대신 서빙하므로 **추가 조치가 필요 없습니다.** 설치 화면이 링크 생성 가능 여부를 실제로 시도해 판정하고, 불가하면 그 사실을 알려 줍니다.

### 업데이트

최상위 `index.php`·`.htaccess`·`web.config` 와 `deploy/` 의 설정 조각은 코어 업데이트가 다른 파일과 함께 갱신합니다.

`.htaccess` 에 직접 추가한 규칙은 `# BEGIN G7` ~ `# END G7` 블록 **밖**에 두면 업데이트 후에도 그대로 남습니다. 블록 안은 코어가 관리하므로 수정해도 갱신 시 교체됩니다.

`web.config` 도 같은 방식입니다. `BEGIN G7` / `END G7` 을 담은 XML 주석 한 줄씩이 코어 관리 블록의 경계이고, 업데이트는 그 블록(`system.webServer` 요소 전체)만 교체합니다. IIS 규칙을 덧붙이려면 `END G7` 마커 줄 뒤, `</configuration>` 앞에 `<configuration>` 의 다른 자식 요소(`<system.web>`·`<location>` 등)로 둡니다 — 블록 안에 적은 수정은 갱신 시 교체됩니다. IIS 는 이 파일이 XML 로 파싱되지 않으면 사이트 전체를 500 으로 만드므로, 편집한 뒤에는 파싱 여부를 먼저 확인하세요. 마커 줄을 지우면 업데이트는 이 파일을 갱신하지 않고 그 사실을 결과에 알립니다. 하위 디렉토리의 별도 `web.config` 나 사이트 수준 `applicationHost.config` 에 두는 방법도 그대로 유효합니다.

nginx·Caddy 조각은 서버 설정 안에 복사해 둔 내용이므로 자동으로 반영되지 않습니다. 업데이트 후 `deploy/` 의 조각이 바뀌었다면 서버 설정에 다시 반영하고 reload 합니다.

**`deploy/` 의 조각을 직접 고쳐 쓰고 있다면**(PHP 소켓 경로·하위 폴더 접두사 등 — nginx 는 이 파일을 `include` 로 제자리에서 읽습니다) 업데이트는 그 파일을 덮어쓰지 않습니다. 대신 새 판본을 같은 자리에 `.dist` 를 붙여 둡니다(`deploy/nginx/g7-layout2.conf.dist`). 업데이트 결과에 그 안내가 나오면 두 파일의 차이를 확인해 직접 합친 뒤 reload 하고 `.dist` 파일은 지웁니다 — 합치지 않으면 새 판본의 보호 규칙이 그 서버에 적용되지 않습니다. 고치지 않은 조각은 그대로 갱신됩니다. 이 보존 규칙이 도입되기 전에 설치한 사이트는 첫 업데이트 한 번에 한해, 바뀐 조각을 전부 「수정본」으로 보고 `.dist` 를 둡니다(잃는 쪽보다 확인시키는 쪽을 고른 것입니다). `.dist` 를 그대로 채택해 합치면 다음 업데이트부터는 그 조각이 정상적으로 갱신됩니다. 합치지 않은 채 다음 업데이트를 받으면 조각은 계속 보존되고, 옆의 `.dist` 가 새 판본과 달라진 경우에는 그것을 덮어쓰지 않고 새 판본을 `.dist.new` 로 하나 더 둡니다 — 그때는 `.dist.new` 를 기준으로 합친 뒤 두 파일을 모두 지웁니다.

루트 `.htaccess` 가 심볼릭 링크라면 업데이트는 링크를 끊지 않고 **링크 대상 파일**에 씁니다. 교체는 그 대상 파일의 디렉토리에 임시 파일을 만든 뒤 바꿔 넣으므로, 쓰기 권한이 필요한 곳은 링크가 아니라 링크 대상 파일과 그 대상이 든 디렉토리입니다.

업데이트 뒤 사이트가 열리지 않으면 최상위 진입 파일이 새 판본인지 먼저 확인합니다.

**이전에 `/public/…` 주소를 쓰던 사이트는 그 주소가 정본 주소로 이동(301)합니다.** 이 배치는 같은 화면이 `/주소` 와 `/public/주소` 두 갈래로 열리지 않도록 뒤쪽을 앞쪽으로 넘깁니다 — 세션 쿠키·절대 URL·검색 색인이 두 주소로 갈리는 것을 막기 위해서입니다. 외부에 `/public/…` 형태로 공유한 링크가 있어도 자동으로 이동하므로 끊기지는 않지만, 검색 색인은 새 주소로 다시 잡힙니다.

> 코어 업데이트는 관리자 화면의 **환경설정 > 업데이트** 탭에서 버튼으로 실행할 수 있습니다. SSH 가 있는 계정은 `php artisan core:update` 를 그대로 써도 됩니다. 두 경로 모두 위 파일들을 같은 규칙으로 갱신합니다 — 절차는 [업그레이드](#업그레이드) 절을 봅니다.

### 확인 목록

- [ ] 문서 루트 **바로 아래**에 `index.php`·`.htaccess`·`app`·`public` 이 보이는가? (`g7-<버전>` 폴더가 한 겹 더 있으면 잘못 놓인 것입니다)
- [ ] 브라우저에서 `/.env` 를 열었을 때 접근이 거부되는가?
- [ ] `/composer.json` · `/artisan` · `/storage/logs/` 아래 로그 파일의 내용이 보이지 않는가?
- [ ] `/favicon.ico` 와 `/robots.txt` 는 정상으로 열리는가? (보호가 지나쳐 공개 파일까지 막지 않았는지 확인)
- [ ] `/.htaccess` 의 내용이 보이지 않는가? (`public/` **안의** 점 파일입니다 — 프로젝트 루트만 가리는 설정에서는 새어 나올 수 있습니다. Caddy 라면 `file_server` 에 `hide .*` 를 넣습니다. `public/` 안에서 어느 설치본에나 있는 점 파일은 이것 하나라 이것으로 판별합니다. 더 깊은 경로의 점 파일은 설치 상태에 따라 없을 수 있어 열어 봐도 판별이 되지 않고, 점 파일을 막는 규칙은 경로 깊이와 관계없이 같게 동작합니다)
- [ ] `/public/` 을 앞에 붙인 주소로 열면 `/public` 없는 정본 주소로 이동하는가?
- [ ] `/app` 이나 `/storage/` 를 열었을 때 주소가 계속 되돌아가며 멈추지 않는 현상이 없는가?
- [ ] 하위 폴더에 설치했다면 **슬래시 없는** 사이트 주소(`https://호스트/g7`)가 `https://호스트/g7/` 로 이동한 뒤 정상으로 열리는가? (접근 거부(403)가 나오면 루트 `.htaccess` 의 코어 블록이 구판본입니다 — `DirectorySlash Off` 가 남아 있으면 안 됩니다)
- [ ] (HTTPS 자동 갱신을 쓴다면) `/.well-known/acme-challenge/` 아래 파일이 열리는가?
- [ ] 관리자 화면과 사용자 화면이 모두 정상으로 열리는가?
- [ ] 이미지·스타일 등 자산이 정상으로 표시되는가?

---

## 방법 8: FTP 만 있는 호스팅 — 브라우저로 압축 풀기

SSH 도 제어판의 파일 관리자도 없이 **FTP 만** 주어지는 계정을 위한 방법입니다. 배포 압축 파일을 FTP 클라이언트로 풀어서 올리면 파일이 수만 개라 몇 시간이 걸리고 중간에 끊기기 쉽습니다. 압축 파일 하나와 진입 파일 하나만 올린 뒤, 브라우저에서 서버가 직접 풀게 합니다.

### 준비물

- 배포 압축 파일 (`g7-<버전>.zip`)
- 진입 파일 `g7-setup.php` — 압축 파일 안에 함께 들어 있습니다. 내려받은 압축 파일을 **내 컴퓨터에서** 열면 `g7-<버전>/` 폴더가 하나 보이고, 그 폴더 안에 이 파일이 있습니다. 이 파일 하나만 꺼냅니다.
  - 최신 진입 파일은 고정 주소 `https://github.com/gnuboard/g7/releases/latest/download/g7-setup.php` 에서 바로 받을 수 있습니다. 이 주소는 늘 최신 릴리스의 첨부 파일을 가리킵니다. 7.2.0 이후 릴리스는 [릴리스 페이지](https://github.com/gnuboard/g7/releases)의 각 릴리스에도 `g7-setup.php` 가 첨부돼 있습니다.
  - **7.2.0 압축 파일 안의 `g7-setup.php` 는 GitHub 에서 받은 압축 파일을 풀지 못합니다**(「선택한 압축 파일이 그누보드7 배포본으로 보이지 않습니다」가 표시됩니다). 릴리스 페이지의 첨부 파일이나 7.2.1 이상 압축 파일 안의 파일로 바꿔 올리세요. 압축 파일(`g7-7.2.0.zip`)은 그대로 써도 됩니다.

서버의 PHP 에 `zip` 확장이 있어야 합니다(요구사항에 이미 포함된 확장입니다).

### 설치 절차

1. 사이트를 놓을 위치(문서 루트)에 **두 파일만** FTP 로 올립니다. 문서 루트에 호스팅 업체가 만들어 둔 `index.html` 같은 기존 파일이 있으면 먼저 다른 폴더로 옮겨 두세요(웹 서버가 `index.html` 을 `index.php` 보다 먼저 응답할 수 있습니다).

   ```
   /  ← 문서 루트
   ├── g7-7.2.3.zip
   └── g7-setup.php
   ```

2. 브라우저에서 `https://도메인/g7-setup.php` 를 엽니다. 처음 열면 같은 폴더에 `g7-setup-token.txt` 파일이 만들어집니다.
3. FTP 로 그 파일을 열어 안에 적힌 **6자리 확인 번호**를 확인합니다. 이 파일을 열 수 있다는 것이 곧 서버 관리자임을 증명하므로, 별도의 아이디·비밀번호는 없습니다.
4. 화면의 **확인 번호** 칸에 그 번호를 넣고 **[풀기 시작]** 을 누릅니다.
5. 진행률(처리한 파일 개수)이 올라갑니다. 파일이 많으면 브라우저가 여러 번 나누어 요청하며, 중간에 새로고침하거나 브라우저를 닫았다 다시 들어와도 **처리한 개수부터 이어서** 풉니다.
   - 브라우저를 닫았다 들어온 경우에는 확인 번호를 새로 만들어 다시 묻습니다. `g7-setup-token.txt` 를 FTP 로 다시 열어 새 번호를 넣으세요.
6. 완료되면 압축 파일·진입 파일·확인 번호 파일이 **자동으로 삭제**됩니다. 삭제하지 못한 파일이 있으면 화면에 이름이 표시되므로, 보안을 위해 FTP 로 직접 지우세요.
7. 화면의 **[설치 마법사로 이동]** 을 눌러 평소대로 설치를 진행합니다. 이때의 배치는 [방법 7](#방법-7-문서-루트-고정--심볼릭-링크-불가-호스팅) 과 같으므로 그쪽의 확인 목록도 함께 봅니다.

### 알아 둘 것

- **설치가 끝난 사이트에서는 동작하지 않습니다.** 진입 파일이 어떤 이유로 남아 있어도 그 상태에서는 아무 일도 하지 않고 안내만 표시합니다.
- **확인 번호를 여러 번 틀리면 잠깁니다.** 틀릴 때마다 대기 시간이 늘고, 한도에 닿으면 번호를 새로 만들고 일정 시간 잠급니다. 원격에서 번호를 찍어 맞히는 시도를 막기 위한 것입니다.
- **그누보드7 배포본이 아닌 압축 파일은 풀지 않습니다.** 압축 안에 상위 폴더로 빠져나가는 경로가 하나라도 있으면 파일을 하나도 쓰지 않고 중단합니다.
- **압축 파일 판정이 실패해도 인증은 유지됩니다.** 다른 압축 파일을 FTP 로 올린 뒤 같은 화면에서 **[풀기 시작]** 만 다시 누르면 됩니다(확인 번호를 다시 넣지 않습니다).
- 맥에서 다시 압축했거나(`__MACOSX` 폴더가 든 압축) 윈도우에서 만든 압축 파일도 풀 수 있습니다. 압축 파일 전체를 감싼 폴더 하나(`g7-<버전>/`)는 자동으로 벗겨 문서 루트에 풉니다.
- 압축을 푸는 동안에는 확인 번호 파일이 브라우저에서도 열릴 수 있습니다(보호 규칙이 아직 놓이기 전이라). Apache 를 쓰는 경우 진입 파일이 임시 보호 규칙을 함께 두지만, 그 외 서버에서는 이 창이 남습니다. 번호는 **처음 인증에 성공하는 순간 파일에서 지워지므로** 압축 풀기를 곧바로 시작하는 것이 좋습니다.

### 권한이 부족하다고 나오면

압축을 풀 수 없거나 설치 화면이 폴더 권한 부족을 알리면, 그 화면의 **[FTP 프로그램으로 바꾸기]** 절차를 따릅니다. FTP 클라이언트에서 폴더를 오른쪽 클릭 → 파일 권한(속성) → 숫자 값에 `755`(파일은 `644`)를 넣고 하위 폴더에 적용하면 됩니다.

숫자 값을 넣어도 계속 권한 부족이 나오면, 웹 서버가 파일 소유자와 다른 계정으로 도는 호스팅입니다. `755` 는 소유자에게만 쓰기를 주므로 그 경우에는 폴더에 `707`, 파일에 `606` 을 넣습니다. 화면도 그 상황을 감지하면 같은 값을 함께 안내합니다.

---

## 설치 트러블슈팅

### 2단계에서 "Unexpected end of JSON input" 오류가 표시되는 경우

**증상**: 설치 마법사 2단계(설치 환경 확인)에서 요구사항 카드가 표시되지 않고
`요구사항 검증 실패: ... Unexpected end of JSON input` 이 표시됩니다.
서버 로그에는 아무 오류도 남지 않습니다.

**원인**: Windows 사용자 계정 이름에 한글(또는 서버가 쓰는 문자 인코딩 밖의 문자)이
포함되어 있으면, 설치 마법사가 계정 이름을 조회하는 과정에서 응답을 만들지 못합니다.

**해결**:

- **7.0.10 이상**: 수정되었습니다. 별도 조치가 필요하지 않습니다.
- **7.0.9 이하**: 계정 이름이 영문인 Windows 계정으로 웹 서버를 실행하거나,
  코어를 7.0.10 이상으로 올린 뒤 설치를 진행하세요.

설치 과정에서 문자 인코딩 관련 조치가 있었다면 `storage/logs/installation.log` 에
`[env] whoami output was not UTF-8 — normalized` 형태로 기록됩니다.

### 5단계 설치가 중간에 멈추거나 「설치 작업 프로세스가 중간에 종료되었습니다」가 표시되는 경우

설치 마법사는 선택한 확장 수만큼 설치 작업을 한 요청 안에서 차례로 실행합니다.
확장을 많이 고를수록 설치 요청 하나가 길어집니다(확장을 모두 고르면 10분을 넘길 수 있습니다).

**PHP 실행 시간**: 설치 마법사는 작업을 시작할 때마다 실행 시간 제한(작업당 600초)을 다시 겁니다.
작업 하나가 600초를 넘지 않는 한 전체 설치 시간에는 제한이 없습니다.
(Windows 의 PHP 는 `max_execution_time` 을 실제 경과 시간으로 잽니다.)

**웹 서버의 요청 시간 제한**: PHP 와 별도로 웹 서버가 긴 요청을 끊을 수 있습니다. 설치하는 동안만이라도 아래 값을 늘려 두세요.

| 웹 서버 | 설정 | 기본값 | 권장 |
| --- | --- | --- | --- |
| nginx | `fastcgi_read_timeout` (PHP 응답 사이 대기 시간) | 60초 | 600초 이상 |
| PHP-FPM | `request_terminate_timeout` (요청 전체 시간, 0 = 무제한) | 0 | 0 또는 3600 이상 |
| Apache + mod_fcgid | `FcgidIOTimeout` / `FcgidBusyTimeout` | 40초 / 300초 | 600초 이상 / 3600 이상 |
| Apache + mod_proxy_fcgi | `ProxyTimeout` (없으면 `Timeout`) | 60초 | 600초 이상 |
| IIS (FastCGI) | `activityTimeout` / `requestTimeout` | 70초 / 90초 | 600 이상 / 3600 이상 |

**멈췄을 때**: 실시간 스트리밍(SSE) 모드에서 연결만 끊기고 설치 작업 프로세스가 끝났으면 화면이 새 연결로 남은 작업을 이어 받습니다.
설치 작업 프로세스가 비정상 종료되면(실시간 스트리밍·폴링 모드 모두) 화면이 실패 안내로 바뀝니다
(진행이 90초 이상 없으면 「설치가 응답하지 않습니다」).
이미 끝난 작업은 보존되므로 실패 화면의 **재시도** 를 누르면 끊긴 작업부터 이어서 설치합니다.
원인은 `storage/logs/installation.log` 와 PHP 오류 로그(`Maximum execution time` 등)에서 확인할 수 있습니다.
설치를 띄운 브라우저를 닫았다면 같은 브라우저로 `/install` 에 다시 접속하거나, 다른 브라우저에서 복구 토큰으로 소유권을 되찾은 뒤 이어서 진행합니다.

---

## 설치 마법사 보안

### 설치를 시작한 브라우저만 설치를 진행합니다

설치 마법사의 3단계(설치 정보 입력)를 처음 통과한 브라우저가 그 설치의 소유자가 됩니다. 이후 설치 설정 저장·확장 선택·설치 시작·중단·초기화는 그 브라우저에서만 할 수 있고, 다른 브라우저로 `/install` 에 접속하면 「다른 세션에서 진행 중인 설치」 화면만 보입니다.

- **복구 토큰**: 3단계를 통과하면 4·5단계 화면 위쪽에 `xxxx-xxxx-…` 형태의 복구 토큰이 표시됩니다. 설치 도중 브라우저를 닫거나 세션이 만료되어 설치를 이어갈 수 없게 되면, 다른 브라우저에서 이 토큰을 입력해 소유권을 되찾을 수 있습니다. 토큰은 한 번 쓰면 새 토큰으로 바뀌므로, 되찾은 뒤 화면에 표시되는 새 토큰을 다시 보관하세요.
- **토큰을 잃어버렸다면**: 서버에서 `storage/installer-state.json` 을 삭제한 뒤 처음부터 다시 설치합니다.
- 같은 브라우저를 계속 쓰는 동안에는 새로고침·재접속해도 토큰 없이 그대로 이어집니다.
- DB 연결 테스트를 통과한 뒤 연결 설정(호스트·포트·DB·계정·비밀번호·테이블 접두사)을 바꾸면 3단계를 통과할 수 없습니다. 바꾼 설정으로 연결 테스트를 다시 하세요.
- 기존 테이블 삭제는 연결 테스트 결과 화면에서 동의한 경우에만, 그 테스트 때 확인한 테이블 목록이 바뀌지 않았을 때만 수행됩니다. 조건이 맞지 않으면 삭제하지 않고 설치를 진행하며 설치 로그에 경고를 남깁니다.

### 운영 서버에서는 설치 중 접근을 제한하세요

위 보호는 애플리케이션 단의 1차 방어입니다. 인터넷에 공개된 서버에서 설치한다면 설치하는 동안 `/install` 경로를 설치자의 IP 나 관리망에서만 열어 두는 것을 권장합니다.

```nginx
# 설치하는 동안만 — 설치가 끝나면 이 블록을 지우거나 deny all 로 바꿉니다
location ^~ /install {
    allow 203.0.113.10;   # 설치자 IP
    deny all;
    try_files $uri $uri/ /install/index.php?$query_string;
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass php_upstream;
    }
}
```

설치가 끝나면 인스톨러는 자동으로 닫히지만(HTTP 410), 운영 환경에서는 웹 서버에서 `/install` 경로를 막거나 `public/install` 디렉토리를 삭제해 두는 것이 가장 안전합니다.

---

## 설치 후 확인

설치가 완료되면 아래 페이지에 접근할 수 있습니다.

| 페이지 | URL | 비고 |
|--------|-----|------|
| **관리자 페이지** | `http://도메인/admin` | |
| **사용자 페이지** | `http://도메인/` | 사용자 템플릿 설치 필수 |

> 사용자 페이지는 사용자 템플릿이 설치되어 있어야 접근할 수 있습니다. 인스톨러에서 사용자 템플릿을 함께 설치하거나, 관리자 페이지에서 템플릿을 먼저 설치해 주세요.

### 파일 권한 (설치 후 확인)

POSIX 권한 모델 (Linux/macOS/BSD) 환경에서 웹 서버 실행 계정이 쓸 수 있어야 하는 위치는 다음과 같습니다. Windows 환경에서는 해당하지 않습니다.

| 위치 | 필요한 이유 |
|------|------------|
| `storage/` · `bootstrap/cache` | 애플리케이션 동작에 항상 필요 (로그·캐시·세션·업로드·런타임 캐시) |
| `modules/` · `plugins/` · `templates/` · `public/build` | 관리자 화면에서 확장(모듈/플러그인/템플릿)을 설치·업데이트·삭제할 때 필요 |

```bash
sudo chown -R www-data:www-data storage bootstrap/cache modules plugins templates public/build
```

**`vendor/` 에는 쓰기 권한이 필요하지 않습니다.** 확장의 `vendor/` 는 설치·업데이트 시점에만 기록되며, 애플리케이션이 동작하면서 만드는 런타임 캐시는 모두 `storage/` 아래에 기록됩니다. 명령줄로 설치·업데이트를 수행한다면 그 계정만 쓸 수 있으면 됩니다.

전체 권한 모델(그룹 공유 방식 A / 소유자 통일 방식 B / ACL 방식 C 와 umask 운영)은 [docs/requirements.md](docs/requirements.md) "파일 권한 및 umask 운영 방식" 절을 참고하세요.

### 명령줄·cron 실행 계정

`php artisan` 명령과 cron 은 **웹 서버 실행 계정으로** 실행합니다 (예: `sudo -u www-data php artisan …`, 또는 `crontab -u www-data -e` 로 등록). 대부분의 명령이 캐시·병합 번들·임시 파일을 만드는데, root 나 다른 계정으로 실행하면 그 산출물이 그 계정 소유로 남아 이후 웹 요청이 같은 자리에 쓰려는 순간 `Permission denied` 로 500 을 낼 수 있습니다. 이 문제는 특정 명령의 결함이 아니라 캐시를 건드리는 모든 명령에 공통이므로, 계정을 맞추는 것이 유일한 해법입니다.

예외는 코어 업데이트(`php artisan core:update`)입니다. 이 명령은 `.env` 등 웹 계정이 쓸 수 없는 파일까지 고치므로 `sudo` 를 권장하며, 실행이 끝날 때 자기가 만든 파일의 소유권을 되돌리는 절차가 내장되어 있습니다.

---

## 업그레이드

이미 운영 중인 그누보드7을 새 버전으로 업그레이드할 때의 절차입니다. 신버전 ZIP 또는 git pull 로 파일만 덮어쓰면 **데이터베이스 마이그레이션, 데이터 시드, 확장(모듈/플러그인/템플릿) 재동기화가 함께 수행되지 않아** 게시판/회원/상품 데이터 누락이나 부정합 부팅 실패가 발생합니다. 반드시 아래 절차를 따라주세요.

### 개요

업그레이드를 실행하는 경로는 둘이며 **하는 일은 같습니다.**

| 경로 | 어디서 | 이럴 때 |
|------|--------|---------|
| 관리자 화면 | 환경설정 > **업데이트** 탭 | SSH 를 쓸 수 없는 호스팅 ([방법 6](#방법-6-cli-없는-호스팅)) · 터미널을 열지 않고 끝내고 싶을 때 |
| 명령줄 | `php artisan core:update` | 서버 터미널을 쓸 수 있을 때 (배포 자동화·다수 사이트 운영. 확인 질문에 답할 수 없는 자동화에서는 `--yes` 를 붙입니다. 없으면 업데이트를 시작하지 않고 종료 코드 1 로 끝납니다) |

두 경로 모두 아래 작업을 수행합니다.

- 신버전 다운로드 및 압축 해제 (GitHub Release 또는 지정 ZIP)
- 자동 백업 생성 (실패 시 자동 롤백)
- 유지보수 모드 자동 진입
- 데이터베이스 마이그레이션 실행
- 업그레이드 스텝 실행 (버전별 데이터 보정)
- 번들 확장 자동 재동기화
- 캐시 정리 및 유지보수 모드 해제

### 업그레이드 사전 준비

업그레이드 전 다음을 확인하세요.

1. **데이터베이스 백업** (필수)

    ```bash
    mysqldump -u DB사용자 -p DB이름 > backup-$(date +%Y%m%d).sql
    ```

2. **`.env` 따옴표 짝 확인** — `.env` 를 직접 고친 적이 있다면 따옴표로 시작한 값(예: `MAIL_FROM_NAME="그누보드`)이 닫혀 있는지 확인합니다. 7.1.4 부터 닫는 따옴표가 빠진 `.env` 는 사이트가 시작되지 않고 「Encountered a missing closing quote」 오류를 냅니다(종전에는 그 줄 아래 설정이 조용히 무시됐습니다). `config/cache.php` 를 직접 고쳐 쓰는 사이트는 file 스토어의 `lock_path` 를 `path` 와 다른 폴더로 맞춥니다(7.1.5 부터 캐시 잠금을 `storage/framework/cache/locks` 에 따로 둡니다).

3. **활성 디렉토리 백업 권장** — 직접 수정한 코드나 외부 확장(`_bundled` 에 포함되지 않은 GitHub install 확장) 이 있다면 다음 4개 디렉토리를 별도 위치로 백업하세요.

    ```bash
    tar -czf extensions-backup-$(date +%Y%m%d).tar.gz modules plugins templates lang-packs
    ```

4. **실행 경로 결정** — 서버 터미널(SSH)을 쓸 수 있으면 명령줄 경로가 표준입니다. 쓸 수 없으면 관리자 화면 경로를 쓰며, 이때는 **바뀔 파일들에 웹 서버 계정의 쓰기 권한**이 있어야 합니다. 그 판정은 업데이트 시작 화면이 누르기 전에 보여 줍니다.

5. **백업 공간 확보** — 두 경로 모두 파일을 바꾸기 전에 백업본을 만듭니다. 새 버전과 백업본을 함께 둘 여유 공간이 필요합니다. 관리자 화면은 시작 화면에서, 명령줄은 내려받기 전에 공간을 확인하고, 부족하면 사이트를 바꾸지 않고 멈춥니다. 사이트 용량 한도가 있는 호스팅은 `.env` 의 `G7_UPDATE_DISK_BUDGET`(MB)으로 판정 기준을 맞추고, 확보 방법은 [Cafe24 에서 업데이트](#cafe24-에서-업데이트) 절을 봅니다. 미리 한 번에 확인하려면 `php artisan core:doctor` 를 실행합니다.

> 이 문서와 화면이 안내하는 `php artisan …` 의 `php` 는 서버의 PHP 경로로 바꿔 칩니다(예: `/usr/local/php84/bin/php artisan …`). 명령줄에서 실행 중인 그누보드7 이 출력하는 안내 명령은 이미 그 경로로 나옵니다.

### 방법 1: 관리자 화면에서 업데이트 (CLI 없는 환경 포함)

터미널 없이 버튼만으로 진행하는 경로입니다. 서버 명령을 쓸 수 없는 호스팅에서 코어를 올리는 유일한 수단이기도 합니다.

#### 준비

- **코어 업데이트 권한** — 설정 수정 권한과 분리되어 있으며 최고관리자 역할에 기본 부여됩니다. 권한이 없는 관리자에게는 업데이트 영역이 **보이지 않습니다**.
- **쓰기 권한** — 바뀔 파일들을 웹 서버 계정이 쓸 수 있어야 합니다. 시작 화면이 미리 확인해, 쓸 수 없는 경로가 있으면 **그 목록과 함께 시작을 막습니다**. 이때 권한을 임의로 바꾸거나 파일 소유자를 변경하지는 않습니다.

#### 절차

1. 관리자 페이지 로그인 → **환경설정 > 업데이트** 탭으로 이동합니다.
2. 새 버전이 있으면 버전과 변경사항이 표시됩니다.
3. 시작 전 선택 항목을 확인합니다. 이 선택은 **그 실행에만** 적용되며 설정으로 저장되지 않습니다.

   | 항목 | 기본값 | 설명 |
   |------|--------|------|
   | 번들 확장·언어팩 함께 업데이트 | 켬 | 코어와 함께 배포되는 모듈·플러그인·템플릿·언어팩을 같이 올립니다. |
   | 검색 인덱스 다시 만들기 | 끔 | 전체 재색인은 사이트 부하가 큽니다. 필요할 때만 켭니다. |
   | 레이아웃 처리 | 새 버전으로 덮어쓰기 | 직접 수정한 레이아웃이 있으면 그 개수와 함께 보존을 권합니다. |

4. **[업데이트 시작]** 을 누릅니다. 사이트는 점검 모드로 전환됩니다.
5. 진행 화면이 단계와 현재 작업을 표시합니다. **한 요청이 한 단계씩** 처리하므로 서버의 실행 시간 제한에 걸리지 않고, 새로고침하거나 브라우저를 닫았다 들어와도 **진행하던 지점부터 이어서** 진행합니다.
6. 완료되면 점검 모드가 자동으로 해제됩니다.

#### 중간에 실패하면

별도 조작 없이 백업본으로 되돌립니다. 실패 화면은 「어느 단계에서 왜 실패했는지」와 함께 **「되돌렸으며 사이트는 정상 동작한다」** 를 먼저 보여 줍니다. 되돌리기까지 실패한 경우에만 수동 복구 절차와 백업 위치·실패 기록 경로를 안내합니다.

실행·성공·실패는 활동 기록에 남으므로 나중에 언제 누가 올렸는지 확인할 수 있습니다.

#### 새 버전을 서버가 내려받을 수 없다면 — 올려 둔 ZIP 으로 업데이트

외부 접속이 막힌 서버를 위한 경로입니다. 「고급」 안에 있습니다.

1. GitHub 릴리스 페이지에서 해당 버전의 ZIP 을 내려받습니다.
2. FTP 로 `storage/app/core_pending` 에 그 파일을 올립니다. 같은 릴리스의 서명 파일(`g7-<버전>.sig.json`, 예: `g7-7.2.1.zip` 옆의 `g7-7.2.1.sig.json`)도 함께 내려받아 **ZIP 옆에** 올립니다. 7.2.1 이상 사이트는 이 이름과 `g7-<버전>.zip.sig.json` 을 모두 찾고, 7.2.0 사이트는 `g7-<버전>.zip.sig.json` 만 찾으므로 이름을 바꿔 올립니다([7.2.0 에서 7.2.1 로 올릴 때](#720-에서-721-로-올릴-때)). 서명 파일이 없으면 「서명 없는 패키지」 확인을 한 번 더 받고, 환경설정 > 보안의 「미서명 패키지 차단」이 켜져 있으면 거부됩니다([확장 패키지 서명](docs/extension/package-signing.md)).
3. 업데이트 탭의 「고급」 → **직접 올린 ZIP 으로 업데이트** 에서 파일 이름을 고릅니다.
4. 이후 과정은 자동 내려받기와 완전히 같습니다. 버전 비교도 똑같이 적용됩니다.

> 파일이 놓일 디렉토리는 서버가 정하고 화면은 **이름만** 받습니다. 그 디렉토리 밖을 가리키는 이름은 거부됩니다.

#### 버전 확인만 하고 싶을 때

**환경설정 > 정보** 탭의 [업데이트 확인] 으로 최신 버전과 변경사항만 볼 수 있습니다. 여기서는 적용하지 않습니다.

### 방법 2: CLI 자동 업그레이드 (표준 절차)

대다수 환경에서 권장되는 절차입니다.

```bash
sudo php artisan core:update
```

설치하지 않았고 이 프로젝트에도 없는 공식 번들 확장(새 판에 처음 들어온 플러그인 등)은 묻는 질문에서 배치하지 않음·모두·골라서 중 고릅니다. 답할 수 없는 실행은 배치하지 않으며, `--bundled-sources=none|all|식별자,…` 로 미리 정할 수 있습니다. 나중에 필요해지면 `php artisan core:bundled-sources list` 로 보고 `place <식별자>` 로 배치하고, 쓰지 않는 번들 원본은 `prune`(기본 미리보기, `--force` 로 실행)으로 정리합니다.

#### `sudo` 가 권장되는 이유

업그레이드는 다음 파일들을 수정·생성하므로, 운영 환경에서 일반 사용자 권한으로 모두 접근 가능한 경우가 드뭅니다.

- `.env` — `APP_VERSION` 갱신 (보안상 `0600` 또는 `0640` 권한, 소유자는 보통 웹 서버 사용자 `www-data` · `nginx` · `apache` 등)
- `bootstrap/cache/` — 설정·라우트·서비스 캐시 갱신
- `storage/framework/`, `storage/logs/` — 캐시·로그 파일 생성
- `modules/`, `plugins/`, `templates/`, `lang-packs/` — 확장 재동기화

`sudo` 로 root 권한을 위임받으면 위 파일들의 소유자가 누구든(웹 서버 사용자 또는 별도 배포 사용자) 권한 충돌 없이 한 번에 처리할 수 있습니다. 업그레이드 도중 `.env` 머지 단계는 기존 소유자·그룹을 그대로 보존하므로, root 로 실행해도 파일 권한이 임의로 변경되지 않습니다.

#### `sudo` 없이 실행해도 되는 환경

- 소유자가 명령줄 사용자와 일치하는 **단일 사용자 호스팅** (Cafe24 등 공유 호스팅, 개인 VPS 의 사용자 계정 운영) — 그냥 `php artisan core:update` 실행. 명령줄 `php` 가 8.2 미만이면 전체 경로(예: `/usr/local/php84/bin/php artisan core:update`)로 실행하고, `.env` 에 `PHP_BINARY=` 로 같은 경로를 적어 하위 작업도 그 PHP 로 돌게 합니다.
- **Windows (XAMPP/Laragon 등)** — 관리자 권한 PowerShell 에서 `php artisan core:update` 실행

> 자신의 환경이 어느 쪽인지 확인하려면 `ls -l .env` 의 소유자(세 번째 컬럼) 가 명령줄 로그인 사용자와 일치하는지 보세요. 일치하면 `sudo` 없이 실행 가능합니다.

#### 터미널 없이 실행할 때 (배포 스크립트·스케줄러)

`core:update` 는 진행하기 전에 확인을 묻습니다. 답을 받을 수 없는 실행(배포 스크립트, 스케줄러, `--no-interaction`)에서는 `--yes` 를 붙여야 진행합니다.

```bash
sudo php artisan core:update --yes
```

`--yes` 없이 실행하면 「확인이 필요한 작업이라 실행하지 않았습니다」 경고와 함께 종료 코드 1 로 끝납니다(7.1.6 이전 판은 아무 일도 하지 않고 종료 코드 0 으로 끝났습니다). `--force` 는 버전 비교를 건너뛰는 옵션이며 확인을 대신하지 않습니다. 확장 업데이트(`module:update`·`plugin:update`·`template:update`·`language-pack:update`)와 삭제 명령도 같은 `--yes` 를 받습니다.

7.2.0 부터는 패키지 서명도 확인합니다. 7.2.3 부터는 서버에 `sodium` 확장이 없어도 함께 들어 있는 순수 PHP 구현으로 서명을 확인합니다. 답할 수 없는 실행에서 서명 없는 배포본(또는 `.env` 의 `G7_SIGNATURE_BACKEND=none` 으로 확인을 끈 경우)은 `--allow-unsigned` 를 붙여야 진행하며, `--yes`·`--force` 는 이 확인을 대신하지 않습니다. 환경설정 「미서명 패키지 차단」이 켜져 있으면 `--allow-unsigned` 도 무시됩니다.

```bash
sudo php artisan core:update --yes --allow-unsigned   # 서명 없는 배포본을 받아야 할 때만
```

배포 스크립트는 종료 코드로 결과를 판정합니다. `0` 성공, `1` 실패·확인 거절, **`75` 재개 필요**(업그레이드 스텝을 새 프로세스로 이어야 해 멈춤 — 출력된 `core:execute-upgrade-steps …` 명령을 이어서 실행)입니다. 전체 표는 [docs/cheatsheet.md](docs/cheatsheet.md) 를 봅니다.

### 방법 3: 수동 ZIP 업그레이드 (GitHub 에서 받기 어려운 환경)

서버가 GitHub 에 연결할 수 없거나 특정 버전으로 올릴 때는 GitHub Release ZIP 을 직접 다운로드한 뒤 압축 해제 경로를 지정해 업그레이드합니다.

> **이 방법도 PHP `zip` 확장이 필요합니다.** `zip` 은 필수 확장입니다([docs/requirements.md §1.4](docs/requirements.md#14-php-확장-모듈)). 7.1.3 부터 코어·확장 업데이트는 시스템 `unzip` 명령으로 대신 풀지 않고, 7.1.4 부터 코어 업데이트는 새 코어의 필수 PHP 확장이 서버에 없으면 `--source` 로 지정해도 시작하지 않습니다. `php -m` 에 `zip` 이 없으면 먼저 설치한 뒤 업데이트하세요.

```bash
# 1. GitHub 릴리스 페이지에서 ZIP 다운로드 후 서버에 압축 해제
wget https://github.com/gnuboard/g7/releases/download/<버전>/<파일명>.zip
unzip <파일명>.zip -d /tmp/g7-new

# 2. 압축 해제된 경로를 지정하여 업데이트 실행
sudo php artisan core:update --source=/tmp/g7-new
```

`--source=` 옵션은 다운로드 단계를 건너뛰고 지정 경로의 파일을 신버전으로 간주합니다. 풀어 둔 디렉터리는 배포 패키지가 아니므로 서명 확인 대상이 아닙니다.

압축을 풀지 않고 ZIP 그대로 지정하려면 `--zip=` 을 씁니다. 이때는 서명을 확인하므로 같은 릴리스의 서명 파일 `g7-<버전>.sig.json` 을 ZIP 옆에 두거나 `--signature=` 로 경로를 줍니다. 7.2.0 에서 실행하면 ZIP 옆의 `g7-<버전>.zip.sig.json` 만 자동으로 찾으므로 `--signature=` 로 지정합니다.

```bash
sudo php artisan core:update --zip=/tmp/g7-<버전>.zip                       # ZIP 옆 g7-<버전>.sig.json(또는 g7-<버전>.zip.sig.json) 자동 사용
sudo php artisan core:update --zip=/tmp/g7-<버전>.zip --signature=/tmp/g7-<버전>.sig.json
```

### 사용자군별 단계적 업그레이드

여러 베타 버전을 건너뛰고 한 번에 최신 버전으로 올리는 것은 권장하지 않습니다. 중간 버전의 업그레이드 스텝이 이전 버전 메모리에 없는 신규 코드에 의존하여 부팅 실패 위험이 있습니다.

| 현재 버전 | 권장 경로 |
|----------|----------|
| **beta.5 이상** | `sudo php artisan core:update` 1회로 최신 버전까지 자동 처리 |
| **beta.3 / beta.4** | beta.5 → 최신 순서로 2회 분할 실행. 각 단계 후 `.env` `APP_VERSION` 이 자동 갱신되므로 같은 명령을 반복 실행 |
| **beta.1 / beta.2** | beta.2 → beta.3 → beta.4 → beta.5 → 최신 순으로 단계별 진행 |
| **beta.4 도중 fatal 후 중단** | `.env` `APP_VERSION` 을 변경하지 말고 `php artisan core:update --force` 재실행. 새 자식 프로세스가 신버전 메모리로 부팅되어 남은 스텝이 멱등 적용됨 |

특정 베타 버전으로의 단계 업그레이드는 `--source=` 또는 `--zip=` 옵션으로 해당 버전 릴리스 ZIP 을 지정하여 진행합니다.

> 버전별로 업데이트 전후에 확인할 것은 업그레이드 안내 문서에 모아 둡니다 — [7.2.x 패치 판](docs/upgrade/7.2.x-patches.md) · [7.1.x → 7.2.0](docs/upgrade/7.1.x-to-7.2.0.md) · [7.0.x → 7.1.0](docs/upgrade/7.0.x-to-7.1.0.md). 베타 시절 판의 분기는 [CHANGELOG.md](CHANGELOG.md) 의 해당 버전 "Upgrade Notice" 섹션을 참고하세요.

#### 7.2.0 에서 7.2.1 로 올릴 때

7.2.1 릴리스의 서명 파일 이름은 `g7-7.2.1.sig.json` 입니다(`g7-7.2.1.zip` 옆). 7.2.0 의 업데이터는 이 이름을 찾지 못하므로, 관리자 화면 자동 업데이트에서는 「서명이 없는 패키지입니다」 안내와 「미서명으로 계속」이 한 번 나옵니다. 그대로 눌러 진행하면 됩니다. 7.2.1 부터는 자동 업데이트에서 서명을 확인하므로 다음 업데이트부터는 이 확인이 나오지 않습니다.

서명까지 확인하고 올리려면 `g7-7.2.1.zip` 과 `g7-7.2.1.sig.json` 을 내려받아 다음 중 하나로 진행합니다.

- 관리자 화면 — 서명 파일 이름을 `g7-7.2.1.zip.sig.json` 으로 바꿔 ZIP 과 함께 `storage/app/core_pending` 에 올리고 [올려 둔 ZIP 으로 업데이트](#새-버전을-서버가-내려받을-수-없다면--올려-둔-zip-으로-업데이트)합니다.
- 명령줄 — `php artisan core:update --zip=g7-7.2.1.zip --signature=g7-7.2.1.sig.json`

#### 개발자 화면 자리(custom)가 있는 사이트

7.2.0 부터 개발자가 직접 만든 화면을 두는 예약 자리(`routes/custom.php`·`app/Custom`·`custom/` 등)를 코어 업데이트가 덮지도 지우지도 않습니다. 업데이트 패키지에 이 자리의 파일이 들어 있거나(목록은 `.env` 의 `G7_UPDATE_RESERVED_PATHS` 로 조정), `custom/composer.json` 의 개발자 패키지가 새 코어와 맞지 않으면 **아무 파일도 바꾸기 전에 멈추고** 표로 알립니다. 관리자 화면 업데이트도 같습니다. 해결 순서는 [개발자 화면 만들기](docs/custom-development.md) 를 봅니다.

### 권한/캐시 트러블슈팅

업그레이드 도중 또는 직후 사이트가 응답하지 않는 경우, 다음을 확인합니다. 본 절의 `chmod`/`chown`/`chgrp` 명령은 POSIX 권한 모델 (Linux/macOS/BSD) 환경 전용이며, Windows 환경에서는 해당하지 않습니다.

#### `.env` 를 고쳤는데 반영되지 않는 경우 (설치 잔여 파일)

웹 설치는 진행 중 DB 접속 정보와 `APP_KEY` 를 `storage/installer/runtime.php` 에 잠깐 두고, 설치가 끝나면 `.env` 에 합친 뒤 지웁니다. 이 파일을 지우지 못한 채 설치가 끝난 사이트에서는 그 파일의 값이 `.env` 대신 쓰여, 서버를 옮기며 `.env` 의 DB 정보를 고쳐도 옛 DB 로 접속했습니다.

- **7.1.6 이상**: 코어 업데이트가 이 파일의 값을 `.env` 로 옮기고 파일을 지웁니다(바꾼 것이 있으면 `.env.bak-7.1.6-<시각>` 사본을 남깁니다). 업데이트 뒤에는 `.env` 만 고치면 됩니다. 새로 설치할 때도 파일을 지우지 못하면 내용을 비웁니다. 터미널 설치는 완료 화면에 「설치 잔여 파일을 지우지 못했습니다」 라고 알립니다(웹 설치는 완료 화면을 보낸 뒤에 정리하므로 화면에 알리지 않습니다 — 아래 「확인」으로 살펴보세요).
- **확인**: `ls storage/installer/` 에 `runtime.php` 가 있으면 남아 있는 것입니다.
- **손으로 정리할 때**: 파일을 지우기 **전에** `.env` 의 `DB_WRITE_*` · `DB_PREFIX` · `APP_KEY` 가 채워져 있는지 확인하세요. `.env` 의 이 칸들이 비어 있고 `runtime.php` 로만 돌던 사이트는 파일만 지우면 접속하지 못합니다. 특히 `APP_KEY` 는 `runtime.php` 의 값을 그대로 옮겨야 합니다 — 키가 바뀌면 암호화해 저장한 설정과 로그인 세션을 읽지 못합니다.

서버를 옮기는 전체 절차는 [서버 이전 안내](docs/backend/server-migration.md)를 참고하세요.

#### `.env` 읽기 실패 (`Permission denied`)

```bash
ls -l .env
# -rw------- 1 www-data www-data ... .env   ← 세 번째 컬럼이 소유자
```

대부분의 경우 `sudo php artisan core:update` 로 재실행하면 root 권한으로 소유자에 관계없이 접근됩니다. 권한 보안을 강화하려면 본 문서 [`.env` 권한 강화 (선택)](#env-권한-강화-선택) 섹션의 `0600` / `0640` 가이드를 참고하세요. 명령줄 사용자와 웹 서버 사용자가 다른 환경에서는 `0640` + 웹 서버 그룹 부여가 안전한 절충안입니다.

#### `bootstrap/cache` 쓰기 실패

```bash
sudo chown -R www-data:www-data bootstrap/cache storage
```

소유자를 웹 서버 사용자로 일괄 정렬한 뒤 업그레이드를 재실행합니다.

#### 업데이트 뒤 아이콘·글꼴이 빠지거나 `/build/ext` 가 403

업데이트 뒤 화면 위에 「항목을 불러오지 못했습니다. pretendard, fontawesome」 같은 안내가 뜨거나 `/build/ext/…` 요청이 403 이면, 웹서버 계정이 정적 게시 폴더를 읽지 못하는 것입니다. 확장 폴더를 `0770` 처럼 좁게 둔 사이트나 파일 기본 권한을 좁게 쓰는 서버(umask `0027`·`0077`)에서 7.1.5 이전 판의 업데이트가 이렇게 만들 수 있었습니다(7.1.6 에서 고침). 읽기 권한을 돌려줍니다.

```bash
sudo chmod o+rx public/build/ext
```

#### 업그레이드 도중 자동 롤백 후 부팅 실패

beta.6 이상에서는 자동 롤백 후 잔존 파일을 추가 진단하는 `hotfix:rollback-stale-files` 커맨드가 제공됩니다.

```bash
# 진단 모드 (실제 삭제 없음)
sudo php artisan hotfix:rollback-stale-files

# 운영자 확인 후 실제 정리 (답할 수 없는 실행에서는 --yes 를 붙입니다)
sudo php artisan hotfix:rollback-stale-files --prune
```

### 업그레이드 후 확인

업그레이드가 끝나면 다음을 점검합니다.

1. 관리자 페이지 > **환경설정 > 정보** 에서 G7 버전이 갱신되었는지 확인
2. **확장 > 모듈/플러그인/템플릿** 목록이 모두 정상 표시되는지 확인
3. 사용자 페이지 진입하여 기존 콘텐츠(게시판/상품/페이지) 가 정상 노출되는지 확인
4. `storage/logs/laravel.log` 에 신규 에러가 누적되지 않는지 확인

---

## 프로덕션 환경 추가 설정

프로덕션 환경에서는 아래 항목을 추가로 설정하는 것을 권장합니다.

### HTTPS 설정

프로덕션 환경에서는 HTTPS를 사용해야 합니다. `.env` 파일에서 `APP_URL`을 `https://`로 설정하세요.

`APP_URL` 은 명령줄 실행·큐 워커·메일 발송처럼 **요청이 없는 맥락**에서 절대 URL 을 만들 때의
기준입니다. 웹 요청에서 만들어지는 절대 URL(화면 자산, 콜백 주소 등)은 `APP_URL` 이 아니라
**요청 자체의 스킴과 호스트**를 따릅니다.

따라서 TLS 를 앞단에서 처리하고 사이트에는 HTTP 로 전달하는 구성(AWS ALB, CloudFront,
Cloudflare, nginx 리버스 프록시, ngrok)에서는 `APP_URL` 만 `https://` 로 두어서는 부족합니다.
사이트가 접속 주소와 방문자 IP 를 올바르게 인식하려면 `.env` 에 `TRUSTED_PROXIES` 를 함께
지정해야 합니다.

```dotenv
# 프록시 뒤에서 구동하는 경우에만 지정합니다 (미설정이 기본값).
TRUSTED_PROXIES=*
```

지정하지 않으면 화면이 표시되지 않거나(혼합 콘텐츠 차단), 결제 통보가 수신되지 않고, 모든
방문자가 같은 IP 로 기록됩니다. 값 선택 기준과 도입 시 후속 조치는
[docs/backend/reverse-proxy.md](docs/backend/reverse-proxy.md) 를 참고하세요.

`.env` 를 고칠 수 없는 호스팅에서는 관리자 **환경설정 > 고급** 의 신뢰 프록시 설정으로 같은 값을
고릅니다(7.2.0). 저장하기 전에 [이 값으로 지금 검사] 로 방문자 IP 와 HTTPS 인식이 어떻게 달라지는지
확인할 수 있습니다. `.env` 에 이미 값을 적어 둔 사이트는 그 값이 화면에 그대로 보이며 업그레이드만으로
바뀌지 않습니다.

환경설정 > 보안의 **「HTTPS 강제 적용」** 을 켜면 http 요청을 https 로 이동시킵니다(GET 301, 그 밖 308).
프록시 뒤에서는 위 신뢰 프록시 설정이 있어야 https 요청으로 인정되며, 없으면 이동이 끝없이 반복됩니다.
관리자 화면에 들어갈 수 없게 되었다면 서버에서 끕니다.

```bash
php artisan settings:set security.force_https false
```

상세는 [docs/backend/middleware.md](docs/backend/middleware.md) 「HTTPS 강제 이동」.

### 사이트 주소(APP_URL)와 허용 도메인

`APP_URL` 은 **방문자가 실제로 접속하는 사이트 주소**여야 합니다(예: `https://www.example.com`).
검색엔진용 화면의 대표 주소(canonical·og:url)와 그 화면을 채우는 내부 데이터 호출이 요청의 Host
헤더가 아니라 이 값을 기준으로 만들어지기 때문입니다 — Host 헤더는 방문자가 위조할 수 있습니다.
설치 뒤 도메인을 옮겼다면 `APP_URL` 도 함께 바꾸세요.

운영 환경에서는 요청 Host 가 `APP_URL` 의 도메인(하위 도메인 포함)이 아니면 요청을 받지 않습니다.
다른 도메인으로도 같은 사이트를 서빙한다면 콤마로 나열합니다.

```dotenv
# APP_URL 과 다른 도메인으로도 접속하는 경우에만 지정합니다.
TRUSTED_HOSTS=example.org,www.example.org
```

도메인이 맞지 않아 사이트 전체가 열리지 않을 때의 비상 조치는 `TRUSTED_HOSTS_ENABLED=false` 이며,
근본 해결은 `APP_URL` 을 실제 주소로 맞추거나 `TRUSTED_HOSTS` 에 추가하는 것입니다.

허용 도메인 검사는 하위 도메인과 포트까지는 구분하지 않습니다. 그래서 `APP_URL` 이 아닌 주소
(하위 도메인·다른 포트·`TRUSTED_HOSTS` 의 별칭 도메인)로 들어온 **화면 요청은 같은 경로의 `APP_URL`
주소로 이동**합니다(301). 본인인증·결제가 사이트 주소 한 곳에서만 진행되도록 하기 위한 것이며,
API·결제·본인인증 콜백·사이트맵·정적 파일은 이동하지 않습니다. 별칭 도메인을 각각 독립된 주소로
보여줘야 한다면 다음 한 줄로 끌 수 있습니다.

```dotenv
CANONICAL_HOST_REDIRECT=false
```

### `.env` 를 운영 기준값으로 삼기 (선택)

기본 설계에서 **관리자 환경설정 화면이 운영 기준**입니다. 설치가 끝나면 메일·드라이버·디버그
같은 항목은 화면에서 관리하며, 그 값이 `.env` 의 같은 항목보다 우선합니다. 설치 마법사가
초기값을 저장하므로 **설치 직후부터** 그 우선순위가 적용됩니다.

컨테이너·구성 관리 도구·다중 서버처럼 `.env` 를 배포 기준값으로 관리하는 환경에서는 이
우선순위를 뒤집을 수 있습니다. `.env` 에 다음 한 줄을 추가하세요.

```dotenv
G7_ENV_PRIORITY=true
```

켜면 **`.env` 에 값이 적혀 있는 항목만** 화면 저장값의 영향을 받지 않습니다. 그 항목들은
관리자 화면에서 편집 불가로 표시되고, 화면에는 실제로 적용 중인 값이 나타납니다. 값이 비어
있거나 줄이 없는 항목은 종전대로 화면에서 관리합니다.

주의할 점:

- `.env.example` 은 `APP_NAME`, `LOG_LEVEL`, `G7_UPDATE_GITHUB_URL` 등에 값을 채워 배포합니다.
  그 파일을 복사해 쓰고 있다면 스위치를 켜는 즉시 **그 항목들도 함께 잠깁니다.** 화면에서
  관리하고 싶은 항목은 값을 비우거나(`KEY=`) 줄을 지우세요.
- `.env` 에 `BROADCAST_CONNECTION` 이나 `REVERB_*` 를 적으면 웹소켓 사용 여부까지 `.env` 가
  결정합니다. 관리자 화면의 웹소켓 토글은 그 설치에서 동작하지 않습니다.
- `.env` 만 고친 경우에는 `php artisan config:cache` 를 다시 실행해야 반영됩니다. 관리자
  화면에서 저장하는 경우에는 자동으로 처리됩니다.
- 비밀번호·시크릿·토큰 같은 값은 잠금 표시만 되고 화면에 나타나지 않습니다.

스위치를 넣지 않으면 아무 것도 달라지지 않습니다(기존 설치 무영향).

### `.env` 권한 강화 (선택)

`.env` 는 DB 비밀번호와 `APP_KEY` 등 평문 자격증명을 포함합니다. 인스톨러는 설치 직후 `.env` 의 권한을 임의로 변경하지 않으므로, 운영자가 환경에 맞춰 직접 강화 권한을 적용할 수 있습니다.

- 가장 안전한 권한은 `0600` (소유자만 읽기·쓰기) 입니다. 다만 `0600` 적용 전에 **`.env` 의 소유자가 웹 서버 실행 사용자와 동일해야** 합니다. 소유자가 다른데 `0600` 으로 변경하면 웹 서버가 `.env` 를 읽지 못해 사이트가 응답하지 않습니다.

- **단일 사용자 환경** (예: 카페24 등 명령줄 사용자와 웹 서버 사용자가 같은 경우):

    ```bash
    sudo chown www-data:www-data .env
    sudo chmod 600 .env
    ```

- **자체 구축 서버** (명령줄 사용자 `jjh` 등과 웹 서버 사용자 `www-data` 가 다른 경우):

    ```bash
    sudo chgrp www-data .env
    sudo chmod 640 .env
    ```

    웹 서버는 그룹 멤버로 읽기만 허용되고, 명령줄 사용자는 직접 수정할 수 있는 절충안입니다.

인스톨러 Step 5 완료 화면은 현재 `.env` 권한이 `0600` 이 아닐 경우 위 두 명령 예시를 조건부로 표시합니다.

### 데몬 프로세스

상시 실행이 필요한 프로세스입니다. Supervisor 등을 사용하여 관리합니다.

| 프로세스 | 명령어 | 용도 |
|---------|--------|------|
| 큐 워커 | `php artisan queue:work {연결} --queue={큐,…}` | 비동기 작업 처리 — 환경설정 → 드라이버 → 「큐 워커」에 등록한 연결·큐마다(화면이 명령을 보여 줍니다). 큐 드라이버가 `sync` 면 필요 없음 |
| 긴 작업 워커(등록 시) | `php artisan queue:work database-long --queue=long --timeout=3600` | 통계 재집계·익명화·개인정보 직권 실행. 「큐 워커」에 `database-long`(또는 `redis-long`) 연결과 `long` 큐를 등록했을 때만 |
| 사이트맵 워커 | `php artisan queue:work {연결} --queue=sitemap --timeout=1800` | 사이트맵 생성 전용 큐 — 등록과 무관하게 큐 드라이버 연결에 잡이 쌓이므로 **워커를 1개만** 따로 띄웁니다(「큐 워커」 화면이 이 명령도 보여 줍니다). 띄우지 않으면 사이트맵이 만들어지지 않습니다. 큐 드라이버가 `sync` 면 필요 없음 |
| WebSocket | `php artisan reverb:start` | 실시간 알림 |

### 스케줄러

cron에 아래 항목을 등록합니다.

```bash
* * * * * cd /path/to/g7 && sudo -u www-data php artisan schedule:run >> /dev/null 2>&1
```

웹 서버 계정(`www-data` · `nginx` · `apache` 등)으로 실행해야 합니다 — root 의 crontab 에 그대로 등록하면 매분 캐시 파일이 root 소유로 만들어져 웹 요청이 실패할 수 있습니다. `crontab -u www-data -e` 로 그 계정의 crontab 에 등록하면 `sudo -u` 없이 같은 줄을 씁니다. 「명령줄·cron 실행 계정」 절을 참고하세요.

**등록하지 않으면** — 방문자 통계는 관리자가 통계 화면을 열거나 새로고침할 때 1분 간격으로 집계되어 숫자는 맞춰지지만(설정 「방문자 통계 → 보존 → 집계」에서 끌 수 있습니다), 어제 확정·오래된 데이터 정리·주간/월간 보고서 메일, 주문 자동취소·마일리지 적립 같은 확장의 예약 작업은 동작하지 않습니다. 통계 화면 상단과 수집 진단에 「스케줄러 미가동」 안내가 뜨면 cron 등록을 확인하세요.
cron 을 걸 수 없거나 명령줄 자체를 쓸 수 없는 호스팅에서는 **환경설정 > 시스템 > 예약 작업** 에서 호출 주소를 발급받아 대신 등록합니다 — [방법 6](#방법-6-cli-없는-호스팅) 의 「설치 후 반드시 할 것」을 봅니다. 큐 워커도 상시 실행할 수 없는 환경에서는 설치 프로그램이 큐를 요청 안에서 즉시 처리하도록 설정하므로 별도 조치가 필요 없습니다.

> 상세 내용은 [docs/requirements.md](docs/requirements.md)를 참조하세요.

### 여러 서버가 같은 DB 를 쓸 때

웹 서버를 여러 대 두거나 검수 서버를 같은 DB 에 붙이는 구성에서는 다음을 정합니다(7.2.0).

| `.env` | 용도 |
|--------|------|
| `G7_SCHEDULER=off` | 그 서버의 예약 실행(서버 cron·웹 크론 주소·방문 트리거)을 끕니다. 스케줄은 한 대만 돌립니다. |
| `G7_RUNTIME_ROLE=stage` | 같은 DB·캐시를 쓰는 검수 서버. 스케줄·큐 워커·사이트맵·방문 분석을 돌리지 않고, 확장 켜기·끄기·제거와 관리자 화면의 코어·확장 변경을 막습니다. |
| `G7_PUBLIC_LINK_URL` | 메일·알림·문자에 넣을 링크 주소. 공개 주소와 다른 주소로 띄운 서버도 공개 주소로 링크를 보냅니다. |

검수 서버를 먼저 올린 뒤 운영 서버에서는 `php artisan stage:apply-to-live` 로 파일·레이아웃·미뤄 둔 정리를
맞춥니다. 순서와 범위는 [docs/backend/runtime-role.md](docs/backend/runtime-role.md), 백업·공유할 storage 경로는
`php artisan storage:paths` 로 확인합니다.

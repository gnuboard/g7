# RSS 피드 레퍼런스 (sirsoft-board)

> **소유**: module `sirsoft-board` · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며,
> 블록 밖에 사람이 쓴 설명(설계 이유·헤더 표)은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 게시판별 피드와 전체 통합 피드 두 종류입니다 (RSS 2.0, application/rss+xml)
2. web 라우트입니다 — 세션·쿠키·CSRF 미들웨어를 떼고 전용 throttle(분당 120)만 겁니다
3. 비회원 관점으로 고정된 응답입니다 — 로그인해도 같은 본문이 나갑니다
4. 공개 글만 싣습니다. 비밀글·블라인드·삭제 글은 어느 피드에도 들어가지 않습니다
5. 설정이 꺼진 게시판, 비회원이 목록을 볼 수 없는 게시판은 모두 404 입니다
6. ETag·Last-Modified 조건부 요청에 304 로 답하고, 응답은 압축하지 않습니다
```

---

## 설계 — 왜 비회원 관점으로 고정하는가

피드는 인증 없이 열리는 주소이고 리더·프록시·CDN 이 캐시해 **공유**합니다. 열람자에 따라 본문이
달라지면 한 사람의 비밀글이 다른 방문자에게 배달됩니다. 그래서 응답은 열람자와 무관하게 비회원이
볼 수 있는 범위로 고정합니다. 피드가 열리는지는 비회원의 **목록 보기**(`posts.list`)로, 항목의 본문은 비회원의
**글 읽기**(`posts.read`)로 판정합니다(1.3.4).

같은 이유로 「설정은 켰지만 비회원이 목록을 볼 수 없는 게시판」은 **404** 입니다 — 열어 주면 그 자체가
권한 우회입니다. 설정이 꺼진 게시판도 404 로, 존재 여부까지 감춥니다(사이트맵 꺼짐 처리와 같습니다).

### 404 로 합치는 네 사유

| 사유 | 응답 |
| --- | --- |
| 게시판이 없음 | 404 |
| 게시판이 비활성 | 404 |
| `use_rss` 가 꺼짐 | 404 |
| 비회원이 목록을 볼 수 없는 게시판(`posts.list` 없음) | 404 |

사유를 가르면 「설정은 꺼졌지만 존재하는 게시판」이 응답으로 드러납니다.

### 질의 파라미터를 받지 않는다

항목 수나 범위를 질의로 바꿀 수 있게 하면 같은 피드의 변종이 무한히 생겨 리더·프록시 캐시가
쪼개지고, 그중 하나가 운영자가 의도하지 않은 범위를 열 수 있습니다. 그래서 피드는 **입력을 받지
않습니다**. 항목 수·본문 포함은 게시판 설정과 모듈 기본값에서만 정합니다.

---

## 주소 두 형태

접미사 자체가 의미를 담아 뗄 수 없으므로 `Route::dualSuffixSegment` 로 확장자 형태와 세그먼트
형태를 함께 등록합니다 (`rss` 만 남기면 다른 유형의 피드와 충돌합니다).

| 피드 | 확장자 형태 | 세그먼트 형태 |
| --- | --- | --- |
| 전체 통합 | `/modules/sirsoft-board/rss.xml` | `/modules/sirsoft-board/rss/xml` |
| 게시판별 | `/modules/sirsoft-board/rss/{slug}.xml` | `/modules/sirsoft-board/rss/{slug}/xml` |

관리자 게시판 수정 화면과 게시판 목록·상세 화면의 `<link rel="alternate">` 는 확장자 형태를
안내합니다.

게시판 목록·상세 화면의 `<link rel="alternate" type="application/rss+xml">` 자동 발견 안내는 검색봇 화면
(`core.seo.filter_view_data`)과 사람 화면 셸(`core.shell.filter_head_tags`, 코어 7.2.2 이상) 두 곳에 같은 주소·제목으로
실립니다(`BoardFeedHeadLinkListener`). RSS 를 켜고 비회원이 목록을 볼 수 있는 게시판에만 넣습니다. 사람 화면 셸의 머리말은
최초 문서 기준이라, 그 게시판 주소로 **직접 들어온** 문서에만 실리고 화면 안 이동으로는 바뀌지 않습니다.

---

## GET /modules/sirsoft-board/rss.xml
<!-- @generated:start:web.modules.sirsoft-board.rss -->
- **라우트명**: `web.modules.sirsoft-board.rss` (세그먼트 형태: `web.modules.sirsoft-board.rss.extensionless`)
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Public\BoardFeedController@all`
- **인증/권한**: 없음 (공개) · `throttle:120,1,sirsoft-board.rss`
- **미들웨어 제외**: `StartSession` · `ShareErrorsFromSession` · `AddQueuedCookiesToResponse` · `ValidateCsrfToken`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /modules/sirsoft-board/rss.xml HTTP/1.1
Host: example.com
Accept: application/rss+xml
```

**응답 헤더**

| 헤더 | 실측 예시값 | 설명 |
| --- | --- | --- |
| Content-Type | `application/rss+xml; charset=utf-8` | 표준 리더가 기대하는 유형 |
| Cache-Control | `max-age=600, public` | `basic_defaults.rss_cache_ttl` (기본 600초, 0~86400). 0 이면 `public, max-age=0, must-revalidate`. Symfony 가 디렉티브를 알파벳순으로 정규화해 내보냅니다 |
| ETag | `"d6f47ead5dadf9e09e5a7833d7e2d9a0"` | 「가장 최근 항목 id + 수정 시각 + 설정 지문」 해시. 파일로 굽지 않아 `stat` 이 없으므로 지문으로 만듭니다 — 항목 수·본문 포함을 바꾸면 ETag 가 바뀌어 리더가 새 본문을 받습니다 |
| Last-Modified | `Tue, 01 Dec 2026 01:25:36 GMT` | 가장 최근 항목의 수정 시각 |
| X-Content-Type-Options | `nosniff` | 유형 추측 금지 |

응답에 `Set-Cookie` 가 없고(세션·쿠키 미들웨어를 뗐습니다) `Content-Encoding` 도 없습니다
(`GzipEncodeResponse::SKIP_ATTRIBUTE` 로 압축을 명시 제외합니다).

**응답 본문 구조**

| 요소 | 값 | 설명 |
| --- | --- | --- |
| `channel/title` | 사이트 제목 | `site.title` 설정 |
| `channel/link` | 게시판 목록 주소 | 절대 주소 |
| `channel/description` | 통합 피드 안내 문구 | `messages.feed.combined_description` |
| `channel/language` | `ko` | 현재 로케일 |
| `channel/lastBuildDate` | RFC822(GMT) | 가장 최근 항목의 시각 |
| `channel/atom:link` | 자기 주소 | `rel="self"`, 확장자 형태 |
| `item/title` | 글 제목 | XML 이스케이프(`ENT_XML1`) |
| `item/link` | 글 상세 절대 주소 | — |
| `item/guid` | `board-{slug}-post-{id}` | `isPermaLink="false"` — 주소가 바뀌어도 리더가 같은 글로 알아봅니다 |
| `item/pubDate` | RFC822(GMT) | 작성 시각을 GMT 로 옮겨 적습니다 |
| `item/description` | 본문(CDATA) | 게시판의 `rss_include_content` 가 켜졌을 때만. `]]>` 는 쪼개어 담습니다 |

`<author>` 를 넣지 않습니다 — RSS 2.0 의 `author` 는 이메일 주소를 담는 자리이고, 피드는 공개
주소이므로 회원의 메일 주소가 그대로 공개됩니다.

**응답 예시**

```http
HTTP/1.1 200
Content-Type: application/rss+xml; charset=utf-8
```

```xml
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
  <channel>
    <title>그누보드7</title>
    <link>https://example.com/boards</link>
    <description>이 사이트의 게시판 새 글을 모은 피드입니다.</description>
    <language>ko</language>
    <lastBuildDate>Tue, 01 Dec 2026 01:25:36 GMT</lastBuildDate>
    <atom:link rel="self" type="application/rss+xml" href="https://example.com/modules/sirsoft-board/rss.xml"/>
    <item>
      <title>특수문자 &lt;b&gt;&amp;"' 🎉 한글</title>
      <link>https://example.com/board/sample-board/873</link>
      <guid isPermaLink="false">board-sample-board-post-873</guid>
      <pubDate>Tue, 01 Dec 2026 01:25:36 GMT</pubDate>
      <description><![CDATA[<p>본문 <b>&amp;</b> 이모지 🎉</p>]]></description>
    </item>
  </channel>
</rss>
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 304 | 바뀌지 않음 | `If-None-Match` 가 현재 ETag 와 같거나 `*`, 또는 `If-Modified-Since` 가 마지막 변경 시각 이후 |
| 404 | 피드 없음 | RSS 를 켠 게시판 중 비회원이 목록을 볼 수 있는 것이 하나도 없음 |
| 429 | 요청 과다 | 분당 120회 상한 초과 (`sirsoft-board.rss` 전용 버킷) |
<!-- @generated:end:web.modules.sirsoft-board.rss -->

## GET /modules/sirsoft-board/rss/{slug}.xml
<!-- @generated:start:web.modules.sirsoft-board.rss.board -->
- **라우트명**: `web.modules.sirsoft-board.rss.board` (세그먼트 형태: `web.modules.sirsoft-board.rss.board.extensionless`)
- **컨트롤러**: `Modules\Sirsoft\Board\Http\Controllers\Public\BoardFeedController@board`
- **인증/권한**: 없음 (공개) · `throttle:120,1,sirsoft-board.rss`
- **미들웨어 제외**: `StartSession` · `ShareErrorsFromSession` · `AddQueuedCookiesToResponse` · `ValidateCsrfToken`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| slug | path | string | 예 | `[A-Za-z0-9_-]{1,50}` (라우트 제약) | 게시판 슬러그. 존재·활성·공개·RSS 사용 여부는 서비스가 판정해 404 로 끝냅니다 |

**요청 예시**

```http
GET /modules/sirsoft-board/rss/sample-board.xml HTTP/1.1
Host: example.com
Accept: application/rss+xml
If-None-Match: "d6f47ead5dadf9e09e5a7833d7e2d9a0"
```

**응답 헤더·본문 구조**

통합 피드와 같습니다. 다른 것은 채널 머리말이 게시판 기준이라는 점입니다.

| 요소 | 값 |
| --- | --- |
| `channel/title` | 게시판 표시 이름(`getLocalizedName()`) |
| `channel/link` | 그 게시판 목록 주소 |
| `channel/description` | 게시판 설명(없으면 게시판 이름) |
| `channel/atom:link` | 그 게시판 피드 주소 |

항목 수는 게시판의 `rss_item_count`(없으면 `basic_defaults.rss_item_count`, 1~100)를 씁니다.
통합 피드는 게시판 수에 비례해 커지므로 별도 상한(`basic_defaults.rss_feed_limit_total`, 기본 50)을
씁니다 — 게시판별 건수와 다른 축입니다.

**응답 예시**

```http
HTTP/1.1 304
ETag: "d6f47ead5dadf9e09e5a7833d7e2d9a0"
Cache-Control: max-age=600, public
Last-Modified: Tue, 01 Dec 2026 01:25:36 GMT
```

304 에도 같은 캐시 헤더를 실어야 리더가 다음 주기를 제대로 잡습니다(본문은 0바이트).

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 304 | 바뀌지 않음 | 조건부 요청이 현재 ETag·시각과 일치 |
| 404 | 피드 없음 | 게시판 없음·비활성·`use_rss` 꺼짐·비회원 목록 보기 불가 (네 사유를 구별하지 않습니다) |
| 429 | 요청 과다 | 분당 120회 상한 초과 |
<!-- @generated:end:web.modules.sirsoft-board.rss.board -->

---

## 설정

| 설정 | 자리 | 기본값 | 범위 |
| --- | --- | --- | --- |
| `use_rss` | 게시판별 (글 탭) | 꺼짐 | — |
| `rss_include_content` | 게시판별 (글 탭) | 꺼짐 | — |
| `rss_item_count` | 게시판별 (글 탭) | 30 | 1~100 |
| `rss_content_length` | 게시판별 (글 탭) | 1000 | 0~5000 (0 = 전문) |

관리자는 게시판 수정 화면의 「피드 주소」 칸에서 그 게시판 피드 주소를 얻습니다. 주소는 슬러그로
만들어지는 값이라(`BoardFeedUrl::board($slug)`) 칸은 읽기 전용이고, 받는 칸도 컬럼도 없습니다 —
주소를 바꾸려면 게시판 아이디를 바꿔야 합니다. 옆 [복사] 단추가 클립보드에 넣고, 복사하지 못하면
그 사실을 안내합니다.
| `basic_defaults.rss_cache_ttl` | 모듈 기본값 | 600 | 0~86400 |
| `basic_defaults.rss_feed_limit_total` | 모듈 기본값 | 50 | 1~200 |

게시판별 네 설정은 환경설정 › 게시판 › 기본값에서 새 게시판의 기본값으로 두거나 전체 게시판에
일괄 적용할 수 있습니다.

본문 길이는 **태그를 걷어낸 평문 글자 수**로 셉니다 — HTML 을 글자 수로 자르면 열린 태그가 끊겨
리더가 뒤 문단을 그 태그 안으로 삼키거나 통째로 버립니다. 상한을 넘기면 자르고 말줄임표(…)를
상한 **안쪽**에 넣습니다. 이 값은 ETag 지문에 들어가므로 바꾸면 리더가 다음 요청에서 새 내용을 받습니다.

본문은 `<description>` 의 CDATA 구역에 넣습니다. CDATA 안에서는 파서가 엔티티를 풀지 않으므로 평문을
또 escape 하지 않습니다 — 하면 리더 화면에 `&quot;` 가 글자로 보입니다. 본문 안 뿌리 상대 주소
(`src="/…"`·`href="/…"`)는 절대 주소로 바꿔 내보냅니다 — 리더는 피드를 자기 화면에서 열기 때문입니다.

---

## 확장점

| 훅 | 종류 | 시점 | 인자 |
| --- | --- | --- | --- |
| `sirsoft-board.feed.filter_rss_items` | filter | 항목 조립 후, XML 직렬화 직전 | `$entries`, `$context` |

훅은 **권한 필터 뒤**에 발화합니다 — 앞에 두면 확장이 비회원에게 가려야 할 글을 되돌려 넣을 수
있습니다.

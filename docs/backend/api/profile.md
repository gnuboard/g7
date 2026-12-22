# Profile API 레퍼런스

> **소유**: 코어 · **생성**: `php artisan api:docgen` (실측 기반). @generated 블록은 재생성 시 갱신되며, 사람이 작성한 설명은 보존됩니다.

---

## TL;DR (5초 요약)

```text
1. 이 문서는 실제 API 호출로 실측한 Profile 엔드포인트 레퍼런스입니다
2. 각 엔드포인트: 메서드/URI/권한 + 요청 파라미터 표 + 요청 예시(raw HTTP) + 실측 응답 필드 표 + 응답 예시(envelope)
3. 응답 필드의 예시값·응답 예시 JSON 은 실제 호출 응답에서 관측된 값입니다
4. 갱신: 코드 변경 후 php artisan api:docgen 재실행
5. 설명(TODO) 칸은 사람이 채웁니다
```

---


### GET /api/user/profile
<!-- @generated:start:api.user.profile.show -->
- **라우트명**: `api.user.profile.show`
- **컨트롤러**: `App\Http\Controllers\Api\Auth\ProfileController@show`
- **인증/권한**: `auth:sanctum` + `permission:core.profile.read`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
GET /api/user/profile HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`UserResource::toProfileArray()` 산물)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a231747f-e82e-4cf2-9ae1-a261849dce40` | 외부 노출용 UUID (URL/API 식별자, 내부 id 비노출) |
| name | string | `홍길동` | 사용자 이름 |
| nickname | string\|null | `gildong` | 닉네임 (미설정 시 null) |
| display_name | string | `관리자` | 다른 회원에게 보이는 이름(사이트 기본 영역의 표시 이름). `name`, `nickname` 은 원본 그대로이고 이 값이 더해진다 |
| email | string | `user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 아바타 이미지 URL (`User::getAvatarUrl()` 산물, 미등록 시 null) |
| language | string | `ko` | 사용자 언어 설정 (`config('app.supported_locales')` 값 — 기본 `ko`, `en`) |
| language_label | string | `한국어` | 언어 코드의 현지화 라벨 (user.language.{code} 번역) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 식별자 |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| country_name | string | `대한민국` | 국가 코드의 현지화 국가명 (country 값에서 파생, 없으면 null) |
| status | string | `active` | 계정 상태 (`active`, `inactive`, `blocked`, `withdrawn`, `pending_verification`, `dormant`) |
| status_label | string\|null | `활성` | 상태의 다국어 라벨 (`UserStatus::label()` 산물) |
| status_variant | string\|null | `success` | 상태 배지 색상 키 (`success`/`secondary`/`danger`/`warning`/`info`) |
| homepage | string\|null | `https://example.com` | 홈페이지 URL |
| mobile | string\|null | `010-1234-5678` | 휴대전화 번호 |
| phone | string\|null | `02-123-4567` | 전화번호 |
| zipcode | string\|null | `06234` | 우편번호 |
| address | string\|null | `서울특별시 강남구 테헤란로 1` | 기본 주소 |
| address_detail | string\|null | `101동 202호` | 상세 주소 |
| signature | string\|null | `null` | 게시글 서명 |
| bio | string\|null | `null` | 자기소개 |
| is_super | boolean | `false` | 슈퍼관리자 여부 (`User::isSuperAdmin()` 파생) |
| is_admin | boolean | `false` | 관리자 역할 보유 여부 (`User::isAdmin()` 파생) |
| has_password | boolean | `true` | password 여부 |
| locked_fields | array | `[]` | 외부 인증 확장이 관리해 화면에서 바꿀 수 없는 칸 이름 (7.2.0 — 필터 `core.user.locked_fields`, 허용 이름 `name`·`nickname`·`mobile`·`phone`·`language`·`email`). 관리자 화면 응답은 `admin` 표면, 사용자 화면 응답은 `profile` 표면으로 판정한다. 잠긴 칸이 없으면 빈 배열 |
| locked_reasons | object | `{}` | 잠긴 칸마다의 잠금 사유 맵 (`칸 이름: 사유` — 예: 회사 계정 연동 `sso`, 본인인증 `identity`, 사유를 주지 않았으면 `locked`). 화면이 사유별 안내 문구를 고른다. 잠긴 칸이 없으면 빈 값 |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| can_set_password | boolean | `true` | set password 수행 가능 여부 (권한 기반) |
| password_set_blocked_message | null | `null` | `can_set_password` 가 false 일 때 보일 안내 문구 — 저장 403 의 문구와 같다. 만들 수 있으면 null (7.2.0) |
| reauth_provider | null | `null` | 비밀번호가 없고 메일을 받을 수 없는 회원의 민감 작업 재확인에 코어가 실제로 고를 본인인증 수단 ID. 비밀번호가 있거나 메일을 받는 회원, 쓸 수 있는 수단이 없는 회원은 null (7.2.0) |
| withdrawn_at | string\|null | `null` | 탈퇴 처리 일시 (사용자 시간대 기준) |
| last_login_at | string\|null | `2026-07-05 19:15:16` | 마지막 로그인 일시 (사용자 시간대 기준) |
| last_login_human | string\|null | `1일 전` | 마지막 로그인 시각의 상대 표현 (`diffForHumans()` 산물) |
| created_at | string\|null | `2026-07-06 19:15:16` | 가입 일시 (사용자 시간대 기준) |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| password_changed_at | string\|null | `2026-07-01 10:20:00` | 비밀번호 마지막 변경 일시 (사용자 시간대, 기능 도입 전 회원은 null) |
| password_expires_at | string\|null | `2026-09-29 10:20:00` | 비밀번호 만료 예정 일시 — 만료가 적용되지 않으면 null |
| password_expiry_days_left | integer\|null | `3` | 만료까지 남은 날수 (지났으면 0, 적용되지 않으면 null) |
| custom_fields | object | `{}` | 운영자 추가 항목의 값 맵 (`항목 키: 값`, 요청 키 `custom_fields.{키}` 와 같은 모양). 본인 응답이라 관리자만 열람 항목은 싣지 않는다. 추가 항목이 없으면 빈 객체 `{}` |
| display_name_kind | null | `null` | 회원이 고른 표시 이름 종류 (name\|nickname\|masked_name\|masked_id\|name_nickname\|field:{키}\|확장 종류) — NULL 이면 회원 기본 종류 |
| can_choose_display_name | boolean | `false` | choose display name 수행 가능 여부 (권한 기반) |
| profile_public | boolean | `true` | 공개 프로필 공개 여부 (회원이 고름) |
| profile_public_next_changeable_at | null | `null` | profile public next changeable 일시 |
| can_upload_avatar | boolean | `true` | upload avatar 수행 가능 여부 (권한 기반) |
| notify_post_complete | boolean | `false` | 내가 쓴 게시글의 처리가 완료되면 알림을 받을지 (sirsoft-board 모듈 주입, 설정 행이 없으면 false) |
| notify_post_reply | boolean | `false` | 내가 쓴 게시글에 답변글이 달리면 알림을 받을지 (sirsoft-board 모듈 주입, 설정 행이 없으면 false) |
| notify_comment | boolean | `false` | 내가 쓴 게시글에 댓글이 달리면 알림을 받을지 (sirsoft-board 모듈 주입, 설정 행이 없으면 false) |
| notify_reply_comment | boolean | `false` | 내가 쓴 댓글에 답글이 달리면 알림을 받을지 (sirsoft-board 모듈 주입, 설정 행이 없으면 false) |
| marketing_consent | boolean | `false` | 마케팅 정보 수신 전체 동의 여부 (sirsoft-marketing 플러그인 마스터 키, 동의 기록이 없으면 false) |
| marketing_consent_at | null | `null` | marketing consent 일시 |
| email_subscription | boolean | `false` | 광고성 이메일 수신 동의 여부 (sirsoft-marketing 플러그인 채널 동의, 동의 기록이 없으면 false) |
| email_subscription_at | null | `null` | email subscription 일시 |
| third_party_consent | boolean | `false` | 제3자 정보 제공 동의 여부 (sirsoft-marketing 플러그인 주입, 동의 기록이 없으면 false) |
| third_party_consent_at | null | `null` | third party consent 일시 |
| info_disclosure | boolean | `false` | 정보 공개 동의 여부 — 프로필 정보를 다른 사용자에게 공개 (sirsoft-marketing 플러그인 주입, 동의 기록이 없으면 false) |
| info_disclosure_at | null | `null` | info disclosure 일시 |
| channels | array | `[{"key":"email_subscription","label":"광고성 이메일 수신","enable…` | 마케팅 동의 채널 목록 (원소 `key`/`label`/`enabled`, 끈 채널 포함) — 동의 이력 표가 채널 키를 이름으로 바꿀 때 읽는다 (sirsoft-marketing 플러그인 주입) |
| consent_histories | array | `[]` | 동의 변경 이력 (원소 `channel_key`/`action`/`source`/`created_at` — 보는 사람 시간대, sirsoft-marketing 플러그인 주입). 이력이 없으면 빈 배열 |
| ecommerce_mileage | object | `{"enabled":false,"refund_credit_available":0}` | 마일리지 요약 (sirsoft-ecommerce 모듈 주입). 마일리지 기능이 꺼져 있으면 `enabled: false` 와 `refund_credit_available`(현금 환불을 마일리지로 받고 남은 금액 — 탈퇴하면 소멸)만, 켜져 있으면 잔액 캐시(`available`·`pending`·`total_earned`·`total_used`·`expiring_soon` 등)가 더해진다 |
| ecommerce_member_grade | object | `{"id":1,"name":"일반","color":"#6B7280"}` | 이커머스 현재 회원 등급 (`id`, `name`, `color` 배지 색). 등급이 없으면 null, 등급 배정 열람 권한이 없으면 키가 없다 (sirsoft-ecommerce 모듈 주입) |
| ecommerce_default_address | null | `null` | 기본 배송지 한 줄 요약 (sirsoft-ecommerce 모듈 주입, 사용자 화면 응답에만). 기본 배송지가 없으면 null — 화면은 「아직 등록하지 않음」으로 그린다 |
| ecommerce_preferred_currency | null | `null` | 선호 결제 통화 코드 (sirsoft-ecommerce 모듈 주입, 미설정 시 null — 화면은 기본 통화로 폴백) |
| ecommerce_currency_can_manage | boolean | `true` | 요청자에게 `sirsoft-ecommerce.user-currency.manage` 권한(관리자가 다른 회원의 결제 통화를 바꾸는 권한)이 있는지 — 관리자 화면은 false 면 결제 통화 칸을 잠근다. 본인 값 변경에는 필요 없다 (sirsoft-ecommerce 모듈 주입) |
| ecommerce_preferred_shipping_country | null | `null` | 선호 배송 국가 코드 (sirsoft-ecommerce 모듈 주입, 미설정 시 null — 화면은 GeoIP → 기본값으로 폴백) |
| ecommerce_preferred_shipping_country_name | null | `null` | 선호 배송 국가의 현지화 이름 (국가 코드에서 파생, sirsoft-ecommerce 모듈 주입, 미설정 시 null) |
| ecommerce_shipping_country_can_manage | boolean | `true` | 요청자에게 `sirsoft-ecommerce.user-shipping-country.manage` 권한(관리자가 다른 회원의 배송 국가를 바꾸는 권한)이 있는지. 본인 값 변경에는 필요 없다 (sirsoft-ecommerce 모듈 주입) |
| social_providers | array | `[]` | 연결된 소셜 로그인 제공자 목록 (`key`, `label`, `brand`). 연결이 없으면 빈 배열 (sirsoft-social_login 플러그인 주입) |
| sso | object | `{"accounts":[],"attributes":[],"mapped_roles":[]}` | SSO 연결 정보 — 연결된 IdP 계정(`accounts`), IdP 추가 속성(`attributes`), 매핑으로 붙은 역할 식별자(`mapped_roles`). 요청자에게 회원 연결 열람 권한(`sirsoft-sso.accounts.view`)이 없으면 키가 없다 (sirsoft-sso 플러그인 주입) |

> 위 필드에 더해 `core.user.filter_resource_data` 훅으로 확장 소유 필드가 병합된다 (게시판 모듈 `notify_*`, 마케팅 플러그인 `marketing_consent*`/`email_subscription*`/`third_party_consent*`/`info_disclosure*`/`channels`/`consent_histories`, 이커머스 모듈 `ecommerce_*`). 전체 목록은 `GET /api/me` 문서 참조.

**응답 예시**

```json
{
    "success": true,
    "message": "프로필 정보를 성공적으로 가져왔습니다.",
    "data": {
        "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "name": "홍길동",
        "nickname": "gildong",
        "email": "user@example.com",
        "avatar": null,
        "language": "ko",
        "timezone": "Asia/Seoul",
        "country": "KR",
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "homepage": null,
        "mobile": "010-1234-5678",
        "phone": null,
        "zipcode": "06234",
        "address": "서울특별시 강남구 테헤란로 1",
        "address_detail": "101동 202호",
        "signature": null,
        "bio": null,
        "is_super": false,
        "is_admin": false,
        "withdrawn_at": null,
        "last_login_at": "2026-07-05 19:15:16",
        "last_login_human": "1일 전",
        "created_at": "2026-07-06 19:15:16",
        "is_owner": true
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.profile.read`)이 없는 경우 |

<!-- @generated:end -->



**설명**

`GET /api/me` 와 동일하게 `ProfileController@show` 를 호출해 현재 사용자의 프로필을 조회하지만, `permission:core.profile.read` 권한 미들웨어가 추가된 경로다. 응답 형태는 `UserResource::toProfileArray()` 산물로 `GET /api/me` 와 같으며, 필드별 소유(확장 병합) 규칙도 동일하다. 실측 예시가 비어 있는 것은 문서 생성 시 샘플 사용자가 해당 권한을 갖지 못해 403 이 반환되었기 때문이며, 응답 필드는 `GET /api/me` 문서를 참조한다.


### PUT /api/user/profile
<!-- @generated:start:api.user.profile.update -->
- **라우트명**: `api.user.profile.update`
- **컨트롤러**: `App\Http\Controllers\Api\Auth\ProfileController@update`
- **인증/권한**: `auth:sanctum` + `permission:core.profile.update`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| name | body | string | 항목 설정에 따름 (기본값 예) | max 255 | 이름. 회원 항목이라 운영자가 환경설정 > 회원에서 사용과 필수를 정한다. 기본 설정은 사용, 필수다 |
| nickname | body | string | 항목 설정에 따름 (기본값 아니오) | max 50 | 닉네임. 닉네임 정책(중복 금지, 금지어, 변경 주기)에 걸리면 422 |
| display_name_kind | body | string\|null | 아니오 | 운영자가 허용한 종류 · max 120 | 표시 이름 종류 선택. 보내지 않으면 지금 값 유지, null 이면 고른 종류를 지운다(회원 기본 종류로 보인다). 고를 권한이 없거나 허용하지 않은 종류면 422 |
| custom_fields.{키} | body | 항목 유형에 따름 | 항목 설정에 따름 | 항목 설정에 따름 | 운영자가 추가한 회원 항목의 값. 범위가 「본인 수정」인 항목만 받는다. 파일, 이미지 항목은 이 본문이 아니라 `POST /api/me/fields/{key}/file` 로 올린다. 폼 경로와 오류 키는 `GET /api/me/fields` 의 `fields[].name` 이다 |
| email | body | email | 예 | max 255 | 이메일 주소. 항목이 아닌 고정 칸이라 늘 필수다 |
| password | body | string | 아니오 | 보안 설정의 작성 규칙 | 새 비밀번호 — 보안 설정의 작성 규칙(길이·특수문자·조합·추측 방지)을 따른다. 바꾸면 현재 기기만 남기고 다른 기기는 로그아웃된다 |
| current_password | body | string | password 를 보낼 때 | — | 현재 비밀번호 (변경 전 확인용). password 를 함께 보내면 전용 경로(`PUT /api/me/password`)와 같은 본인인증 정책(`core.profile.password_change`)과 재사용 금지가 걸린다 — 정책 위반이면 `428`. 비밀번호가 없는 회원(외부 인증 전용)이 보내면 그 값은 버린다(7.2.0) |
| language | body | string | 아니오 | — | 언어 코드 |
| country | body | string | 아니오 | min 2, max 2 | 국가 코드 (ISO 3166-1 alpha-2) |
| timezone | body | string | 아니오 | max 64 | 타임존 식별자 |
| homepage | body | string | 아니오 | max 255 | 홈페이지 URL |
| mobile | body | string | 아니오 | max 20 | 휴대전화 번호 |
| phone | body | string | 아니오 | max 20 | 전화번호 |
| zipcode | body | string | 아니오 | max 10 | 우편번호 |
| address | body | string | 아니오 | max 255 | 기본 주소 |
| address_detail | body | string | 아니오 | max 255 | 상세 주소 |
| signature | body | string | 아니오 | max 1000 | 서명 |
| bio | body | string | 아니오 | max 5000 | 자기소개 |
| notify_post_complete | body | boolean | 아니오 | — | 내 글에 답변/처리 완료 시 알림 수신 여부 (게시판 모듈 알림 설정) |
| notify_post_reply | body | boolean | 아니오 | — | 내 글에 답글이 달렸을 때 알림 수신 여부 (게시판 모듈 알림 설정) |
| notify_comment | body | boolean | 아니오 | — | 내 글에 댓글이 달렸을 때 알림 수신 여부 (게시판 모듈 알림 설정) |
| ecommerce_preferred_currency | body | string | 아니오 | — | 결제 통화 코드 — 본인의 영속 결제 통화 (sirsoft-ecommerce 가 선언한 회원 항목). 선택지는 상점에서 고를 수 있는 통화이고 그 밖의 값은 422. 보내지 않으면 저장된 값이 그대로 남는다 |
| notify_reply_comment | body | boolean | 아니오 | — | 내 댓글에 대댓글이 달렸을 때 알림 수신 여부 (게시판 모듈 알림 설정) |
| email_subscription | body | boolean | 아니오 | — | 광고성 이메일 수신 동의 여부 (sirsoft-marketing 채널, 훅 주입 파라미터) |
| marketing_consent | body | boolean | 아니오 | — | 마케팅 정보 수신 전체 동의 마스터 키 — 마케팅 채널 전체 동의/철회 제어 (sirsoft-marketing 훅 주입 파라미터) |
| third_party_consent | body | boolean | 아니오 | — | 제3자 정보 제공 동의 여부 (법적 필수 항목, sirsoft-marketing 훅 주입 파라미터) |
| info_disclosure | body | boolean | 아니오 | — | 개인정보 이용 안내 동의 여부 (법적 필수 항목, sirsoft-marketing 훅 주입 파라미터) |
| profile_public | body | boolean | 아니오 | — | 공개 프로필 공개 여부 (7.2.2). 지금 값과 같으면 저장도 기록도 하지 않는다. 바꾸려는데 재변경 기간(`member.profile_visibility_change_interval_days`) 중이면 다음 가능 시각을 담은 422 (`user.validation.profile_visibility_change_interval`) |

> 이름, 닉네임, 언어, 국가, 시간대, 연락처, 주소, 서명, 자기소개와 운영자 추가 항목은 회원 항목입니다. 받는 키와 필수 여부는 운영자의 회원 항목 설정에서 오고, 이 표의 필수 칸은 기본 설정 기준입니다. 지금 사이트가 받는 항목과 잠긴 칸은 `GET /api/me/fields` 가 알려 줍니다. 회원 항목을 그리는 화면은 항목 응답의 `fields_version` 을 이 요청에 싣습니다(회원 항목을 아는 화면이라는 표식이고, 버전을 대조하지 않아 409 를 내지 않습니다). 싣지 않은 요청은 회원 항목을 모르는 옛 화면(7.1.x 템플릿)으로 보고, 운영자 추가 항목과 확장이 선언한 항목의 필수 규칙을 값을 보냈을 때만 겁니다. 보내지 않은 항목은 저장된 값이 그대로 남고, 비어 있는 필수 항목은 추가 정보 입력 요구가 받습니다. 형식 규칙과 이름, 닉네임, 연락처 같은 기본 항목 규칙은 그대로입니다.
>
> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.update_profile_validation_rules`).

**요청 예시**

```http
PUT /api/user/profile HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
Content-Type: application/json

{
    "name": "예시 이름",
    "nickname": "예시 이름",
    "email": "user@example.com",
    "password": "Password123!",
    "current_password": "Password123!",
    "language": "ko",
    "country": "KR",
    "timezone": "Asia/Seoul",
    "homepage": "https://example.com",
    "mobile": "010-1234-5678",
    "phone": "010-1234-5678",
    "zipcode": "06234",
    "address": "서울특별시 강남구 테헤란로 1",
    "address_detail": "서울특별시 강남구 테헤란로 1",
    "signature": "예시값",
    "bio": "예시 내용입니다.",
    "notify_post_complete": true,
    "notify_post_reply": true,
    "notify_comment": true,
    "notify_reply_comment": true,
    "ecommerce_preferred_currency": "예시값",
    "marketing_consent": true,
    "email_subscription": true,
    "third_party_consent": true,
    "info_disclosure": true,
    "display_name_kind": "예시 이름",
    "profile_public": true
}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`UserResource::toArray()` 산물 — `show` 의 `toProfileArray()` 와 필드 구성이 다르다)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 외부 노출용 UUID |
| name | string | `홍길동` | 사용자 이름 |
| nickname | string\|null | `gildong` | 닉네임 |
| email | string | `user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 아바타 이미지 URL (미등록 시 null) |
| language | string | `ko` | 사용자 언어 설정 |
| language_label | string\|null | `한국어` | 언어의 다국어 라벨 (`user.language.{code}` 번역) |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 계정 상태 (`active`, `inactive`, `blocked`, `withdrawn`, `pending_verification`, `dormant`) |
| status_label | string\|null | `활성` | 상태의 다국어 라벨 |
| status_variant | string\|null | `success` | 상태 배지 색상 키 (`success`/`secondary`/`danger`/`warning`/`info`) |
| is_admin | boolean | `false` | 관리자 역할 보유 여부 |
| homepage | string\|null | `https://example.com` | 홈페이지 URL |
| mobile | string\|null | `010-1234-5678` | 휴대전화 번호 |
| phone | string\|null | `02-123-4567` | 전화번호 |
| zipcode | string\|null | `06234` | 우편번호 |
| address | string\|null | `서울특별시 강남구 테헤란로 1` | 기본 주소 |
| address_detail | string\|null | `101동 202호` | 상세 주소 |
| signature | string\|null | `null` | 게시글 서명 |
| bio | string\|null | `null` | 자기소개 |
| last_login_at | string\|null | `2026-07-05 19:15:16` | 마지막 로그인 일시 (사용자 시간대 기준) |
| email_verified_at | string\|null | `null` | 이메일 인증 완료 일시 (미인증 시 null) |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 식별자 |
| created_at | string\|null | `2026-07-06 19:15:16` | 가입 일시 |
| updated_at | string\|null | `2026-07-08 10:41:24` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| abilities | object | `{"can_read":true,"can_update":true,...}` | 현재 사용자의 리소스 권한 맵 (`can_read`/`can_create`/`can_update`/`can_delete`/`can_assign_roles`) |

> `modules_count`/`plugins_count`/`menus_count`·`modules`/`plugins`/`menus`/`roles`/`permissions`/`consents`/`terms_consent`/`privacy_consent` 는 해당 관계가 로드된 경우에만 포함된다 (프로필 수정 응답에서는 로드되지 않아 생략). 확장 소유 필드는 `core.user.filter_resource_data` 훅으로 병합된다.

**응답 예시**

```json
{
    "success": true,
    "message": "사용자 정보가 성공적으로 업데이트되었습니다.",
    "data": {
        "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "name": "홍길동",
        "nickname": "gildong",
        "email": "user@example.com",
        "avatar": null,
        "language": "ko",
        "language_label": "한국어",
        "country": "KR",
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": false,
        "homepage": null,
        "mobile": "010-1234-5678",
        "phone": null,
        "zipcode": "06234",
        "address": "서울특별시 강남구 테헤란로 1",
        "address_detail": "101동 202호",
        "signature": null,
        "bio": null,
        "last_login_at": "2026-07-05 19:15:16",
        "email_verified_at": null,
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-06 19:15:16",
        "updated_at": "2026-07-08 10:41:24",
        "is_owner": true,
        "abilities": {
            "can_read": false,
            "can_create": false,
            "can_update": false,
            "can_delete": false,
            "can_assign_roles": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.profile.update`)이 없는 경우 |
| 422 | Unprocessable Entity | 요청 파라미터가 검증 규칙을 위반한 경우 (`errors` 에 필드별 메시지. 오류 키는 항목의 폼 경로다). 잠긴 칸에 현재 값과 다른 값을 보낸 경우도 422 다: 본인인증으로 채워져 잠긴 항목(`fields.validation.locked_identity`), 외부가 관리하는 칸(`user.field_locked`), 변경 주기가 지나지 않은 닉네임. 표시 이름 종류를 고를 권한이 없거나 허용하지 않은 종류를 보낸 경우는 `errors.display_name_kind`, 적용될 종류가 닉네임이 필요한데 닉네임이 비면 `errors.nickname` |
| 428 | Precondition Required | `password` 를 보냈는데 비밀번호 변경 본인인증 정책(`core.profile.password_change`)이 요구하는 인증을 마치지 않은 경우 — 인증 뒤 `verification_token` 으로 다시 요청한다. 이메일·전화(`phone`)·휴대폰(`mobile`)을 **저장된 값과 다르게** 보냈는데 연락처 변경 본인인증 정책(`core.profile.contact_change`, 기본 켜짐)의 인증을 마치지 않은 경우도 같다 — 같은 값·앞뒤 공백·빈 칸(=null)은 변경이 아니고, 관리자는 대상이 아니다 |

<!-- @generated:end -->



**설명**

`PUT /api/me` 와 동일하게 `ProfileController@update` 를 호출해 프로필을 수정하되, `permission:core.profile.update` 권한 미들웨어가 추가된 경로다. 요청 파라미터와 검증 규칙(`UpdateProfileRequest`), 확장 소유 파라미터 병합(`core.user.update_profile_validation_rules`)은 `PUT /api/me` 와 동일하다. `name` 을 비롯한 회원 항목의 필수 여부는 운영자의 항목 설정을 따르고(이름은 기본 설정이 필수), `email` 만 고정 필수다. `custom_fields.{키}`, `display_name_kind`, 잠긴 칸의 422, 메일 변경 거부(7.2.2 — 현재 메일과 다르면 422 `email`)도 `PUT /api/me` 와 같다. 성공 시 갱신된 프로필이 `UserResource` 형태로 반환된다.


### GET /api/user/profile/activity-log
<!-- @generated:start:api.user.profile.activity-log -->
- **라우트명**: `api.user.profile.activity-log`
- **컨트롤러**: `App\Http\Controllers\Api\Auth\ProfileController@activityLog`
- **인증/권한**: `auth:sanctum` + `permission:core.profile.read`

**요청 파라미터**

| 이름 | 위치 | 타입 | 필수 | 허용값 | 용도 |
| --- | --- | --- | --- | --- | --- |
| page | query | integer | 아니오 | min 1 | 쪽 번호 (7.2.1) |
| per_page | query | integer | 아니오 | min 1, max 50 | 쪽당 항목 수, 기본 50 (7.2.1) |
| date_from | query | date | 아니오 | `Y-m-d` | 기간 시작일 — 사이트 날짜의 0시부터 (7.2.1) |
| date_to | query | date | 아니오 | `Y-m-d`, `date_from` 이후 | 기간 끝일 — 사이트 날짜의 끝까지 (7.2.1) |

> 이 엔드포인트는 확장이 파라미터를 추가할 수 있습니다 (`core.user.activity_log_validation_rules`).

**요청 예시**

```http
GET /api/user/profile/activity-log?page=1&per_page=1&date_from=2026-01-01&date_to=2026-01-01 HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체에 `activities` 배열과 `pagination` 이 담긴다 (최신순, 7.2.1 부터 쪽 나누기)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| activities | array | `[{...}]` | 최근 활동 로그 목록 (최신순, 최대 50건) |
| activities[].id | integer | `1` | 활동 로그 기본 키 |
| activities[].action | string | `profile.update` | 활동 액션 키 (점 표기, 예: `profile.show`, `profile.update`, `auth.login`) |
| activities[].action_label | string | `프로필 수정` | 액션의 다국어 라벨 (`activity_log.action.*` 번역, 확장 액션은 확장 lang 우선) |
| activities[].description | string | `프로필 정보를 수정했습니다.` | 활동 설명 (현재 로케일 기준 렌더 결과, `description_key` 미설정 시 빈 문자열) |
| activities[].ip_address | null | `null` | 항상 `null` — 접속 IP 는 관리자 활동 로그 조회에서만 제공 (응답 구조 호환용 키) |
| activities[].created_at | string\|null | `2026-07-06T19:15:16+09:00` | 활동 발생 일시 (ISO 8601) |
| pagination | object | `{"current_page":1,"last_page":3,…}` | 쪽 정보 — `current_page`·`last_page`·`per_page`·`total`·`from`·`to`·`has_more_pages` (7.2.1) |

**응답 예시**

```json
{
    "success": true,
    "message": "활동 기록을 성공적으로 가져왔습니다.",
    "data": {
        "activities": [
            {
                "id": 1024,
                "action": "profile.update",
                "action_label": "프로필 수정",
                "description": "프로필 정보를 수정했습니다.",
                "ip_address": null,
                "created_at": "2026-07-06T19:15:16+09:00"
            }
        ],
        "pagination": {
            "current_page": 1,
            "last_page": 1,
            "per_page": 50,
            "total": 1,
            "from": 1,
            "to": 1,
            "has_more_pages": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.profile.read`)이 없는 경우 |
| 422 | Unprocessable Entity | `per_page` 가 50 초과이거나 `date_to` 가 `date_from` 보다 앞선 경우 (7.2.1) |

<!-- @generated:end -->



**설명**

현재 사용자의 활동 로그를 쪽 단위로 조회한다(`permission:core.profile.read` 필요). 회원 본인 활동(`log_type=user`)만 담기고 관리자가 그 회원에게 한 작업 기록은 빠진다. 7.2.1 부터 `page`·`per_page`(최대 50)·`date_from`·`date_to`(사이트 날짜) 로 고르고 `data.pagination` 을 함께 준다. `data.activities` 의 로그는 최신순이며, 각 항목은 `id`·`action`·`action_label`·`description`(로케일 반영)·`ip_address`·`created_at`(ISO 8601) 필드를 가진다. `ip_address` 는 항상 `null` 이다 — 접속 IP 는 관리자 전용 값이라 관리자 활동 로그 API(`/api/admin/activity-logs`)에서만 제공한다.


### POST /api/user/profile/update-language
<!-- @generated:start:api.user.profile.update-language -->
- **라우트명**: `api.user.profile.update-language`
- **컨트롤러**: `App\Http\Controllers\Api\Auth\ProfileController@updateLanguage`
- **인증/권한**: `auth:sanctum`

**요청 파라미터**

_요청 파라미터 없음._

**요청 예시**

```http
POST /api/user/profile/update-language HTTP/1.1
Host: api.example.com
Accept: application/json
Authorization: Bearer {YOUR_TOKEN}
```

**응답 필드** (`data` 내부)

_단건 응답: `data` 객체의 필드 (`UserResource::toArray()` 산물 — `PUT /api/user/profile` 응답과 동일 구조)._

| 필드 | 타입 | 실측 예시값 | 용도/설명 |
| --- | --- | --- | --- |
| uuid | string | `a234c2b1-cde8-437f-b28b-23323be2b98d` | 외부 노출용 UUID |
| name | string | `홍길동` | 사용자 이름 |
| nickname | string\|null | `gildong` | 닉네임 |
| email | string | `user@example.com` | 이메일 주소 |
| avatar | string\|null | `null` | 아바타 이미지 URL |
| language | string | `en` | 변경된 사용자 언어 설정 |
| language_label | string\|null | `English` | 언어의 다국어 라벨 (`user.language.{code}` 번역) |
| country | string\|null | `KR` | 국가 코드 (ISO 3166-1 alpha-2) |
| status | string | `active` | 계정 상태 |
| status_label | string\|null | `활성` | 상태의 다국어 라벨 |
| status_variant | string\|null | `success` | 상태 배지 색상 키 |
| is_admin | boolean | `false` | 관리자 역할 보유 여부 |
| homepage | string\|null | `null` | 홈페이지 URL |
| mobile | string\|null | `010-1234-5678` | 휴대전화 번호 |
| phone | string\|null | `null` | 전화번호 |
| zipcode | string\|null | `06234` | 우편번호 |
| address | string\|null | `서울특별시 강남구 테헤란로 1` | 기본 주소 |
| address_detail | string\|null | `101동 202호` | 상세 주소 |
| signature | string\|null | `null` | 게시글 서명 |
| bio | string\|null | `null` | 자기소개 |
| last_login_at | string\|null | `2026-07-05 19:15:16` | 마지막 로그인 일시 |
| email_verified_at | string\|null | `null` | 이메일 인증 완료 일시 |
| has_password | boolean | `true` | 비밀번호가 있는지 — false 면 외부 인증(소셜 로그인 등)으로만 가입해 비밀번호 로그인을 할 수 없는 회원 (비밀번호 값 자체는 내보내지 않음) |
| email_deliverable | boolean | `true` | 이메일로 메일(인증번호 등)을 받을 수 있는지 — false 면 대체 이메일(`…@social.invalid`) 회원이라 본인 재확인 화면이 메일 대신 다른 수단을 보인다 (주소 자체는 이 값에 싣지 않음) |
| timezone | string\|null | `Asia/Seoul` | 사용자 시간대 식별자 |
| created_at | string\|null | `2026-07-06 19:15:16` | 가입 일시 |
| updated_at | string\|null | `2026-07-08 10:41:24` | 최종 수정 일시 |
| is_owner | boolean | `true` | 현재 인증 사용자가 이 리소스의 소유자인지 여부 |
| abilities | object | `{"can_read":false,...}` | 현재 사용자의 리소스 권한 맵 |

**응답 예시**

```json
{
    "success": true,
    "message": "언어 설정이 성공적으로 변경되었습니다.",
    "data": {
        "uuid": "a234c2b1-cde8-437f-b28b-23323be2b98d",
        "name": "홍길동",
        "nickname": "gildong",
        "email": "user@example.com",
        "avatar": null,
        "language": "en",
        "language_label": "English",
        "country": "KR",
        "status": "active",
        "status_label": "활성",
        "status_variant": "success",
        "is_admin": false,
        "homepage": null,
        "mobile": "010-1234-5678",
        "phone": null,
        "zipcode": "06234",
        "address": "서울특별시 강남구 테헤란로 1",
        "address_detail": "101동 202호",
        "signature": null,
        "bio": null,
        "last_login_at": "2026-07-05 19:15:16",
        "email_verified_at": null,
        "timezone": "Asia/Seoul",
        "created_at": "2026-07-06 19:15:16",
        "updated_at": "2026-07-08 10:41:24",
        "is_owner": true,
        "abilities": {
            "can_read": false,
            "can_create": false,
            "can_update": false,
            "can_delete": false,
            "can_assign_roles": false
        }
    }
}
```

**에러 응답**

| 상태코드 | 의미 | 발생 조건 |
| --- | --- | --- |
| 401 | Unauthenticated | 유효한 Bearer 토큰이 없거나 만료된 경우 |
| 403 | Forbidden | 요구 권한(`core.profile.read`)이 없는 경우 |

<!-- @generated:end -->



**설명**

현재 사용자의 언어 설정만 변경한다. 요청 본문의 `language` 값을 받아 `config('app.supported_locales')`(기본 `['ko','en']`)에 포함되는지 검사하며, 허용되지 않는 값이면 400 을 반환한다. 프로필 전체 수정 없이 언어만 즉시 전환할 때 사용하며, 성공 시 갱신된 사용자 정보가 `UserResource` 형태로 반환된다. `language` 는 FormRequest 가 아닌 컨트롤러에서 직접 읽어 검증하므로 문서 상단 파라미터 표에는 자동 수집되지 않는다.



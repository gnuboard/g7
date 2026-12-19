# NHN KCP — 설정·권한·라우트

> 설정 스키마·권한·메뉴·라우트·의존 관계 · 진입점: [AGENTS.md](../AGENTS.md)

## 설정 스키마

<!-- @generated:settings-schema START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 키 | 타입 | 기본값 | 설명 |
|---|---|---|---|
| `is_test_mode` | `boolean` | `true` | 테스트 모드 |
| `test_site_cd` | `string` | `T0000` | 테스트 사이트 코드 (site_cd) |
| `test_site_key` | `string` | - | 테스트 사이트 키 (site_key) |
| `live_site_cd` | `string` | - | 라이브 사이트 코드 (site_cd) |
| `live_site_key` | `string` | - | 라이브 사이트 키 (site_key) |
| `api_mode` | `enum` | `rest` | KCP 연동 방식 |
| `live_cert_pem` | `string` | - | 라이브 서비스 인증서 (REST) |
| `live_private_key_pem` | `string` | - | 라이브 개인키 (REST, PKCS8) |
| `live_private_key_password` | `string` | - | 라이브 개인키 비밀번호 (REST) |
| `redirect_success_url` | `string` | `{shopBase}/orders/{orderId}/complete` | 결제 성공 리다이렉트 URL |
| `redirect_fail_url` | `string` | `{shopBase}/checkout` | 결제 실패 리다이렉트 URL |
| `use_escrow` | `boolean` | `false` | 에스크로 결제 활성화 |
| `escrow_test_site_cd` | `string` | - | 테스트 에스크로 사이트 코드 |
| `vbank_expire_days` | `integer` | `3` | 가상계좌 입금 만료(일) — 사용 안 함 |
| `easy_pay_allow_with_other_pg` | `boolean` | `false` | - |
| `easy_pay_payco` | `boolean` | `false` | - |
| `easy_pay_naverpay` | `boolean` | `false` | - |
| `easy_pay_naverpay_point` | `boolean` | `false` | - |
| `easy_pay_kakaopay` | `boolean` | `false` | - |
| `easy_pay_applepay` | `boolean` | `false` | - |

기본값 파일: `config/settings/defaults.json` · 설정 화면 레이아웃: `resources/layouts/admin/plugin_settings.g7.html`
<!-- @generated:settings-schema END -->

**REST 인증 자료** — 라이브 인증 자료 칸은 전환 전에 미리 넣을 수 있도록 두 모드 모두에서 보입니다. 인증서·개인키는 파일을 고르거나 끌어다 놓으면 `readPemFile` 핸들러가 브라우저에서 글자로 읽어 칸에 채웁니다 — 파일 업로드 경로는 없고, 저장·검사·암호화는 붙여 넣을 때와 같습니다. 인증서 칸은 암호화하지 않으므로 개인키가 든 파일은 칸에 넣지 않습니다. 테스트 인증 자료는 설정으로 받지 않습니다 — 테스트 모드는 플러그인에 동봉한 KCP 공개 테스트 서비스 인증서·개인키(KCP 개발자센터 공개본, 2031-06-28 만료, 비밀번호 공개값)를 쓰고, KCP 가 재발급하면 플러그인 업데이트로 바뀝니다. 라이브(`live_*`)에는 대체값이 없습니다. 시스템 점검 응답 `summary.rest_credentials.source` 가 `stored`·`public_test` 로 출처를 알립니다.

<!-- @intent START -->
`test_*`/`live_*` 쌍 구조는 `sirsoft-pay_kginicis`와 동일한 이유입니다 — 테스트 모드와 운영
모드가 완전히 다른 자격증명 집합을 쓰므로 `is_test_mode`를 켜고 꺼도 서로의 값을 덮어쓰지
않습니다. kginicis 와 달리 `japan_*` 설정군이 전혀 없는 것은 이 플러그인이 KCP 의 일본/CBT
결제 상품을 구현하지 않기 때문입니다(§data-model.md, §architecture.md) — 이 플러그인에
일본 결제를 요구하는 요청이 오면 새 설정 키를 추가하는 대신 별도 플러그인 여부를 먼저
검토해야 합니다.
<!-- @intent END -->

## 권한

<!-- @generated:permissions START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_선언된 권한이 없습니다._
<!-- @generated:permissions END -->

<!-- @intent START -->
결제 설정 접근 권한은 이커머스의 관리자 권한 체계 안에서 다뤄집니다 — PG 마다 별도 권한을
선언하면 PG 를 여러 개 설치했을 때 "결제 설정을 볼 수 있는 사람"이라는 하나의 개념이
플러그인 수만큼 중복 정의됩니다.
<!-- @intent END -->

## 메뉴

<!-- @generated:menus START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
_등록하는 메뉴가 없습니다._
<!-- @generated:menus END -->

<!-- @intent START -->
설정 화면(`plugin_settings.g7.html`)은 코어의 "플러그인 관리 > 설정" 공통 진입점을 통해
접근합니다 — PG 플러그인마다 전용 사이드바 메뉴를 만들면 PG 를 여러 개 설치했을 때 메뉴가
난립합니다.
<!-- @intent END -->

## 설정 화면 권한

- 들어가기: 「플러그인 보기」(`core.plugins.read`). 「플러그인 수정」 권한이 없으면 읽기 전용 안내와 함께 보이고 입력·저장·변경 단추가 잠깁니다 — 화면 계산값 `isPluginReadOnly` 는 조회 응답 `abilities.can_update !== true` 입니다.
- 저장·변경: 서버가 수정 권한으로 막습니다(아래 「라우트」 표의 권한). 화면 진입 권한을 「수정」으로 올리지 마세요 — 보기 권한만 있는 운영자가 「레이아웃 접근 권한이 없습니다」 오류 화면만 보게 됩니다(잠금 시험 `tests/Unit/Plugins/PluginSettingsLayoutPermissionTest.php`).

## 라우트

<!-- @generated:routes START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 종류 | 파일 | URL prefix |
|---|---|---|
| `api` | `src/routes/api.php` | `/api/plugins/sirsoft-pay_nhnkcp/...` |
| `web` | `src/routes/web.php` | `/plugins/sirsoft-pay_nhnkcp/...` |

확장 라우트는 **활성 상태인 확장의 것만** 등록됩니다. 라우트 정의를 바꾸면 라우트 캐시 재생성이 필요합니다.
<!-- @generated:routes END -->

<!-- @intent START -->
`api`(Bearer 토큰 또는 비회원 주문 조회 토큰으로 주문 주인을 확인하는, 모바일 승인키 발급처럼 브라우저가 직접
호출하는 엔드포인트)와 `web`(콜백·입금통보·공통통보처럼 KCP 서버나 리다이렉트로 도달하는
엔드포인트)이 분리된 이유는 인증 방식이 다르기 때문입니다 — KCP 는 우리 서비스의 Bearer
토큰을 모르므로 콜백 라우트에 `api` 인증 미들웨어를 걸 수 없습니다. 새 KCP 콜백을 추가할
때는 `web` 쪽에 둡니다.
<!-- @intent END -->

## 의존 관계

<!-- @generated:dependencies START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
**이 확장이 의존하는 확장**

| 확장 | 유형 | 버전 제약 | 번들 |
|---|---|---|---|
| `sirsoft-ecommerce` | 모듈 | `>=1.4.3` | ✅ |

**이 확장에 의존하는 확장** (이 확장을 비활성화하면 함께 영향을 받습니다)

없음.
<!-- @generated:dependencies END -->

<!-- @intent START -->
`sirsoft-ecommerce >=1.4.3` 하드 의존은 §data-model.md 에서 설명한 구조(결제 상태는
이커머스가 소유, 이 플러그인은 절차만 소유)의 직접적 결과입니다 — 이커머스 없이는 이
플러그인이 다룰 주문 자체가 존재하지 않습니다. 이커머스의 PG 등록 훅이나 `Order` 모델
구조가 바뀌면 이 최소 버전을 올려야 합니다(§코어 AGENTS.md "확장 → 확장 동기화").
최소 버전 1.4.3 은 결제 조회 계약에 「세금 값을 담은 가장 이른 환불 기록」 조회를 더하고 PG 환불 결과 불명 표식을 둔 버전입니다 — 승인 때 복합과세 기록이 없는 옛 결제의 부분취소 판정과 결과 불명 환불의 장부 표식을 이 계약으로 처리합니다(업그레이드 스텝 1.3.0 의 `00_RequireEcommerce143` 가 그보다 낮은 이커머스에서 갱신을 멈춥니다). 그 앞 1.3.3 은 영세(세율 0%) 금액을 주문 정보로 나눠 주는 버전입니다 — 결제창·부분취소의 비과세 금액(면세 + 영세)을 이 값으로 계산합니다. 그 앞 1.3.0 은 관리자 주문 목록 결제수단 칸의 표시 자리(확장점 `admin_order_list_payment_method_badges`)와 표시 라벨 필터 훅(`sirsoft-ecommerce.order.filter_payment_method_display_label`)을 도입했습니다.
<!-- @intent END -->

# NHN KCP — 아키텍처

> 설계 의도와 계층 구조 · 진입점: [AGENTS.md](../AGENTS.md)

## 설계 의도

<!-- @intent START -->
NHN KCP 표준결제(Standard Pay)를 `sirsoft-ecommerce` 에 연결하는 어댑터입니다. 다른 PG
플러그인(`sirsoft-pay_kginicis`, `sirsoft-tosspayments` 등)이 전부 HTTP API 로 승인을
받는 것과 달리, 이 플러그인의 PC 결제 승인은 **서버에서 KCP CLI 바이너리를 실행**하는
방식입니다 — KCP 가 표준결제 승인 로직을 컴파일된 실행파일로만 배포하기 때문입니다. 이
차이가 데이터 모델(§data-model.md — Repository 조차 없는 이유), 확장점(CLI 실행 권한
점검 API), 금지 패턴(CLI 인자 injection 방어) 전체에 스며 있습니다.

이 플러그인도 결제 상태 자체는 소유하지 않습니다 — 주문·결제 테이블은 `sirsoft-ecommerce`
소유이고, 이 플러그인은 "그 상태를 KCP CLI/SOAP API 와 어떻게 주고받는가"만 책임집니다.

날짜·시각은 DB·결제 메타에 UTC 로 저장하고, 관리자 결제조회 응답(`cancelled_at`·`refunded_at`·에스크로
`registered_at`)에서만 보는 사람 시간대로 바꿉니다. KCP 규격값(가상계좌 `vcnt_expire_term`·요청 시각)과
휴대폰 환불의 「같은 달」 판정은 PG·통신사 규칙이라 한국 시간으로 둡니다.
<!-- @intent END -->

## 계층 지도

<!-- @intent START -->
```text
Controller (PaymentCallbackController / EscrowCommonNotifyController / MobileApprovalController)
  → NhnKcpApiService (CLI 실행 · SOAP 호출 · 인자 사전검증)
  → sirsoft-ecommerce 공개 결제 계약 PaymentGatewayBridge (조회 DTO · 쓰기 메서드 — 이 플러그인 소유 모델 없음)

Listener (RegisterPgProviderListener 등)
  → sirsoft-ecommerce 의 필터 훅에 등록 (컴파일 타임 결합 없음)
  → 필요한 것만 하위 계약으로 주입 (PaymentLookup · ClaimPaymentLookup · PriceFormatter)
```

이커머스 내부 클래스(Model 정적 조회·Service·Repository·테이블 이름)는 쓰지 않습니다. 재시도 가능 판정
(KCP 가 남긴 실패인지, 승인 흔적이 없는지)은 이 플러그인이 하고, 실패 주문을 결제대기로 되돌리는 일은 계약의
`restoreForRetry` 가 합니다 — 결제완료·부분취소 이력이 있으면 거부하고, 정상 상태 전이(전이 훅·활동 로그)와
함께 결제 실패 처리가 취소로 바꾼 주문 상품도 주문 대기로 되돌립니다. 계약이 고객이 할 일이 있는 사유(쿠폰 사용 불가·
할인 한도 소진)로 거부하면 그 안내 문구(`InvalidPaymentTransition::customerMessage()`)를 재결제 준비 응답에 그대로 싣습니다. 주문 meta 의 `nhnkcp_retry_failures`
(최근 5건)·`nhnkcp_retry_count`·`nhnkcp_retry_started_at` 과 결제 meta 의 `retry_count`·`retry_started_at` 은
종전과 같은 값으로 남습니다.

이 플러그인에는 FormRequest 계층이 얕습니다 — 결제 승인·통보 콜백은 사용자가 채운 폼이
아니라 KCP 가 보내는 고정 스키마이므로, 검증의 대부분은 `NhnKcpApiService`의
`assertSafeCliValue()`(CLI 인자 안전성)와 `PreventsReplayCallback`(중복 콜백 방지)이
담당합니다. 일반 CRUD 플러그인의 "Controller → FormRequest → Service → Repository → Model"
5단 계층과 다른 이유가 여기 있습니다.

**REST API 전환(1.2.0 도입)**: KCP 는 실행파일 없이 HTTPS JSON 으로 승인·취소·거래등록을
받는 REST API 를 제공하고, 새 구축에는 이쪽을 권장합니다. 1.x 동안은 운영자가 연동 방식을
고르고(기존 CLI·SOAP 또는 REST), 기존 방식은 2.0.0 에서 제거합니다. REST 쪽 부품은 다음과
같습니다.

- `RestKcpTransport` — 고정 주소(승인 `gw/enc/v1/payment`, 취소·상태변경 `gw/mod/v1/cancel`, 모바일
  거래등록 `trade/register.do`)로 JSON 을 보낸다. 형식이 어긋난 요청은 보내기 전에 거절하고, 보낸 뒤
  HTTP 200 아님·리다이렉트·JSON 아님·결과 코드 형식 위반·연결 실패, 그리고 취소 성공 응답의 거래번호·
  부분취소 금액(취소 후 남은 금액 = 취소 가능액 − 취소액)이 요청과 맞지 않으면 결과 불명
  (`KcpResultUnknownException`)으로 다룬다. 상태변경 요청에는 요청 IP(`mod_ip`)를 싣는다.
- `KcpCredentialService` — 설정에 저장한 서비스 인증서·PKCS8 개인키·비밀번호를 검사하고
  (누락·비밀번호·RSA·짝·유효기간), 요청의 `kcp_cert_info` 와 취소류 서명
  `kcp_sign_data`(`site_cd^tno^mod_type`, SHA256withRSA)를 만든다. 개인키는 승인에는 쓰이지
  않고 취소·환불·에스크로 상태변경에만 쓰인다. 검사 결과와 예외에는 PEM·비밀번호를 담지 않는다.
  테스트 모드는 `KcpPublicTestCredentials`(KCP 공개 테스트 인증서·개인키, 2031-06-28
  만료)를 쓴다 — 라이브에는 대체값이 없다. 시스템 점검 요약의 `rest_credentials.source` 가
  `stored`·`public_test` 로 출처를 알린다.
- `KcpPayType` — 주문·클레임에 저장된 결제수단을 승인 `pay_type`(PACA·PABK·PAVC·PAMC)으로
  바꾼다. 브라우저가 보낸 결제수단 값은 쓰지 않는다 — KCP 가 이 값을 결제창에서 인증된
  수단과 대조하기 때문이다.
- 승인 site_cd — 에스크로 결제창은 에스크로 site_cd(`escrow_test_site_cd`, 라이브는 일반 site_cd)로
  인증하므로 승인도 그 site_cd 로 보내야 한다(일반 site_cd 로 보내면 KCP 8014). 콜백의 `site_cd` 는
  브라우저 값이라 `NhnKcpApiService::resolveApprovalSiteCd()` 가 설정이 정한 에스크로 site_cd·기존 방식
  테스트 모드의 PAYCO 전용 site_cd(`easy_pay_test_site_cd`, 기본 S6729)와 같을 때만 따르고, 그 밖은 일반
  site_cd 다. 승인한 값은 주문 결제 meta·클레임 결제 보관 응답의 `site_cd` 로 남아 입금 통보 대조와
  취소·환급 자격 복원에 쓰인다. 서버 승인이 없는 모바일 평문 가상계좌 발급은 승인키 발급 때 서버가
  `mobile_vbank_state` 에 남긴 `escrow`·`site_cd` 를 근거로 에스크로 표식과 발급 site_cd 를 정한다.
  입금 전 에스크로 가상계좌는 STE5 로 닫는다.
<!-- @intent END -->

## 디렉토리

<!-- @generated:directory-map START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 역할 | 수정 시 필요한 절차 |
|---|---|---|
| `plugin.json` | manifest (버전 SSoT) | version 변경 시 package.json·package-lock.json·composer.json 동기화 |
| `plugin.php` | 진입 클래스 (선언형 표면 SSoT) | 표면 변경 시 `ext:docgen` 재실행 + 코어 최소 버전 검토 |
| `src/Controllers/` | 컨트롤러 | API 표면 변경 시 `api:docgen` 재실행 |
| `src/Http/Requests/` | FormRequest (검증 SSoT) | 검증 규칙은 Service 가 아니라 여기에 둔다 |
| `src/Services/` | 비즈니스 로직 | Repository 인터페이스 주입 (구체 클래스 금지) |
| `src/Listeners/` | 훅 리스너 | Repository 경유 (Model·DB 파사드 직접 접근 금지) |
| `src/routes/` | 라우트 | 모든 라우트에 `name()` 필수 |
| `upgrades/` | 업그레이드 스텝 | DB·설정 구조 변경 시 작성 (모듈/플러그인 전용) |
| `resources/layouts/` | 레이아웃 소스 `.g7.html` (짝 `.json` 은 굽기 산출. 컴포넌트 종류는 `data-type`, 컴파일은 템플릿과 무관) | `php artisan plugin:update sirsoft-pay_nhnkcp --force` (빌드 불필요) |
| `resources/js/` | 프론트 엔트리·핸들러 | `php artisan plugin:build` → `php artisan plugin:update sirsoft-pay_nhnkcp --force` |
| `resources/extensions/` | 다른 확장 레이아웃에 주입하는 조각 | `php artisan plugin:update sirsoft-pay_nhnkcp --force` |
| `editor-spec.json` | 레이아웃 편집기 스펙 | `php artisan plugin:update sirsoft-pay_nhnkcp --force` |
| `dist/` | 커밋되는 빌드 산출물 | `--production` 으로 재빌드 (sourceMappingURL 잔존 금지) |
| `config/` | 확장 config | 설정 기본값은 settings 스키마와 어긋나지 않게 |
| `tests/` | 테스트 | 변경 범위만 필터 실행 |
| `CHANGELOG.md` | 변경 이력 | 버전 상향 시 항목 추가 (미기재 시 버전 상향 불가) |
| `components.json` | 편집기 컴포넌트 선언 (레이아웃 작성자가 읽는 props 계약) | `php artisan plugin:update sirsoft-pay_nhnkcp --force` |
| `bin/` | 확장이 실행하는 외부 바이너리·인증서 | 교체 시 OS별 파일과 권한을 함께 확인 (비면 해당 기능 정지) |
| `assets/icon.svg` | 확장 아이콘 (관리자 목록·설치 마법사 카드) | 정사각·100KB 이하·스크립트 없는 SVG — 교체 후 `php artisan plugin:update sirsoft-pay_nhnkcp --force` |
| `docs/` | 개발자 문서 | 표면 변경 시 `php artisan ext:docgen` 재실행 |
| `lang/` | 다국어 | 키 추가 시 ko·en 동시 반영 + 번들 ja 팩 동기화 |
<!-- @generated:directory-map END -->

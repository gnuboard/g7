# KG 이니시스 — 프론트엔드

> 레이아웃·액션 핸들러·전역 진입점·에셋 · 진입점: [AGENTS.md](../AGENTS.md)

## 레이아웃

<!-- @generated:layouts START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
레이아웃 1개 (루트: `resources/layouts` — 작성 지점은 `.g7.html`, 짝 `.json` 은 `php artisan layout:decompile <경로> --sync` 굽기 산출).

| 그룹 | 개수 |
|---|---|
| `admin` | 1개 |

| 레이아웃 | 그룹 | 종류 | extends |
|---|---|---|---|
| `plugin_settings` | `admin` | 화면 | `_admin_base` |
<!-- @generated:layouts END -->

<!-- @intent START -->
이 플러그인이 소유한 화면 레이아웃은 관리자 설정 화면 하나뿐입니다 — 체크아웃·주문상세의
결제 UI는 이 플러그인 소유가 아니라 §레이아웃 확장(다른 확장/템플릿 레이아웃에 주입되는
조각)으로 존재합니다. "화면"과 "레이아웃 확장 조각"을 헷갈리면 체크아웃 결제 버튼을 찾으러
`resources/layouts/`를 뒤지게 되는데, 실제로는 `resources/extensions/`에 있습니다.

설정 화면의 비밀값 칸(운영 서명 키·INIAPI 키·IV·모바일 해시 키) 옆 보기/숨기기 단추는 아이콘만 있으므로, 현재 상태에 따라
`aria-label` 을 코어 공통 키 `common.show_value`/`common.hide_value` 로 바꾸고 `aria-pressed` 로 펼침 여부를 알립니다.
상태 변수(`_local._show_live_*`)와 두 속성의 조건식은 같아야 합니다 — 하나만 고치면 보이는 값과 읽히는 상태가 어긋납니다.

화면 폭에 따라 달라지는 배치는 Tailwind 반응형 접두(`sm:`·`md:`·`lg:`)를 쓰지 않고 엔진 `responsive` 로 씁니다(예: `<responsive on="desktop" class="…"/>`, `on="640-"`). 갈래의 `class` 는 기본 `class` 를 통째로 바꾸므로 `class` 를 쓰는 갈래에는 그 폭에서 필요한 토큰을 모두 적습니다. 기본 클래스 일부만 바뀌는 갈래는 `class-merge` 로 바뀐 토큰만 적습니다(코어 7.2.1 이상, 예: `<responsive on="desktop" class-merge="…"/>`, 코어 `docs/frontend/responsive-layout.md` 「바뀐 클래스만 덧붙이기」). 한 노드에 커스텀 구간(예 설정 화면 바깥 여백의 `640-1023`)을 두면 나머지 구간도 커스텀(`1024-`)으로 적고 프리셋(`desktop`)과 섞지 않습니다. 확장 유틸리티는 화면에 층 없이 실려 의미 클래스 칸(`@layer g7-extension`)을 이깁니다 — 관리자 결제 조회 조각의 카드 머리 설명처럼 의미 클래스 `pay-kginicis-hidden` 를 단 노드를 넓은 화면에서 보이려면 그 갈래에 `paykginicis:block`·`paykginicis:inline` 같은 표시 유틸리티를 함께 적어야 하고, 이것을 빼면 넓은 화면에서도 숨습니다.

폭 미디어를 품은 의미 클래스 사본(`pay-kginicis-grid-3col-responsive`·`pay-kginicis-grid-2col-responsive`·`pay-kginicis-page-title`·`pay-kginicis-admin-page-content-responsive` 등)도 쓰지 않습니다. 플러그인 CSS 의 폭 규칙 클래스(`pay-kginicis-callback-grid`·`pay-kginicis-label-wide`·`pay-kginicis-indent-wide`)도 같습니다 — 연결 진단 결과의 640px 이상 배치는 폭과 무관한 `pay-kginicis-callback-table--wide`·`pay-kginicis-label-col`·`pay-kginicis-label-indent` 를 `<responsive on="640-">` 구간 값에만 붙입니다. 이 사본들의 정의는 사이트에서 직접 고친 레이아웃의 호환을 위해 폭 부분까지 폐지 예정으로 남아 있고 다음 출시 이후 제거됩니다 — 새 레이아웃은 쓰지 않습니다. 같은 값을 접두 유틸과 `responsive` 구간으로 적습니다 — 예를 들어 넓은 화면에서 3열이 되는 입력 줄은 `class="paykginicis:grid paykginicis:grid-cols-1 paykginicis:gap-4 paykginicis:items-start"` 에 `<responsive on="1024-" class="paykginicis:grid paykginicis:grid-cols-3 paykginicis:gap-4 paykginicis:items-start"/>` 를 둡니다. 알림 상자 다음 칸 여백처럼 그 클래스에 기대던 형제 규칙은 그 자리에 여백 유틸(`paykginicis:mb-4` 등)을 직접 줍니다.
<!-- @intent END -->

### 주문 화면의 결제 블록은 조각이 그린다

주문 상세·신청서 상세(회원·비회원), 주문 완료, 관리자 주문 상세에 붙는 KG이니시스 결제 정보는 모두 레이아웃 조각이 그린다.
예전에는 주입 스크립트 넷(`mypageOrderShowInjector`·`vbankInfoInjector`·`orderCompleteReceiptInjector`·`adminOrderPaymentDisplayInjector`)이
화면 주소 글자를 맞추고 DOM 을 폴링해 끼웠고, 로그인 토큰을 저장소에서 직접 읽어 Bearer 를 붙였으며 `history.pushState` 를 덮어썼다.
쇼핑몰 경로를 바꾼 설치본에서는 조용히 빠졌다(1.2.0 에서 조각으로 옮김).

| 화면 | 조각 | 붙는 자리 | 데이터 |
|---|---|---|---|
| 주문 상세·신청서 상세 결제 정보 카드 | `resources/extensions/user_order_show.g7.html` | 확장점 `mypage_order_payment_provider_slot` | 마운트 때 영수증 API 1회 → `_local._kgReceipt` |
| 주문 완료 결제 금액 요약 | `resources/extensions/user_order_complete_receipt.g7.html` | `shop/order_complete` 의 id `order_complete_payment_summary` | 마운트 때 영수증 API 1회 → `_local._kgOcReceipt` |
| 관리자 주문 상세 결제수단 칸 | `resources/extensions/admin_order_payment_query.g7.html` | `admin_ecommerce_order_detail` 의 id `payment_method_block_{{payIdx}}` | 같은 조각의 데이터 소스 `kginicis_status` |

- 영수증 API(`GET /api/plugins/sirsoft-pay_kginicis/user/orders/{orderNumber}/receipt`)는 회원이면 토큰(`auth_mode=optional`),
  비회원이면 상태 계약 `_global.guestOrderToken` 을 `X-Guest-Order-Token` 헤더로 실어 부른다. 주문번호는 주소가 아니라 불러온 주문
  (`order.data.order_number`)에서 읽는다 — 같은 카드가 주소에 클레임 번호가 실린 신청서 상세에서도 쓰인다.
- **마운트 조회는 조건을 단 노드의 안쪽 노드에 둔다.** 엔진은 `data-if` 가 거짓이어도 그 노드의 `<on event="mount">` 를 실행한다.
  바깥 노드에 두면 다른 결제대행사 주문에서도(또는 주문을 불러오기 전 빈 주문번호로) 조회가 나간다.
- 응답 하나로 간편결제 이름 행, 가상계좌 입금 안내(관리자에게만 은행코드 — 응답의 `vbank_bank_code`), 일본 편의점 입금 안내,
  영수증 링크, CBT 결제확인서 버튼을 그린다. 결제 방법 행 값과 관리자 결제수단 칸 값·상단 배지는 템플릿·이커머스 소유라 바꾸지 않고
  따로 한 줄을 덧붙인다.
- 영수증 링크는 결제사 주소를 글자 그대로 적지 않는다. 적으면 레이아웃 편집기의 저장 게이트(외부 URL 금지)가 거절한다 — API 가 준
  `receipt_url` 로 그린다.
- 주문 완료 조각이 붙는 id `order_complete_payment_summary` 는 템플릿 소유다. 템플릿이 그 id 를 달지 않으면 조각은 오류 없이 나타나지 않는다.
- 주문 상세(회원·비회원)의 영수증 줄은 조각이 id `kginicis-mp-receipt-row` 로 그린다.
- 「구매결정」(에스크로) 링크는 영수증 조회 응답의 `escrow_confirm_url`(본인 에스크로 결제에만 내려 주는 10분 서명 주소)로 열고, 그 주소가
  없으면 그리지 않는다. 새 창에는 화면의 토큰 로그인이 실리지 않으므로, 구매결정 창(`UserEscrowConfirmController::show`)은 세션 로그인
  또는 그 서명(`uid`)으로 본인을 확인한다.

### 영수증 글자는 요청 언어로 오고, 조각은 항목을 키로 찾는다

영수증 조회 응답의 버튼 이름·확인서 제목·안내·항목 이름·결제수단 이름·간편결제 이름은 서버가 요청 언어로 번역해 보낸다.
그래서 확인서 항목(`receipt_fields`)을 이름(`label`)으로 찾으면 영어·일본어 화면에서 못 찾는다 — 일본 편의점 입금 안내는 항목의
고정 키(`key`: `deposit_status`·`amount`·`cvs_code` 등)로 값을 찾고, 편의점 결제 여부도 응답의 결제수단 코드(`cbt_pay_method`)로 가린다.
조각의 제목·행 이름, 서버가 이름을 주지 않았을 때의 버튼 이름, 확인서 팝업의 인쇄 버튼은 `resources/lang` 의 `user.*` 키로 그린다.

입금 안내의 입금 기한은 쇼핑몰이 사용자 언어·시간대로 서식을 입혀 주는 `payment.vbank_due_at_formatted` 를 그대로 쓴다.
플러그인은 날짜에 서식을 입히지 않는다 — 원시 값(`vbank_due_at`)을 한국 서식·한국 시간으로 바꿔 쓰면 영어·일본어 화면에도
한국식 날짜가 나온다.

입금 안내에는 은행·계좌번호·예금주 다음에 **입금 금액**(`user.vbank_amount`)과 끝에 **자동 취소 안내**(`user.vbank_notice`)를 붙인다 — 나이스·KCP 와 같은 구성이다. 입금 금액은 실제로 입금할 결제예정금액(`total_due_amount_formatted`, 마일리지 차감 뒤)이고, 그 값이 없는 비회원 응답에서는 주문금액(`total_amount_formatted`)으로 대신한다(비회원은 마일리지를 쓰지 못한다). 이 영역은 입금 대기 주문에만 붙으므로 경고도 늘 함께 붙는다.

## 액션 핸들러

<!-- @generated:handlers START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
핸들러 3개 (정의: `resources/js/handlers/index.ts`).

| 핸들러 | 레이아웃에서 부르는 이름 |
|---|---|
| `requestPayment` | `sirsoft-pay_kginicis.requestPayment` |
| `copyToClipboard` | `sirsoft-pay_kginicis.copyToClipboard` |
| `openReceipt` | `sirsoft-pay_kginicis.openReceipt` |
<!-- @generated:handlers END -->

<!-- @intent START -->
`requestPayment` 하나로 PC/모바일/CBT 3가지 프로토콜을 전부 처리합니다 — 체크아웃 버튼은
결제수단·통화가 무엇이든 이 핸들러 하나만 호출하고, PC 결제창을 열지 모바일 폼을 제출할지
CBT 인증 URL로 이동할지는 핸들러 내부에서 서버 응답(§API `/payment/*/signature`,
`/payment/cbt/hash-data`)에 따라 분기합니다. 레이아웃 JSON 작성자가 결제수단별로 다른
핸들러를 호출할 필요가 없다는 뜻입니다.

`copyToClipboard` 는 플러그인 설정의 가상계좌 입금통보 주소를 복사합니다(상점관리자에 그대로 붙여 넣는 값).
설정 화면이 어느 관리자 템플릿으로 그려지든 같게 동작해야 하므로 특정 템플릿의 핸들러에 기대지 않고 플러그인이 직접 둡니다(코어에는 클립보드 핸들러가 없습니다). `navigator.clipboard` 가 막힌 비보안(HTTP) 접속에서는 숨긴 입력칸 복사로 내려갑니다.

`openReceipt` 는 주문 화면 조각의 영수증·결제확인서 버튼이 부릅니다. 조각이 마운트 때 받아 둔 영수증 조회 응답을 `receipt` 로 넘기면
외부 영수증 주소(https 만)는 opener 를 끊은 크기 지정 창으로, CBT 결제확인서는 응답 항목을 이스케이프한 인쇄용 문서로 엽니다.
다시 조회하지 않습니다 — 클릭과 같은 틱에서 창을 열어야 팝업 차단에 걸리지 않습니다.

`requestPayment` 는 결제수단을 액션 인자(`pgPaymentData.payment_method`, 서버가 주문에 저장한 값) 하나에서만, 결제 통화도 인자
(`pgPaymentData.currency`, 주문 스냅샷 환율로 환산한 청구 통화)에서만 읽습니다. 화면 상태(엔진 내부 `_local`)를 뒤져 채우지 않고,
결제수단이 없으면 결제창을 열지 않고 오류 창으로 끝냅니다.
<!-- @intent END -->

## PRO 결제창 진입 조건

설정 「INIpay PRO 결제창 사용」(`use_inipay_pro`)이 켜져 있고 금액위변조 해시키가 있으면(client-config `pro_enabled`) 1,000원 이상에서 지원되는 국내 결제수단을 PRO로 연다. 카드 포인트 설정이 켜진 경우 PC 일반 신용카드만 포인트 선택을 위해 기존 결제창으로 보낸다. PC 계좌이체·가상계좌·휴대폰·간편결제와 모바일 일반 카드는 각자의 PRO 진입 조건을 따른다. 설정을 끄면 PC 표준결제창과 모바일 결제창을 쓴다(모바일 결제창도 같은 해시키를 쓴다).

간편결제 사용 여부는 주문서에 보이는 결제수단(이커머스 주문설정)이 정한다. 핸들러는 결제 시점에 다시 판정하지 않는다 — NHN KCP·나이스페이먼츠와 같은 기준이고, 다른 값으로 한 번 더 막으면 두 값이 어긋날 때 주문서에 보이는 수단이 결제하기에서 막힌다.

1,000원 기준은 소액 승인 호환성을 확인하기까지 유지하는 플러그인 전환 정책이다. PRO 결제창 응답은 1,000원 미만에도 확인됐다. 공식 SDK의 `d_card=cardpoint`는 포인트 직접 호출 경로이며, 기존 포인트 선택·차감과의 호환성은 계약 상점의 승인 결과로 확인해야 한다. [공식 PRO 매뉴얼](https://manual.inicis.com/pay/pro.html) · [공식 PRO SDK](https://paypro.inicis.com/std/payment/js/INIPayPro_v2.js)

## PC PRO 간편결제 직접 호출

PRO가 지원하는 삼성페이(B)·L.pay(L)·카카오페이(O)·네이버페이(N)는 PC에서도 `P_RESERVED.d_easypay`로 선택한 수단을 바로 연다. 코드는 [공식 PRO 매뉴얼](https://manual.inicis.com/pay/pro.html)의 ‘간편결제 코드’ 표를 따른다. 결제창 진입과 승인은 해당 가맹점의 계약으로 확인해야 한다.
PRO에서 모바일은 페이지로 이동하고, PC 일반 카드·계좌이체·가상계좌·휴대폰은 모달로 연다.

PC 팝업 수명은 `resources/js/proEasyPayPopup.ts`에서 관리한다. 서명 요청부터 시도를 하나로 제한하고, SDK의
`createPopup()` 실행 동안만 `POPUP_FAIL` 콜백을 연결한다. 팝업을 닫을 때 SDK가 호출하는 인자 없는 `viewOff()`는
기존 닫힘 처리로 연결한다. 주문은 소유권을 확인하는 닫힘 보고와 제출 상태 해제를 수행하고, 클레임 추가결제는 원래 상세로 돌아간다.
차단된 구매자는 오류 안내 창에서 사이트 팝업을 허용한 뒤 다시 결제하라는 안내를 받는다. 비동기 서명·SDK 준비 뒤에 창을 여는
구조이므로 실제 브라우저가 팝업을 차단할 수 있으며, 차단 우회나 브라우저 허용 설정의 자동 변경은 하지 않는다.

생성이 끝나면 콜백을 즉시 원복한다. 신뢰된 PRO 출처에서 현재 주문의 결과가 도착하면 닫힘 보고를 중단하고,
SDK가 기존 결과 폼을 한 번 제출하도록 둔다. 별도 결과 폼이나 SDK message 리스너를 추가하지 않고 SDK도 재로드하지 않는다.
닫힘·차단·결과 수신·페이지 이탈 때 연결한 메서드와 리스너를 해제한다. 이전 닫힘 보고가 늦게 끝나도 새 시도 정보는 보존한다.
SDK가 이 수명 인터페이스를 제공하지 않으면 결제 모듈 오류 안내로 끝낸다.

회귀: `resources/js/__tests__/handlers/requestProPayment.test.ts`, `resources/js/__tests__/paymentCloseMessageListener.test.ts`.
공식 옵션: [INIpay PRO 매뉴얼](https://manual.inicis.com/pay/pro.html).

### 네이버페이 요청 실패 진단

네이버페이는 `P_RESERVED.d_easypay=N`으로 요청한다. `I`는 공식 PRO 간편결제 코드표의 네이버페이 값과 다르다.
매뉴얼의 ‘간편결제’ 링크가 여는 코드표는 별도로 불러오는 [간편결제 코드 표](https://manual.inicis.com/assets/add-option.html#popup_90)에 있다.
매뉴얼 본문에서 표를 찾지 못했거나 테스트 결제창에서 수단이 보이지 않는다는 이유만으로 가맹점 미계약이라고 단정하지 않는다.
요청 코드를 먼저 대조하고, 가맹점 계약 및 실제 승인 결과는 별도로 확인한다.
회귀 테스트는 `requestProPayment.test.ts`의 ‘네이버페이는 공식 코드 N을 SDK에 전달한다’이며 PC·모바일을 모두 검사한다.

## 전역 진입점

<!-- @generated:frontend-entry START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 항목 | 값 |
|---|---|
| 엔트리 파일 | `resources/js/index.ts` |
| 전역 객체 | `window.__SirsoftKginicis` |
| 재등록 진입점 | `initPlugin()` |

로케일 전환 시 코어가 이 진입점을 호출해 핸들러를 다시 등록합니다. 진입점은 핸들러 재등록만 수행하고 1회성 부팅 작업을 포함하지 않습니다.
<!-- @generated:frontend-entry END -->

<!-- @intent START -->
`window.__SirsoftKginicis` 로 노출되는 이유는 코어가 로케일 전환 시 이 이름으로 재등록
진입점을 찾기 때문입니다(§코어 AGENTS.md "재등록 진입점"). `initPlugin()`이 KG 이니시스 결제창
스크립트(`INIStdPay.js`·`INIPayPro_v2.js`) 자체를 미리 로드하지 않는 것도 의도입니다 — 그 스크립트는
`requestPayment` 핸들러가 실제 결제 시도 시점에만 동적으로 로드합니다(모든 방문자가 결제
페이지에 오는 것은 아니므로 전역 부팅에서 미리 불러올 필요가 없습니다).
<!-- @intent END -->

## 에셋

<!-- @generated:assets START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 경로 | 구분 |
|---|---|
| `dist/css/plugin.css` | 빌드 산출물 (커밋 대상) |
| `dist/js/plugin.iife.js` | 빌드 산출물 (커밋 대상) |
| `editor-spec.json` | 레이아웃 편집기 스펙 (manifest) |

로딩 설정: `{"strategy":"global","priority":100,"dependencies":[]}`
<!-- @generated:assets END -->

<!-- @intent START -->
KG 이니시스가 제공하는 `INIStdPay.js`·`INIPayPro_v2.js`/모바일 결제창 스크립트는 이 목록에 없습니다 — 그
스크립트들은 KG 이니시스 CDN 에서 결제 시도 시점에 동적으로 로드되는 제3자 자산이라, 이
플러그인이 빌드 시 번들링하는 `dist/` 산출물과는 다른 층입니다. 결제창 자체는 KG 이니시스가 그리므로
이 플러그인의 CSS 산출물(`dist/css/plugin.css`, 원본 `resources/css/main.css`)은 이 플러그인 화면(환경설정 화면과
다른 화면에 붙는 조각)의 스타일 전부를 싣습니다 — 템플릿 CSS 에 기대지 않습니다. 배치·색 유틸리티는 `paykginicis:` 접두
Tailwind 빌드로, 템플릿에서 가져온 의미 클래스는 `pay-kginicis-*` 사본(가장 낮은 칸 `@layer g7-extension`, 생성 파일
`resources/css/g7-extension.generated.css`)으로, 안내 글자색(경고·성공·위험·안내, 다크 모드 짝 포함)은 접두
`pay-kginicis-tone-*` 손 CSS 로 둡니다. 다크 모드는 템플릿의 `.dark` 대신 코어의 중립 표식(`data-g7-color-scheme`)을 따릅니다.
템플릿이 의미 클래스의 이름·색을 바꾸거나 다른 CSS 라이브러리를 써도 이 화면은 따라 바뀌지 않습니다(7.1.0 때 템플릿
의미 클래스에 기댄 경고 본문이 초록으로 바뀐 사례). 다른 결제 플러그인도 같은 이름 체계를 쓰지만 앞글자가 달라
서로를 참조하지 않습니다.
<!-- @intent END -->

### 엔화 결제수단 제한은 서버가 한다

결제 통화별 결제수단 제한(엔화면 이니시스 수단 중 카드·PayPay·편의점만, 엔화 외면 일본 전용 수단 제외)은 브라우저가 아니라
서버 리스너 `RestrictPaymentMethodsForCurrencyListener` 가 이커머스 훅 `sirsoft-ecommerce.checkout.filter_payment_methods_for_currency`
에 답해 정한다. 주문서 응답의 `allowed_payment_methods` 로 템플릿이 버튼을 거르고, 주문 생성 검증도 같은 판정을 쓴다.
예전 브라우저 제한기(`checkoutJpyPaymentMethodRestrictor`)는 주문서 응답을 `window.fetch` 덮어쓰기로 고치고 그려진 버튼을 숨겼는데,
직접 POST 로 우회됐고 쇼핑몰 경로가 `/shop` 이 아니면 동작하지 않았다(1.2.0 에서 삭제).

### 관리자 결제수단 설정의 브랜드 마크는 카탈로그가 내려 준다

간편결제 6종(네이버페이·삼성페이·L.pay·카카오페이·PayPay·일본 편의점)의 브랜드 마크(SVG)는 결제수단 카탈로그 리스너
(`RegisterEasyPayMethodsListener`)가 `brand_mark` 로 실어 보내고, 이커머스가 저장 항목에 `_cached_brand_mark` 로 옮겨 둔다.
화면은 그 값을 그린다 — 주문서는 이미 `brand-mark` 컴포넌트로 그린다. 관리자 쇼핑몰 설정의 결제수단 목록(이커머스 소유)도
같은 값으로 그려야 하며, 예전처럼 화면 스크립트가 그려진 아이콘을 바꿔 끼우지 않는다(`adminPaymentMethodBrandInjector` 는 1.2.0 에서 삭제).

## 결제창 닫힘 보고의 소유자 증명

<!-- @intent START -->
결제창 닫힘 보고(`POST /api/plugins/sirsoft-pay_kginicis/payment/close-report`)는 결제대기 주문을
실패·취소로 바꾸므로 서버가 **주문 소유자만** 받아 준다(KVE-2026-2434). 주문자 이메일·전화번호는
제3자도 알 수 있어 소유 증명이 되지 못하므로 보내지 않는다.

- 회원: `G7Core.api` 가 `Authorization: Bearer …` 를 스스로 싣는다 — 호출부는 아무것도 붙이지 않는다.
- 비회원: 쇼핑몰 상태 계약 `_global.guestOrderToken`(공개 API `G7Core.state.get()`)의 조회 토큰을 `X-Guest-Order-Token` 헤더로 싣는다.
  저장소 키를 직접 읽지 않는다 — 쇼핑몰이 저장 방식을 바꾸면 조용히 깨진다. 로그인하면 쇼핑몰이 이 토큰을 비운다.

헤더는 `resources/js/guestOrderToken.ts` 의 `buildGuestOwnershipHeaders()` 한 곳에서 만든다. 보고는 `G7Core.api` 로만 보낸다 —
직접 `fetch` 로 보내는 폴백은 두지 않는다(Bearer 부착과 401 처리가 코어 몫이다). 토큰이 없으면 서버가 403 으로 거부하고 화면 흐름은
그대로 진행한다 — 결제대기 주문은 이커머스 만료 정리 잡이 정리한다.

결제창을 닫았을 때 체크아웃 제출 상태를 푸는 일은 체크아웃 화면에서만 한다. 체크아웃 화면은 템플릿 상태 계약 `_global.shopBase`
(쇼핑몰 경로 앞머리, 루트면 빈 문자열)로 `{shopBase}/checkout` 인지 판정한다 — 경로 글자 `/shop/checkout` 을 박지 않는다.
상태 계약이 아직 채워지지 않았으면 체크아웃으로 단정하지 않고 잠시 다시 본다.
<!-- @intent END -->

## 클레임 추가결제 창을 닫을 때

<!-- @intent START -->
교환·반품·환불 신청서의 추가결제는 주문 결제가 아니다. 이커머스가 결제 데이터에 `pg_payment_data.claim_cancel_return_url`
(회원은 신청서 상세 `?claim_payment=cancelled`, 비회원은 주문 조회 화면 — `ClaimPaymentRedirect::cancelled`)을 실어 보내면,
결제창을 닫을 때 닫힘 보고를 보내지 않고 그 주소로 이동한다. 닫힘 보고는 결제대기 **주문**을 실패로 바꾸는 요청이라
클레임 결제에는 대상이 없고, 이동하지 않으면 신청서 상세가 「결제 진행 중…」 버튼에 멈춘 채 안내도 뜨지 않는다.
신청은 그대로 남고, 신청서 상세가 「결제를 취소하셨습니다」 안내와 함께 [결제하기]를 다시 연다.

처리 위치: 결제 요청이 `markStandardPaymentCloseReportContext()` 에 `claimCancelReturnUrl` 을 함께 기억하고,
`resources/js/paymentCloseMessageListener.ts` 가 닫힘 메시지를 받으면 `returnToClaimDetailIfClaimPayment()` 로 먼저 이동한다.
<!-- @intent END -->

## 클레임 추가결제 창을 열기 전 실패

<!-- @intent START -->
교환·반품·환불 신청서의 추가결제(`pg_payment_data.claim_cancel_return_url` 이 있는 결제)에서 결제창을 열기 **전에** 실패하면
주문서 전용 오류 모달·토스트를 띄우지 않고 사용자 문구를 담은 `Error` 를 던진다. 신청서 화면에는 그 모달이 없어, 종전에는 안내 없이
「결제 진행 중…」에 멈췄다. 쇼핑몰 신청서 핸들러가 `G7Core.dispatch` 결과로 받아 진행 표시를 내리고 문구를 보여 준다(계약:
쇼핑몰 `modules/_bundled/sirsoft-ecommerce/docs/api/claim-payments.md` 「결제 플러그인 연동 계약」, 쇼핑몰 1.4.0 이상). 상태 코드 없는 오류라 템플릿의 상태 코드별 오류 처리는
타지 않는다. 주문 결제는 종전대로 주문서 오류 안내를 쓴다.

처리 위치: `resources/js/handlers/requestPayment.ts` 의 `requestPaymentHandler()` 의 catch. 핸들러 안의 실패는 모두 한 catch 로 모이므로 그 자리에서 클레임 결제면 던진다.
<!-- @intent END -->

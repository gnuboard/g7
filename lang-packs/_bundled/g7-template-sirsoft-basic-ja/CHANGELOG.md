# Changelog

이 언어팩의 모든 주요 변경사항을 기록합니다.
형식은 [Keep a Changelog](https://keepachangelog.com/ko/1.1.0/)를 따르며,
[Semantic Versioning](https://semver.org/lang/ko/)을 준수합니다.

## [1.4.1] - 2026-12-16

### Added

- 게시판 그룹 메인 화면(`board.group.*`, 「グループメイン」·「その他」 등), 그룹 메인 페이지 제목(`user.board.group_title`), 레이아웃 편집기 데이터 소스 이름(`editor.data_source.boardGroup`·`groupLatest`)의 일본어 번역을 추가했습니다. 메뉴 링크 입력 안내(`settings.screen.menu.url_hint`)에 그룹 메인 주소 예시를 넣고, 「アドレスをコピー」로 가져오는 길은 새 안내 상자 문구(`settings.screen.menu.url_group_notice`)로 옮겨 원문에 맞췄습니다.
- 개인결제 결제 링크 화면·마이페이지 「개인결제」 탭·주문 상세 「추가 결제」 칸 일본어 번역을 추가했습니다. 결제 링크 화면의 「결제 금액」 칸 문구는 주문서와 같은 번역(「決済金額」·「合計決済金額」)을 쓰고, 가상계좌 안내(`shop.personal_payment.method.vbank_info`)를 더했습니다.
- 게시판별 글 추가 항목 묶음의 이름(`board.post_fields.group_label`) 일본어 번역을 추가했습니다.
- 주문 상세의 「주문서 추가 정보」 수정 문구(`mypage.order_detail.extra_fields_edit*`)의 일본어 번역을 추가했습니다.
- 글 목록의 게시물 이동·복사 줄과 창, 글 보기의 이동·복사 기록(`board.relocate.*`) 일본어 번역을 추가했습니다.

- 비회원 구매 안내 창, 주문서의 희망배송일과 개인정보 동의, 전화 문의 상품, 내 리뷰의 승인 상태 문구의 일본어 번역을 추가했습니다.
- 후기 작성 창의 승인 안내(`mypage.order_detail.review_modal.approval_notice`) 일본어 번역을 추가했습니다.
- 상품 상세의 제조사·원산지·모델명(`shop.product.manufacturer`·`origin`·`model_name`) 일본어 번역을 추가했습니다.
- 상품 상세의 조회수(`shop.product.view_count`)와 상품 목록·통합검색의 조회순 정렬(`shop.sort.views`·`search.sort.views`) 일본어 번역을 추가했습니다.
- 라벨별 상품 목록 화면과 라벨 칩 줄·라벨 뱃지 링크(`shop.label.*`·`shop.label_filter.*`·`shop.product_card.label_link`·`shop.product.label_link`), 레이아웃 편집기의 「라벨 상품 진열」 블록 컨트롤과 데이터 소스 이름(`editor.control.lb_*`)의 일본어 번역을 추가했습니다.
- 레이아웃 편집기 홈 화면 상태의 페이지 노출 항목 이름(`editor.state.page_placements_home_*`)을 「ページ項目あり」·「ページ項目0件」·「ページ本文が空」으로 바꿨습니다 — 편집기가 처음에는 페이지 항목 없이 보이게 바뀐 데 맞췄습니다.
- 마이페이지 주문의 적립된 마일리지 문구(`mypage.orders.points_earned`·`mypage.order_detail.points_earned`)의 일본어 번역을 추가했습니다.
- 게시판 권한 세분화 문구의 일본어 번역을 추가했습니다 — 글 상세 거부 화면의 둘째 줄 「この掲示板は一覧のみ閲覧できます。」(`board.access_denied.*`), 글쓰기의 글자 모드 안내(`board.form.html_downgraded`), 상품 상세 문의 탭의 「お問い合わせを見る権限がありません」과 내용 가림 안내(`shop.*.list_denied`·`content_hidden`).

## [1.4.0] - 2026-12-11

### Added

- 게시판 설정 소항목 화면 문구의 일본어 번역을 추가했습니다 — 글쓰기 양식 고르기와 바꾸기 확인 줄(`board.form.post_template.*`), 글 보기 아래 목록 머리글(`board.sibling_list.heading`), 댓글 수 잠금 안내(`board.post.comment_lock_notice`), 편집기 데이터소스 이름(`editor.data_source.siblingPosts`).
- 방문자 카운터의 「현재」 칸 이름과 레이아웃 편집기의 칸 표시 설정 문구의 일본어 번역을 추가했습니다.
- 광고성 메일 수신거부 화면(`auth.unsubscribe.*`) 문구의 일본어 번역을 추가했습니다.
- 마이페이지 「내 프로필 공개」 토글과 재변경 안내, 프로필 이미지 용량 오류(`mypage.profile.*`), 공개 프로필의 비공개 안내(`user.profile.private_notice`) 일본어 번역을 추가했습니다.
- 게시판 글쓰기 링크 칸·글 보기 링크 목록과 클릭 수·첨부 다운로드 수(`board.form.links`·`board.links.*`·`board.attachments.download_count`), 업로더 첨부 설명 칸(`attachment.description_placeholder`·`description_label`), 레이아웃 편집기 컨트롤(본문 링크 rel 정리·파일 설명 칸) 문구의 일본어 번역을 추가했습니다.
- 인기검색어 위젯(`user.popular_searches.*`)과 편집기의 인기검색어·최신글 컴포넌트 문구(`editor.control.ps_*`·`lp_*`, `editor.component.popular_searches`·`latest_posts.*`, `editor.data_prop.popular_search_*`, `editor.data_source.popular_searches`, `layout_editor.palette.popular_searches.label`)의 일본어 번역을 추가했습니다.
- 새글 모음 화면 문구의 일본어 번역을 추가했습니다 — 머리 메뉴 자동 항목 「새글」(`settings.header.menu.auto.new`), 새글 모음 목록·필터·빈 목록·선택 삭제 확인 창(`board.new.*`), 레이아웃 편집기의 새글 모음 목록 데이터 소스 이름.
- 새글 모음 작성자 이름 메뉴의 「이 회원의 새글만」(`board.new.menu.by_user`) 일본어 번역을 추가했습니다.
- 새글 모음 회원 필터 칩에서 이름을 알 수 없을 때 쓰는 문구(`board.new.filter.by_author_unknown`)와 끝을 넘긴 쪽의 안내·첫 쪽 링크(`board.new.empty.past_end`·`first_page`)의 일본어 번역을 추가했습니다.
- 템플릿 1.5.0 의 새 문구 일본어 번역을 추가했습니다 — 템플릿 설정 「문서」 탭(문서 여섯 개의 이름과 설명, 페이지 고르기의 「연결 안 함」·직접 입력·미발행 표시), 「기본값으로」 확인 창과 결과 안내, 회원가입 화면의 「등록된 이용약관이 없습니다」 안내.
- 레이아웃 편집기의 페이지 본문 블록 이름과 속성 칸(페이지 주소 이름, 제목 보이기, 「더 보기」 링크, 접는 높이), 홈 화면 상태 이름, 문서 링크 가용 여부 데이터 소스 이름의 일본어 번역을 추가했습니다.
- 템플릿 1.5.1 의 기획전(「特集」) 화면 문구 일본어 번역을 추가했습니다 — 기획전 목록·상세(`shop.exhibitions.*`), 머리 메뉴 자동 항목 「特集」(`settings.header.menu.auto.exhibitions.*`), 내비게이션(`nav.exhibitions`·`user.nav.exhibitions`), 화면 제목, 편집기 데이터소스 이름 3종.
- 상품 목록 정렬 「おすすめ順」(`shop.sort.default`) 일본어 번역을 추가했습니다.

### Changed

- 편집기의 프로필 이미지 업로더 「최대 파일 크기」 단위를 MB 에서 KB 로 고쳤습니다(`editor.control.au_max_size.label`).

빌드 스크립트의 번역 API 를 쓸 수 없어 이번 문구는 세션이 같은 팩의 기존 표현에 맞춰 직접 번역했습니다.

## [1.3.1] - 2026-11-27

### Added

- 쿠폰존·마이페이지 쿠폰함·내 리뷰·활동 기록·보안 카드(모든 기기 로그아웃)·헤더 메뉴 「쿠폰존」 문구의 일본어 번역을 추가했습니다.

## [1.3.0] - 2026-11-20

### Added

#### 회원 항목과 표시 이름

- 추가 정보 입력 화면의 편집기 상태 라벨 3개(`editor.state.required_info_*`)를 일본어로 추가했습니다. 전에 고른 표시 이름 종류를 더 이상 쓸 수 없을 때의 안내(`member.display_name.reselect`)를 원본 문구에 맞춰 고쳤습니다.
- 레이아웃 편집기의 「회원 항목 입력칸」 컴포넌트 이름과 기본 문구, 가입 항목과 내 정보 항목 데이터 소스 이름, 가입 화면과 내 정보 화면의 회원 항목 문구(`member.fields.*` — 주소 칸 이름, 파일 추가와 삭제, 업로드 제한 안내, 잠긴 항목 안내, 「추가 정보」 카드 제목)의 일본어 번역을 추가했습니다
- 가입 화면과 내 정보 수정의 「표시 이름」 선택과 미리보기(`member.display_name.*`), 「추가 정보 입력」 화면과 추가 정보 필요 안내 창(`member.required_info.*`), 게시판 글쓰기의 비회원 작성자 추가 정보 묶음 이름과 「이 게시판에서 보이는 이름」 안내(`board.guest_fields.group_label`, `board.author_display.*`), 주문서의 주문자, 배송 추가 정보 묶음 이름(`shop.checkout_fields.*`)의 일본어 번역을 추가했습니다

#### 템플릿 설정

- 템플릿 설정 메뉴 편집기(링크·하위 메뉴 추가, 끌기 안내, 보이는 대상, 하위로·상위로, 삭제 확인)와 목록 칸 문구를 일본어로 추가했습니다.
- 템플릿 설정 「헤더 메뉴」 칸과 자동 항목(홈·인기글·쇼핑·게시판 전체) 이름·안내를 일본어로 추가했습니다. 「바로가기 링크」 칸 문구는 이 칸으로 바뀌었습니다.
- 템플릿 설정 네 묶음(브랜딩·헤더·푸터·홈)의 섹션·칸 이름과 안내의 일본어 번역을 추가했습니다
- 템플릿 환경설정의 파비콘 칸 문구를 일본어로 추가했습니다.
- 템플릿 1.4.0 에 맞춰 버전을 올렸습니다.

#### 로그인·외부 인증·비밀번호 없는 회원

- 비밀번호 없는 회원(소셜 로그인으로만 가입)의 마이페이지 문구 일본어 번역을 추가했습니다 — 비밀번호 처음 설정 안내(`mypage.profile.change_password_first_time_notice`), 정보 수정 전 이메일 인증번호 확인(`mypage.profile.reauth_*`).
- 메일을 받을 수 없는 회원(대체 이메일)의 본인 확인·비밀번호 첫 설정 안내 일본어 번역을 추가했습니다(`mypage.profile.reauth_unavailable`·`mypage.profile.change_password_reauth_unavailable`).
- 비밀번호 없는 회원의 정보 수정 확인 칸 제목과 안내 일본어 번역을 추가했습니다(`mypage.profile.verify_identity_title`·`mypage.profile.verify_identity_message`).
- 외부 인증(회사 계정 로그인)과 회원가입 받기 설정 문구의 일본어 번역을 추가했습니다 — 로그인 화면의 이메일 먼저 입력·「{수단}(으)로 계속」·「다른 방법으로 로그인」(`auth.external.*`), 회원가입이 닫혔을 때의 안내(`auth.register.closed_notice`), 회사 계정이 관리하는 항목 안내(`mypage.profile.locked_by_company`), 외부 수단 본인 확인 화면으로 이동하지 못했을 때의 안내(`mypage.profile.reauth_external_failed`).
- 메일을 받을 수 없는 회원이 회사 계정 등 다른 수단으로 본인 확인을 이어 가는 버튼과 안내의 일본어 번역을 추가하고, 그 회원의 안내 문구를 고쳤습니다(`mypage.profile.reauth_continue`·`mypage.profile.reauth_code_sent_generic`·`mypage.profile.reauth_unavailable`).
- 로그인 화면의 회사 계정 이메일 판정 안내와 비상 계정 로그인(`?local=1`) 안내 일본어 번역을 추가했습니다(`auth.external.discovered_notice`·`auth.external.discovered_notice_company`·`auth.external.local_notice`).
- 메일을 받을 수 없지만 회사 계정 다시 로그인 등 다른 방법으로 본인 확인을 할 수 있는 회원의 비밀번호 변경 화면 안내 일본어 번역을 추가했습니다(`mypage.profile.change_password_reauth_other`).

#### 업로드·이미지·공통 화면 요소

- 본문 이미지 확대 보기 버튼 이름과 편집기 썸네일 규격 선택의 일본어 번역을 추가했습니다.
- 업로더의 이미지 압축 실패 안내와 업로드 실패로 저장을 멈췄다는 안내(`attachment.compression_failed`, `attachment.upload_failed_save_stopped`)의 일본어 번역을 추가했습니다.
- 공통 오류 화면(전용 오류 화면이 없는 400·422·429·502·504 등)의 제목·안내·새로고침·홈으로 단추 일본어 번역을 추가했습니다(`error.default.*`).

### Removed

- 가입 화면과 내 정보 수정이 회원 항목 계약으로 칸을 그리게 되면서 쓰지 않게 된 문구를 정리했습니다. 가입 화면의 이름, 닉네임, 휴대폰, 전화, 언어 칸 이름과 자리표시자(`auth.name` 등 9건), 내 정보의 결제 통화와 배송국가 제목, 안내, 수정 안내, 적용되지 않는 배송국가 안내(`mypage.currency_settings.*`, `mypage.shipping_country_settings.*` 7건), 게시판 알림 설정 칸 이름과 안내(`mypage.notification_settings.*` 9건), 기본 정보, 연락처, 주소, 서명, 자기소개 칸 이름과 자리표시자(`mypage.profile.*` 27건)입니다

## [1.2.4] - 2026-11-15

### Added

- 사용자 기본 템플릿 1.3.2 의 새 문구 일본어 번역을 추가했습니다 — 리뷰 모아보기 화면과 메뉴, 품절 제외, 상품 카드의 장바구니·찜 단추와 옵션 선택 창, 쿠폰 「모두 받기」, 하단 구매바와 바텀시트, 상품 상세의 분류 경로, 마이페이지 주문 목록의 「배송 조회」, 푸터의 사업자 정보 항목 이름, 주문서의 마일리지 최소 상품 합계 안내, 레이아웃 편집기의 새 컴포넌트 이름(가로 상품 줄·분류 칩 줄·하단 구매바·바텀시트).

### Changed

- 비밀번호 찾기 성공 안내(`auth.forgot_password.success`)를 사용자 기본 템플릿 1.3.2 의 새 문구에 맞췄습니다.

## [1.2.3] - 2026-11-10

### Added

- sirsoft-basic 1.3.1 의 레이아웃 편집기 데이터 소스 이름(`editor.data_source.content_media_target` 「本文メディアアップロード契約」 — 게시판 글쓰기의 본문 미디어 업로드 계약)의 일본어 번역을 추가했습니다.
- sirsoft-basic 1.3.1 의 검색칸 「최근 검색어」(펼침 목록 제목·빈 목록·항목 삭제·전체 삭제·자동 저장 켜기/끄기 안내, 게시판 검색칸 「검색어 지우기」 단추 `search.clear` 「検索語をクリア」)와 레이아웃 편집기 「최근 검색어 검색창」 컴포넌트·속성 이름의 일본어 번역을 추가했습니다.
- sirsoft-basic 1.3.1 의 「최근 검색어 검색창」 새 속성 「검색 결과 화면 경로」(検索結果画面のパス(アドレスに連動)) 일본어 번역을 추가했습니다.
- sirsoft-basic 1.3.1 의 사진 확대 창 화면 읽기 이름(`common.lightbox.*` — 창 이름 「画像の拡大表示」·닫기·이전·다음·확대·전체 화면·「{total}枚中{index}枚目」)의 일본어 번역을 추가했습니다.

## [1.2.2] - 2026-11-01

### Added

- sirsoft-basic 1.2.4 의 주문서·장바구니 세금 상세 「영세 금액」(ゼロ税率金額) 일본어 번역을 추가했습니다.
- sirsoft-basic 1.3.0 의 503 안내 화면 항목별 사유(미설치·무효·버전 미달 설치 → 요구) 일본어 번역을 추가했습니다.

### Changed

- 503 안내 화면의 제목·안내 일본어 문구를 「필요한 확장 기능의 조건이 맞지 않습니다」·「설치·활성화하거나 업데이트해 주세요」 뜻으로 바꿨습니다(종전 「활성화되지 않았습니다」).

## [1.2.1] - 2026-10-21

### Added

- 게시글 답변 화면의 원글 비밀번호 폼 문구(`board.secret_thread_password_hint` — 원글 비밀번호로 이 답변을 열 수 있다는 안내, `board.secret_thread_password_placeholder` — 입력칸 예시)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 폼만 한국어로 보입니다.
- 레이아웃 편집기의 「비밀글 열람 토큰 저장」 액션 이름과 입력 이름(`editor.action.save_secret_view_token.*`)의 일본어 번역을 추가했습니다.
- 입력칸이 화면 읽기 프로그램에서 이름 없이 읽히던 문제를 고치며 새로 쓰는 이름의 일본어 번역을 추가했습니다 — 정렬 기준(「並び順」)·검색 대상(「検索対象」)·페이지당 표시 개수(「1ページの表示件数」)·목록 줄 선택(「{이름}を選択」·「{N}行目を選択」)·줄과 열 이름 조합(「{N}行目」)·다국어 칸(「{칸 이름}（{언어}）」), 마이페이지 주문 내역 상태 필터(「注文ステータス」)·신고 처리 상태 필터(「処理状態」). 없으면 일본어 화면에서 이 칸들이 한국어로 읽힙니다.
- 홈 환영 카드 배지(`home.welcome_badge`, 「ようこそ」)의 일본어 번역을 추가했습니다. 종전에는 이 배지가 모든 언어에서 영어 「Welcome」 으로 나왔습니다.
- 상품 후기 사진 썸네일 단추 이름(`shop.product.review_image_open` 「レビュー画像 {n} を拡大表示」, `shop.product.review_image_open_more` 「レビュー画像 {n} を拡大表示（ほか {count} 枚）」)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 이 단추 이름이 한국어로 읽힙니다.

### Removed

- 어디에서도 열리지 않던 「중복 불가 쿠폰 적용 확인」 창의 번역 3건(`shop.checkout.exclusive_coupon_title`·`exclusive_coupon_message`, 레이아웃 편집기 창 이름 `user.modal_label.shop.exclusiveCouponConfirm`)을 정리했습니다.

## [1.2.0] - 2026-10-10

### Added

#### 공통 화면 요소
- 선택 상자 검색 결과 없음 문구(`common.no_results`, 「検索結果がありません」)의 일본어 번역을 추가했습니다.
- 휴대폰 폭 머리글의 장바구니 단추와 메뉴 드로어 닫기 단추에 붙은 새 이름(`nav.cart_with_count` — 「カート（商品 N 点）」, `nav.close_menu` — 「メニューを閉じる」)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 화면 읽기 프로그램이 이 두 단추를 한국어로 읽습니다.
- 머리글 테마 전환 단추와 알림 삭제 단추에 붙은 새 이름(`common.theme_select` — 「画面テーマ」, `common.delete_notification` — 「通知を削除」)의 일본어 번역을 추가했습니다. 없으면 일본어 화면에서 화면 읽기 프로그램이 이 두 단추를 한국어로 읽습니다.
- 파일 업로더의 0바이트 파일 안내(`attachment.empty_file`), 회원가입 필수 동의 체크박스 이름(`auth.agree_terms_label`·`agree_privacy_label`), 프로필 사진 미리보기 대체 글(`mypage.profile.avatar_preview`)의 일본어를 추가했습니다.
- 마이페이지 문의 목록 펼침 단추 이름(`common.expand`·`common.collapse`)과 프로필 사진 업로더의 형식 거부·삭제 실패 안내(`attachment.invalid_file_type`·`attachment.delete_failed`)의 일본어를 추가했습니다.
- 수량 칸·+/- 버튼, 모바일 메뉴 닫기 버튼, 페이지 전환·로딩 표시의 읽기 이름(`common.quantity`·`common.quantity_decrease`·`common.quantity_increase`·`common.close_menu`·`common.page_transitioning`·`common.page_loading`)의 일본어 번역을 추가했습니다.
- 장바구니 상품 줄 삭제 버튼의 읽기 이름(`shop.cart.delete_item` — 「상품 삭제」)의 일본어 번역을 추가했습니다.
- 리뷰 별점 단추 이름과 파일 고르개(파일 선택) 문구의 일본어 번역을 추가했습니다.
- 알림 읽음·삭제 권한 없음 안내의 일본어 번역을 추가했습니다.

#### 로그인·회원
- 본인인증 메일 링크를 연 화면(본인 확인 결과 안내)의 일본어 문구를 추가했습니다.
- 로그인 비밀번호 변경 단계·비밀번호 규칙 안내·마이페이지 비밀번호 상태 문구(`auth.password_change.*`·`auth.password_rules.*`·`mypage.profile.password_status.*`)를 일본어로 번역했습니다.
- 휴면이 풀린 로그인에 뜨는 안내 문구를 일본어로 번역했습니다(`auth.dormancy_restored`). 없으면 일본어 로케일의 회원이 자기 계정이 잠겼다 풀린 사실을 한국어 안내로만 보게 됩니다.
- 회원 로그인의 인증 앱(OTP) 단계 문구를 일본어로 번역했습니다 — 앱 코드 입력 안내·라벨·입력 예시·백업 코드 안내(`two_factor.*`) 입니다. 없으면 일본어 로케일의 로그인 화면에 한국어가 섞여 보입니다.
- 내 정보 수정의 **언어 선택**에 일본어 항목 라벨을 추가했습니다(`日本語 (Japan)`) — 종전에는 선택지로 제시되면서도 내부 이름이 그대로 보였습니다.

#### 게시판·스크랩·반응
- 권한이 없어 내용이 가려진 비밀 댓글 자리에 뜨는 안내 문구(`board.comment.secret_comment` — 「비밀 댓글입니다.」)의 일본어 번역을 추가했습니다. 없으면 일본어 로케일에서 이 안내만 한국어로 보입니다.
- 게시글 스크랩(북마크) 기능의 일본어 번역을 추가했습니다. 게시글 상세의 스크랩 버튼, 마이페이지 스크랩 탭·목록·빈 목록 안내, 스크랩 해제 확인 모달 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
  - 스크랩 목록이 표 형태로 개편되면서 추가된 컬럼 제목(게시판·제목·작성자·댓글·스크랩일·관리)과 게시글 제목 검색 입력란 안내 문구(`mypage.scrap.search_placeholder`)도 함께 번역했습니다.
  - 원글이 삭제된 스크랩은 "삭제됨" 표시로 구분되며, 목록 상단에는 원글이 삭제돼도 스크랩 기록이 남아있다는 안내가 표시됩니다.
  - 일괄 해제 버튼(`mypage.scrap.bulk_delete`)은 확인 창·토스트와 같은 「選択解除」로 적었습니다.
- 마이페이지 스크랩 화면이 표 형태로 개편되면서 늘어난 문구와, 게시글 검색 대상(제목·내용·제목+내용) 라벨의 일본어 번역을 추가했습니다. 스크랩 일괄 해제 확인 모달 이름도 함께 번역했습니다.
- 마이페이지 「내 반응」·「내 신고」 화면의 일본어 번역을 추가했습니다.
  - 서브탭 이름, 목록 컬럼(게시판·대상·반응·일시·관리), 반응 유형과 대상 구분 필터, 단건·선택 해제 확인 모달
  - 신고 상태 배지(접수·검토·처리·반려)와 대기 중 신고 취소 확인 문구, 원글이 지워졌거나 게시판에서 반응을 끈 행에 붙는 배지 문구
  - 게시글·댓글 반응 버튼의 안내 문구(로그인 필요·처리 실패·본인 글·본인 댓글)도 함께 번역했습니다.
- 「내 신고」의 찾을 곳 선택에 붙는 「신고 사유」 라벨을 일본어(`通報理由`)로 추가했습니다. 같은 화면의 다른 찾을 곳(제목+내용·제목·내용)과 나란히 표시됩니다.

#### 쇼핑·주문
- 주문완료 화면에서 같은 이름의 배송지가 이미 있어 저장하지 않았다는 안내(`shop.order_complete.address_name_exists`)의 일본어 번역을 추가했습니다.
- 내 정보·내 정보 수정의 배송국가 칸에 저장한 나라가 지금 배송할 수 없어 적용되지 않는다는 안내(`mypage.shipping_country_settings.saved_not_applied` — 「保存された配送国 {{saved}} は現在配送できない国のため適用されません。現在適用中の配送国: {{applied}}」)의 일본어 번역을 추가했습니다.
- 주문서 결제 금액 상자의 마일리지 차감 전 금액 행 라벨(`shop.checkout.amount_before_points` — 「マイレージ差引前の金額」)의 일본어 번역을 추가했습니다.
- 구매할 수 있는 옵션이 없는 상품 안내(`product.no_purchasable_option`)의 일본어 번역을 추가했습니다.
- 주문 상세의 배송지 변경에서 저장된 배송지를 고르지 않았을 때의 안내(`mypage.order_detail.select_saved_address_required`)와, 주문서에 선택할 결제 방법이 없을 때의 안내(`shop.checkout.no_payment_methods`) 일본어 번역을 추가했습니다.
- 주문서에서 고른 배송지를 그 자리에서 고쳤을 때 뜨는 「저장된 배송지 갱신」 체크박스 문구의 일본어 번역을 추가했습니다.

#### 취소·반품·교환
- 해외 주문의 교환 신청 화면 재발송지 [변경] 폼에 새로 생긴 도시·주 칸 라벨(`claim.apply.city`·`claim.apply.state` — 「都市」「州/道」)의 일본어 번역을 추가했습니다. 체크아웃 해외 주소 칸과 같은 표현입니다.
- 사용 마일리지를 차감하지 않은 주문의 반품·취소 신청 화면 반환액 표기(`claim.apply.comparison.refund_points_not_deducted` — 「0円（差し引かれていないマイレージ）」)의 일본어 번역을 추가했습니다.
- 취소·환불 신청 화면에서 즉시 처리되는 분기의 배지와 안내 문구를 새 규칙에 맞춰 일본어도 갱신했습니다 — 접수와 동시에 환불이 진행되지만 계좌로 송금해야 하는 환불은 판매자 확인 뒤에 보낸다는 사실이 함께 드러납니다.
- 클레임 신청서와 신청서 상세의 "주문금액 비교" 표 일본어 번역을 추가했습니다.
  - 유형별 전/후 열 이름(취소·환불·반품·교환), 정가·판매가·쿠폰·배송비·포인트·과세·부가세·실결제·적립 행
  - 교환 옵션 치환 행과 접수 시점 비교표가 없는 구형 신청서 안내
  - 최종 환불 예정액 네 줄과 복원 쿠폰 안내, 환불 우선순위(PG 우선·마일리지 우선) 선택지
- 신청서 상세의 "진행 단계" 카드 제목과 레이아웃 편집기의 그 카드 이름 일본어 번역을 추가했습니다.
- 비회원 취소·반품·교환 화면 문구 일본어 번역 추가 — 비회원 신청서 상세와 신청·수정 화면의 제목과 설명, 주문 상세로 돌아가는 링크, 주문 상세 아래 "이 주문의 취소·반품·교환" 목록 제목, 추가결제를 마치고 돌아온 뒤 주문을 다시 조회하라는 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 교환·반품·취소·환불 신청서 화면 문구 일본어 번역 추가 — 신청 상품 선택, 재발송지, 신청 사유와 첨부, 신청 요약(금액·청구 방식·결제 수단), 교환상품 변경 창의 안내와 오류 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 주문 상세 화면의 신청 버튼과 클레임 추가결제 합계 표기, 신청 가능 상품 안내 문구 일본어 번역 추가.
- 반품·취소·환불 신청서의 유형별 문구 일본어 번역 추가.
  - 즉시 취소와 환불 신청이 갈리는 안내와 배지, 반품 요약의 환불 예정액·회수 배송비 차감·최종 환불액 세 줄
  - 환불 계좌 입력란, 신청 취하 확인 창, 추가결제 결과(성공·실패·취소) 안내와 실패 코드 표기
- 마이페이지 화면 편집기의 환불 계좌·신청 취하 창 라벨 일본어 번역 추가.
- 취소·반품·교환 신청 내역 화면 문구 일본어 번역 추가.
  - 마이페이지 탭과 유형별 목록(신청일·주문번호·상품·사유·송장·금액·빈 목록 안내)
  - 신청서 상세(신청 상품과 교환 대상, 회수·재발송 배송 정보, 원 주문과의 대비표, 추가결제와 환불 정보, 사유·귀책·첨부 사진)
  - 신청서 수정 화면(수정 범위 안내, 청구 차액 안내, 환불 계좌 안내, 저장 결과)
- 신청 내역 상세의 미수납 추가결제 결제 버튼과 결제 수단·진행·성공·실패 안내 문구 일본어 번역 추가.
- 마이페이지 화면 편집기의 신청 내역 목록·상세 데이터 소스와 상세 화면 영역 라벨 일본어 번역 추가.
- 구매자 클레임 화면의 **상품별 운송장·선교환 반송 안내·판매자 접수 안내**의 일본어 번역을 추가했습니다.
- 환불 신청서에서 **환불받을 계좌를 채우라고 안내하는 문구**의 일본어 번역을 추가했습니다
  (`claim.apply.refund_account_required_to_submit`). 계좌로 환불되는 주문에서 세 칸이 비면
  [환불 신청하기]가 잠기는데, 종전에는 그 이유를 알리는 자리가 일본어 로케일에 없었습니다.
- 사진 첨부 일부 실패를 **몇 장 중 몇 장**으로 알리는 문구(`claim.image.upload_partial_failed`)와,
  교환 옵션에서 **지금 교환받을 수 없는 조합**을 골랐을 때의 안내(`claim.change_product.unavailable`)의
  일본어 번역을 추가했습니다.
- 승인된 신청서의 수정 주소로 들어왔을 때의 안내(`claim.edit.not_editable`) 일본어 번역을 추가했습니다.
- 사진 첨부의 용량·형식 거절 안내(`attachment.file_too_large` · `attachment.file_type_not_allowed` ·
  `attachment.upload_failed` · `attachment.upload_response_invalid`)와 주문 목록 추가옵션 요약 「他N件」
  (`mypage.orders.additional_options_more`)의 일본어 번역을 추가했습니다. 종전에는 일본어 화면에도 한국어 문구가 떴습니다.
- 환불 계좌 칸이 가린 등록 계좌로 채워졌을 때의 안내(`claim.apply.refund_account_masked_hint`) 일본어 번역을 추가했습니다.
- 회원 주문·클레임 상세의 「마일리지로 환불」 금액과 유효기간 안내 문구(「マイレージで返金」·「マイレージで付与」)를 추가했습니다.
- 회원 클레임 상세의 「교환 차액 환급」 줄 문구를 추가했습니다.
- 회원·비회원 신청서 상세의 「환불 진행」 칸 문구(`claim.detail.linked_title`·`linked_source`·`linked_empty`)를 추가했습니다.
- 7.1.0 권한 정비에 맞춘 안내 문구의 일본어 번역을 추가했습니다 — 신청 권한이 없거나 주문 취소 권한이 없을 때 취소·반품·교환 신청 화면의 안내(`claim.apply.no_request_permission`·`no_cancel_permission`)와 주문 권한이 없을 때의 주문 거절 안내(`shop.order_permission_denied`)입니다. 없으면 일본어 화면에서 이 안내가 한국어로 보입니다.

#### 홈·레이아웃 편집기
- 레이아웃 편집기 「화면 상태」 고르개의 게시판 상태 이름 2건(「답글 펼침」·「검증 실패」, `editor.state.*`)을 일본어로 번역했습니다.
- 홈 화면 맨 아래 **방문자 카운터**(제목·오늘·어제·최대·전체)의 일본어 번역을 추가했습니다.
  레이아웃 편집기 팔레트와 속성 컨트롤 라벨도 함께 번역해, 일본어 로케일에서 카운터를 그대로
  배치하고 값을 이어 붙일 수 있습니다.
- 레이아웃 편집기 「화면 상태」 고르개의 새 항목 이름 4건을 일본어로 번역했습니다 — 「창 내용 채움」·「화면 상태 채움」·「2단계 인증 입력」·「댓글 수정 중」(`editor.state.*`) 입니다. 없으면 일본어 로케일의 편집기 상태 목록에 한국어가 섞여 보입니다.

### Changed

- 비밀번호 입력의 「n종류 이상 조합」 안내를 영문·숫자·기호 세 종류 기준 문구로 바꿨습니다(`auth.password_input.rules.minTypes`).
- 언어팩을 전량 재생성하면서 기존 일본어 문구 669건이 최신 번역으로 바뀌었습니다 — 「会社概要」→「企業情報」, 「秘密の投稿です」→「非公開投稿」 처럼 뜻은 같고 표현이 달라진 것이 대부분입니다. ko 원본에서 이미 지워진 고아 키 3건(`mypage.scrap.notice`·`notice_sub`·`scrapped_at`)을 이 팩에서도 걷어내려면 전량 재생성이 필요했습니다.
- 로그인 화면의 무기한 잠김 안내(`locked_permanent`)가 비밀번호 재설정으로도 풀 수 있음을 알리도록 고쳤습니다.
- 사용 마일리지 반환 문구를 「使用マイレージ返還」으로 바꿨습니다.

### Removed

- 호스트 템플릿에서 지운 `mypage.profile.password_min_length` 번역을 함께 지웠습니다.
- 쓰이지 않던 레거시 반응 컴포넌트(`PostReactions`)가 템플릿에서 빠지면서, 그 컴포넌트만 쓰던 일본어 문구도 함께 걷어냈습니다. 실제 반응 기능의 문구는 게시판 모듈 언어팩이 제공하므로 화면에 보이는 것은 달라지지 않습니다.
  - 반응 이름 5종(`board.reaction.{like,laugh,agree,thanks,wow}`)
  - 편집기 속성·컴포넌트 라벨(`editor.control.pr_*`·`editor.component.post_reactions`·`editor.data_prop.reactions`), 팔레트 항목(`layout_editor.palette.post_reactions`)
- 신청서 상세 배송 카드의 「송장」 라벨(`claim.detail.tracking`) 번역을 지웠습니다. 배송 카드가 운송장별 묶음으로 바뀌어 쓰이지 않습니다.

### Fixed

- 구매확정 창의 경고 문구가 **사실과 반대**였던 것을 고쳤습니다 — 종전에는 「購入確定後はキャンセル・交換・返金ができません」이라 교환·반품까지 막힌다고 읽혔지만, 구매확정 후에도 **교환·반품은 그대로 신청할 수 있습니다**.
  - 일본어 사용자가 정당한 교환·반품을 단념하던 문제입니다. 한국어·영어는 앞서 고쳤고 이번에 일본어가 뒤따랐습니다.
- 주문 이력의 **구매확정일시·배송완료일시** 라벨이 일본어 화면에서 내부 이름으로 보이던 것을 고쳤습니다(`購入確定日時` · `配送完了日時`) — 일본어 사용자에게는 `mypage.order_detail.confirmed_at` 같은 글자가 날짜 옆에 그대로 떴습니다.
- 쿠폰 다운로드 창의 금액 단위가 원화인데 **엔화(円)로 표시되던 것**을 「ウォン」으로 바로잡았습니다.
- 게시판 목록 검색칸 안내(`board.search_placeholder`)가 「タイトル、内容、作成者で検索...」라 기본 찾을 곳(제목+내용)에서 작성자를 찾는 것처럼 읽히던 것을 원본 문구와 함께 「検索キーワードを入力してください」로 바꿨습니다.

## [1.1.3] - 2026-09-09

### Added

- 로그인 화면의 2단계 인증(인증번호 입력·다시 받기·처음부터·유효 시각)과 계정 잠금 해제 시각 안내의 일본어 번역을 추가했습니다.

## [1.1.2] - 2026-08-24

### Fixed

- 첫 화면 소개 문구의 제품명이 한국어로 표시되던 문제를 수정했습니다.

## [1.1.1] - 2026-08-19

### Added

- 통합검색 실패 안내 문구(`search.failed.title`, `search.failed.suggestion`) 일본어 번역 추가 — 검색 중 오류가 발생했을 때 "검색 결과 없음" 과 구분되는 오류 안내가 일본어 로케일에서 자연스럽게 표시됩니다. (#103 @Tuwasduliebst 님께서 제보해주셨습니다.)

## [1.1.0] - 2026-08-10

### Added

- 회원가입 화면의 휴대폰번호·전화번호 입력란 라벨·안내 문구(`auth.mobile`, `auth.phone`) 일본어 번역 추가 — 회원가입 시 연락처 입력란이 일본어 로케일에서 자연스럽게 표시됩니다.
- 모달 닫기 버튼의 안내 라벨(`common.close_modal`) 일본어 번역 추가 — 화면 낭독기 사용자에게 버튼 용도가 일본어로 안내됩니다.
- 검색 결과 건수 표기와 검색어 구체화 안내(`search.result_count_suffix_at_least`, `search.refine_query_hint`) 일본어 번역 추가 — 총 건수를 상한까지만 센 경우의 "N건 이상" 표기가 일본어 로케일에서 자연스럽게 표시됩니다.
- 편집기 화면 문구(`editor.*`) 일본어 번역 보강.
- 주문서의 환불 계좌 입력란 문구(`shop.checkout.refund_bank_*` — 안내 제목, 은행 선택, 계좌번호·예금주 입력 안내, 부분 입력 주의) 일본어 번역 추가 — 무통장입금·가상계좌로 주문할 때 환불받을 계좌를 남기는 영역이 일본어 로케일에서 자연스럽게 표시됩니다.

### Changed

- 화면 편집기 상품 상세의 상태 미리보기 라벨(`editor.state.out_of_stock`, `editor.state.sold_out`)을 서로 구분되도록 정정했습니다. 두 상태 모두 "品切れ" 로 표시되어 목록에서 어느 쪽인지 구별할 수 없었습니다.

## [1.0.1] - 2026-07-08

### Added

- 미발행 페이지 관리자 미리보기 안내 배너(`user.page.preview_banner`) 일본어 번역 추가 — 관리자가 발행 전 페이지를 사용자 화면에서 미리 볼 때의 안내 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 첨부 개수 초과 안내 문구(`attachment.upload_limit_exceeded`) 일본어 번역 추가 — 게시글 첨부를 허용 개수보다 많이 선택했을 때의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 게시판·상품 사용자 화면의 관리자 이동 링크 라벨(`admin_links.posts`·`admin_links.manage`·상품 `admin_edit`) 일본어 번역 추가 — 관리자가 사용자 화면에서 관리자 게시글 목록·게시판 관리·상품 편집으로 이동하는 링크가 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0] - 2026-07-01

### Added

- 비회원 주문 완료 화면의 주문 확인 메일 발송 안내(`shop.order_complete.guest_email_sent`) 일본어 번역 추가 — 비회원으로 주문 시 입력한 이메일로 주문 확인 안내를 보냈다는 문구가 일본어 로케일에서 자연스럽게 표시됩니다.
- 마이페이지 주문내역의 '일부취소' 보조 배지 일본어 번역 추가 (`orders.partial_cancelled_badge`) — 일부 상품만 취소된 주문에 표시되는 보조 배지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 데이터 소스 라벨에 "리뷰 정책 설정"(`editor.data_source.reviewSettings`) 일본어 번역 추가 — 리뷰 작성 화면의 리뷰 정책 데이터 소스 표시 명칭이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 "비회원 주문 토큰 저장" 동작 라벨(`editor.action.save_guest_order_token.*`) 일본어 번역 추가 — 동작 추가 목록의 비회원 주문 토큰 저장 동작과 토큰·주문번호·만료시각 입력 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 상품 상세 옵션 품절 표시 접미 문구(`shop.product.sold_out_suffix`) 일본어 번역 추가 — 재고 없는 옵션의 "(품절)" 표시가 일본어 로케일에서 자연스럽게 표시됩니다.
- 상품 상세 품절 옵션 선택 안내 문구(`shop.product.sold_out_option`) 일본어 번역 추가 — 품절된 옵션 선택 시 안내 메시지가 일본어 로케일에서 자연스럽게 표시됩니다.
- 주문서 상품 쿠폰의 중복 적용 비활성 라벨(`checkout.coupon_already_used`)과 쿠폰 적용 불가 안내 토스트(`checkout.coupon_not_applied`) 일본어 번역 추가 — 1인 사용 제한 쿠폰을 다른 상품에 이미 적용했거나 적용 조건을 충족하지 못한 경우의 안내가 일본어 로케일에서 자연스럽게 표시됩니다.
- 추가옵션 직접입력 안내 일본어 번역 추가 — 추가옵션 직접입력 라벨·안내문구(`shop.additional_option_custom_text_label`, `..._placeholder`, `..._required`)와 추가옵션 선택·금액·필수 안내(`shop.additional_option_placeholder`, `additional_options_amount`, `additional_option_required`)가 일본어 로케일에서 자연스럽게 표시됩니다. 상품 상세·장바구니 옵션변경에서 각인 문구 등을 직접 입력할 때의 라벨과 안내가 일본어로 노출됩니다.
- 배송국 설정·배송 가능 여부 안내 일본어 번역 추가 — 회원가입·마이페이지의 기본 배송국 설정 라벨·안내(`register_shipping_country.*`, `mypage.shipping_country_settings.*`)와 장바구니·주문서의 배송 가능 여부 안내(`shop.shippability.*`, `shop.shipping_country`)가 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 헤더·테마·알림 컴포넌트 속성 컨트롤 라벨 일본어 번역 추가 (`editor.control.{hdr_*,tt_*,nc_*}` + `editor.component.header`) — 헤더(사이트명·로고·게시판 표시 수 등)·테마 토글·알림 센터 컴포넌트의 속성 편집 컨트롤과 컴포넌트명이 일본어 로케일에서 자연스럽게 표시됩니다.
- 마이페이지 주문 상세의 결제 통화 청구 안내(`order_detail.charged_in_payment_currency`) 일본어 번역 추가 — 기본 통화와 다른 통화로 결제한 주문의 청구 통화·금액이 일본어 로케일에서 표시됩니다.

## [1.0.0-beta.2] - 2026-05-21

### Added

- 레이아웃 편집기 트리의 모달 화면명 일본어 번역 추가 (`modal_label.*` — 이용약관·개인정보처리방침·주문 취소·장바구니 삭제 확인 등) — 위지윅 편집기 트리의 모달 노드가 영문 식별자 대신 일본어 화면명으로 표시됩니다.
- 레이아웃 편집기 페이지 상태 라벨 일본어 번역 추가 (`editor.state.{address_modal_list,address_modal_form,order_show_default,order_change_address_manual,user_base_default,mobile_menu_open,gdpr_cookie_banner_visible,identity_challenge_inicis}`) — 배송지 모달·주문 상세 배송지 변경·모바일 메뉴 펼침·쿠키 배너·본인인증 모달 등 화면 상태 미리보기 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 데이터 소스·편집기 라벨 일본어 번역 동기화 (`editor.data_source.*` 등 신규/누락 키) — 속성 패널의 데이터 소스 표시 명칭 등 편집기 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 배열 항목 편집기 라벨 일본어 번역 추가 (`editor.array_item.*`·`editor.array_field.*`·탭/라벨/아이콘/배지/비활성 항목 라벨 등) — 탭 네비게이션 등 배열 prop 의 항목 단위 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 쇼핑몰 재주문 화면의 신규 텍스트 일본어 번역 추가
- 비회원 주문 흐름(주문 방식 선택, 비회원 주문서, 주문 조회/상세, 30분 자동 인증 안내) 신규 텍스트 일본어 번역 추가
- 로그인 화면 비회원 주문 진입 및 마이페이지 배송지 변경 관련 신규 텍스트 일본어 번역 추가
- 사용자 페이지(홈·로그인·게시판·쇼핑·검색·에러)의 페이지 제목 일본어 번역 추가
- 레이아웃 편집기 소셜 로그인 버튼 제공자 정의 편집 라벨 일본어 번역 추가 (`editor.array_item.provider`·`editor.array_field.provider`·`editor.provider.{naver,kakao}`) — 로그인 화면의 소셜 로그인 제공자 목록 편집 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 표(Table) 컴포넌트 라벨 일본어 번역 추가 (`editor.component.table`)
- 레이아웃 편집기 표 셀 배경색·내부 여백 카탈로그 및 표 셀(Td/Th) 컴포넌트 라벨 일본어 번역 추가 (`editor.cell_fill.*`·`editor.cell_padding.*`·`editor.component.{td,th}`) — 셀 배경색 프리셋 색·내부 여백 단계 라벨과 표 셀 컴포넌트명이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 정렬 박스 on/off 라벨 일본어 번역 추가 (`editor.control.flex_enable.{on,off}`) — 디바이스별 정렬 박스 적용/해제 2상태 선택 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 색 컨트롤 프리셋 색 라벨 일본어 번역 추가 (`editor.control.color_preset.*`) — 글자색·배경색 컨트롤의 프리셋 색(회색 단계·흰색·파랑·빨강·초록) 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 신규 스타일 컨트롤 라벨 일본어 번역 추가 (`editor.control.{box_shadow,border_style,border_color,border_radius,opacity,overflow,font_bold,font_italic,text_underline,whitespace,toggle}.*` + `text_align.justify` + `color_preset.gray_300`) — 그림자·테두리·모서리 둥글기·투명도·스크롤·굵게/기울임/밑줄·줄바꿈·양쪽 정렬 컨트롤 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 페이지 상태 토글 라벨 일본어 번역 추가 (`editor.state.*`) — 캔버스 툴바의 페이지 상태(로그인/검증 실패·찜·배송지·재주문·상품 리뷰/문의 탭·게시판 활동 서브탭·검색 결과 탭·금액/세금 상세 펼침 등) 미리보기 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.
- 레이아웃 편집기 속성 탭 컨트롤 라벨 일본어 번역 추가 (`editor.control.{icon_name,img_src,img_alt,link_href,link_target,input_type,input_placeholder,input_name,input_required,input_disabled,field_label,field_error,field_helper,html_for,textarea_rows,elem_id,select_placeholder,select_options,component_size,button_variant,component_disabled}.*`) — 아이콘·이미지·링크·입력 필드·선택지 등 비-스타일 속성 편집 컨트롤 라벨이 일본어 로케일에서 자연스럽게 표시됩니다.

## [1.0.0-beta.1] - 2026-05-11

### Added

- 기본 사용자 템플릿(sirsoft-basic)의 일본어 번들 언어팩 초기 제공

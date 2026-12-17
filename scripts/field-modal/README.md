# 항목 추가·수정 창 생성기

회원 항목, 게시판 글 추가 항목, 비회원 작성자 항목, 주문서 항목의 추가·수정 창은 같은 창입니다. 화면이 서로 다른 확장에 있고 레이아웃 조각은 자기 확장 안에서만 불러올 수 있어, 원본 하나에서 나머지 셋을 만듭니다.

| 무엇 | 어디 |
| --- | --- |
| 원본 | `templates/_bundled/sirsoft-admin_basic/layouts/partials/admin_settings/_modal_member_field_form.g7.html` |
| 만들어지는 창 | `sync-field-modals.mjs` 의 `TARGETS` |
| 한 창에만 있는 부분 | `targets/{이름}/` — `head.html`(설명과 제목), `options.html`(공통 옵션 칸), `request.html`(저장 요청), `success.html`(저장 뒤 처리, 선택) |

공통 부분은 원본을, 한 창에만 있는 부분은 `targets/` 를 고친 뒤 다시 만듭니다. 만들어진 파일을 직접 고치지 않습니다.

```bash
node scripts/field-modal/sync-field-modals.mjs --write
node scripts/extension-css/convert-layout-classes.mjs modules/_bundled/sirsoft-board
node scripts/extension-css/convert-layout-classes.mjs modules/_bundled/sirsoft-ecommerce
php artisan layout:decompile <바뀐 .g7.html> --sync
node scripts/field-modal/sync-field-modals.mjs --check
```

원본에 문구 키를 더하면 세 창의 문구 파일(게시판 `post_fields.form`, 이커머스 `checkout_fields.form`)에도 같은 키를 더해야 합니다.

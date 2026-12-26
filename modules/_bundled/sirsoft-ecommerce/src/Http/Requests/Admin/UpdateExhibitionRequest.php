<?php

namespace Modules\Sirsoft\Ecommerce\Http\Requests\Admin;

/**
 * 기획전 수정 요청 — 등록과 같은 본문·규칙이고, 주소 식별자 중복 검사에서 자신을 빼고, 기존 구역의 종류 변경을 막는다.
 */
class UpdateExhibitionRequest extends StoreExhibitionRequest {}

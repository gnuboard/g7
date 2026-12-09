{{-- 확장 head 슬롯 — core.shell.filter_head_tags 필터가 돌려준 meta·link 만(ShellHeadTags 허용 규칙으로 걸러 이스케이프).
     인라인 script·style 은 내지 않는다(엄격 CSP, 공개 #158·공개 #163). 셸 head 는 최초 응답 기준이다(SPA 이동 뒤 갱신 안 됨). --}}
{!! \App\Support\ShellHeadTags::render($shellHeadTags ?? [], '        ') !!}

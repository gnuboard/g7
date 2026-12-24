# 그누보드7 게시판 모듈 개발자 문서

> modules/_bundled/sirsoft-board · 모듈

<!-- @generated:stats START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
**훅 수**: 199 · **구독 훅 수**: 156 · **라우트 수**: 149 · **모델 수**: 19 · **테이블 수**: 20 · **마이그레이션 수**: 72 · **레이아웃 수**: 83 · **핸들러 수**: 2
<!-- @generated:stats END -->

## 문서 목차

<!-- @generated:doc-toc START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
| 문서 | 내용 |
|---|---|
| [architecture.md](architecture.md) | 설계 의도·계층 지도·디렉토리 맵 |
| [extension-points.md](extension-points.md) | 발행/구독 훅·미들웨어·채널·스케줄 |
| [data-model.md](data-model.md) | 모델·소유 테이블·마이그레이션·Enum |
| [settings.md](settings.md) | 설정 스키마·권한·메뉴·라우트·의존 관계 |
| [frontend.md](frontend.md) | 레이아웃·액션 핸들러·전역 진입점·에셋 |
| [editor-spec.md](editor-spec.md) | 레이아웃 편집기에 선언한 팔레트·컨트롤·샘플 데이터 |
| [api/](api/README.md) | API 레퍼런스 |
| [../AGENTS.md](../AGENTS.md) | 에이전트·확장개발자 진입점 |
| [../README.md](../README.md) | 사람(도입검토자·운영자) 진입점 |
<!-- @generated:doc-toc END -->

### 기능 문서

| 문서 | 내용 |
|---|---|
| [board-groups.md](board-groups.md) | 게시판 그룹(1.3.4) — 운영자 안내·접근 판정 규칙·권한·알려진 한계 |
| [permissions.md](permissions.md) | 게시판 권한 21개(1.3.4) — 목록 보기·글 읽기 판정표·답변 작성자 예외·HTML 사용·업그레이드·글 포함 복사·알려진 한계 |
| [sample-data.md](sample-data.md) | `--sample` 샘플 데이터 구성·데이터 규칙·재실행 시 정리 범위 |

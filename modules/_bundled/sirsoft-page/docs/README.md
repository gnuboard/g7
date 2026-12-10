# 그누보드7 페이지 모듈 개발자 문서

> modules/_bundled/sirsoft-page · 모듈

<!-- @generated:stats START — ext:docgen 이 갱신. 이 블록 안은 직접 수정하지 않는다 -->
**훅 수**: 38 · **구독 훅 수**: 32 · **라우트 수**: 31 · **모델 수**: 4 · **테이블 수**: 4 · **마이그레이션 수**: 9 · **레이아웃 수**: 4 · **핸들러 수**: 1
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

### 방침 — 운영자가 지정한 자리에 페이지를 내보낸다 (1.4.0)

1.3.x 까지 이 모듈은 다른 화면에 무엇도 주입하지 않았습니다. 1.4.0 부터는 **운영자가 「페이지 › 화면 노출」에서 고른 자리에만**
조각을 붙여 페이지 본문을 내보냅니다(내장 자리 `home_content_top`·`home_content_bottom`, 다른 확장이 필터로 더한 자리).
공개 API 도 둘로 갈립니다 — 페이지를 두루 훑는 목록 API 는 여전히 두지 않고, 운영자가 골라 올린 항목만 돌려주는 노출 전용 API
(`GET placements`)만 둡니다. 계약과 금지 패턴은 [extension-points.md](extension-points.md) 「다른 확장이 자리를 더할 때」와
[../AGENTS.md](../AGENTS.md).

### 기능 문서

| 문서 | 내용 |
|---|---|
| [sample-data.md](sample-data.md) | 기본 페이지·`--sample` 시연 페이지·활동 로그 샘플과 재실행 시 정리 범위 |

<?php

namespace App\Services\TemplateCompat;

/**
 * 호환성 점검 대상 — 템플릿 하나와 지금 켜진 확장을 점검 규칙이 읽는 모양으로 담습니다.
 *
 * 설치된 템플릿은 {@see TemplateCompatSubjectFactory} 가 만들고, 배포 원본처럼 설치되지 않은 파일은 호출자가 직접 만들어 같은 규칙으로
 * 잰다. 레이아웃은 본문이 커서(관리자 템플릿 합계 10MB 이상) 배열이 아니라 흘려 읽는 함수로 받는다.
 */
final class TemplateCompatSubject
{
    /**
     * @param  string  $identifier  템플릿 식별자
     * @param  string  $type  템플릿 종류 (`user`|`admin`)
     * @param  array<string, mixed>  $manifest  template.json 내용
     * @param  string  $root  템플릿 디렉토리 절대 경로
     * @param  \Closure(callable(string, array<string, mixed>, bool): void): void  $eachLayout  레이아웃을 (이름, 본문, 템플릿 소유 여부) 로 하나씩 넘기는 함수
     * @param  array<int, array{owner: string, name: string, key: string, data: array<string, mixed>}>  $fragments  켜진 확장의 조각 정의
     * @param  array<int, array{target: string, key: string, constrained: bool}>  $overrides  이 템플릿이 대신 그리는 확장 조각
     * @param  array<int, array<string, mixed>>  $routes  이 템플릿에 실리는 라우트
     * @param  array<string, string>  $activeExtensions  켜진 모듈·플러그인 식별자 → 표시 이름
     * @param  \Closure(): array<string, mixed>  $language  사이트 기본 언어의 병합 다국어 묶음을 돌려주는 함수
     */
    public function __construct(
        public readonly string $identifier,
        public readonly string $type,
        public readonly array $manifest,
        public readonly string $root,
        public readonly \Closure $eachLayout,
        public readonly array $fragments = [],
        public readonly array $overrides = [],
        public readonly array $routes = [],
        public readonly array $activeExtensions = [],
        public readonly ?\Closure $language = null,
    ) {}
}

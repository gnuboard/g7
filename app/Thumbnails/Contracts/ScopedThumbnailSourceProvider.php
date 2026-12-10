<?php

namespace App\Thumbnails\Contracts;

/**
 * 원본 안을 더 잘게 나눌 수 있는 썸네일 원본 제공자 (선택 계약).
 *
 * 관리자 「원천별 비우기」는 원천(제공자) 하나를 통째로 지우거나, 이 계약을 구현한 원천이면 그 안의 범위 하나
 * (예: 게시판 첨부의 게시판 하나)만 지운다. 범위는 파생본 경로에 담긴 정보로만 판정한다 — 썸네일에는 DB 메타가
 * 없고 경로가 곧 원천이다. 경로로 가를 수 없는 원천(코어 첨부 `Y/m/d`)은 이 계약을 구현하지 않는다.
 */
interface ScopedThumbnailSourceProvider extends ThumbnailSourceProvider
{
    /**
     * 고를 수 있는 범위 목록을 돌려줍니다 — 관리자 화면의 범위 선택칸(검색)이 씁니다.
     *
     * @param  string|null  $search  이름·키 검색어 (null 이면 전부)
     * @param  int  $limit  최대 개수
     * @return list<array{key: string, label: string}> 범위 키와 표시 이름
     */
    public function scopes(?string $search, int $limit): array;

    /**
     * 원본(디스크·경로)이 그 범위에 속하는지 — `matches()` 가 참인 원본에만 의미가 있습니다.
     *
     * @param  string  $disk  원본 디스크
     * @param  string  $path  디스크 위 전체 경로
     * @param  string  $scope  범위 키
     * @return bool 그 범위의 원본이면 true
     */
    public function matchesScope(string $disk, string $path, string $scope): bool;
}

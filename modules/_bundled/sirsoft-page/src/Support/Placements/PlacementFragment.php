<?php

namespace Modules\Sirsoft\Page\Support\Placements;

use App\Extension\Helpers\LayoutFragmentSourceHelper;

/**
 * 노출 자리 출력 조각 — 페이지 모듈이 자기 자리(`home_content_top`)에 붙이는 조각과 같은 처리(공개 API 조회, 0건과 실패 숨김,
 * 본문 확장점, 제목과 더 보기, 높이 제한)를 다른 자리 키로 만든다.
 *
 * 내장 조각 파일이 원본이다 — `home_content_top.json` 을 읽어 데이터 소스 id 와 자리 키만 바꾼다. 그래서 내장 조각을 고치면
 * 다른 확장이 더한 자리의 출력도 같이 바뀐다.
 */
final class PlacementFragment
{
    /**
     * 원본 조각 파일
     */
    private const SOURCE_FILE = 'home_content_top.json';

    /**
     * 원본 조각 안의 데이터 소스 id
     */
    private const SOURCE_ID = 'pagePlacementsTop';

    /**
     * 원본 조각 안의 자리 키
     */
    private const SOURCE_KEY = 'home_content_top';

    /**
     * 만든 조각의 편집기 데이터 소스 이름 문구 키
     */
    public const LABEL_KEY = '$t:sirsoft-page.editor.data_source.pagePlacements';

    /**
     * 조각이 본문 틀로 쓰는 컴포넌트 이름 — 자리에 이미 조각이 있는지 볼 때 쓴다
     */
    public const SECTION_COMPONENT = 'sirsoft-page.PageSection';

    /**
     * 자리의 출력 조각을 만듭니다.
     *
     * @param  PlacementPositionDefinition  $definition  자리 정의
     * @return array{components: array<int, array<string, mixed>>, data_sources: array<int, array<string, mixed>>}|null 조각 (원본을 읽지 못하면 null)
     */
    public static function for(PlacementPositionDefinition $definition): ?array
    {
        $fragment = self::read();
        if ($fragment === null) {
            return null;
        }

        $replace = [self::SOURCE_ID => self::sourceId($definition->key), self::SOURCE_KEY => $definition->key];
        $components = self::replace(is_array($fragment['components'] ?? null) ? $fragment['components'] : [], $replace);
        $dataSources = self::replace(is_array($fragment['data_sources'] ?? null) ? $fragment['data_sources'] : [], $replace);
        foreach ($dataSources as &$dataSource) {
            if (is_array($dataSource)) {
                $dataSource['label_key'] = self::LABEL_KEY;
            }
        }
        unset($dataSource);

        return ['components' => array_values($components), 'data_sources' => array_values($dataSources)];
    }

    /**
     * 자리 키의 데이터 소스 id 를 반환합니다 — 레이아웃 안에서 겹치지 않고 바인딩 식에 그대로 쓸 수 있는 이름.
     *
     * @param  string  $key  자리 키
     * @return string 데이터 소스 id
     */
    public static function sourceId(string $key): string
    {
        return 'pagePlacements_'.$key;
    }

    /**
     * 원본 조각 파일을 읽습니다.
     *
     * 코어 진입점({@see LayoutFragmentSourceHelper::read()})으로 읽는다 — 짝 소스(`.g7.html`)가 있으면 그것을 컴파일한 결과가
     * 원본이다. `.json` 을 직접 열면 소스를 고쳐도 이 경로에서만 옛 굽기 결과가 쓰인다.
     *
     * @return array<string, mixed>|null 조각 (읽지 못하면 null)
     */
    private static function read(): ?array
    {
        $decoded = LayoutFragmentSourceHelper::read(dirname(__DIR__, 3).'/resources/extensions/'.self::SOURCE_FILE);

        return $decoded === [] ? null : $decoded;
    }

    /**
     * 노드 목록 안의 글자를 바꿉니다(키는 그대로, 문자열 값만).
     *
     * @param  array<int|string, mixed>  $nodes  노드 목록
     * @param  array<string, string>  $replace  바꿀 글자 => 새 글자
     * @return array<int|string, mixed> 바꾼 목록
     */
    private static function replace(array $nodes, array $replace): array
    {
        array_walk_recursive($nodes, function (&$value) use ($replace) {
            if (is_string($value)) {
                $value = strtr($value, $replace);
            }
        });

        return $nodes;
    }
}

<?php

/**
 * 레이아웃 영속 상태 조회 도구 (읽기 전용)
 *
 * 저장소 루트에서 단독으로 실행한다 — 앱을 직접 부팅하므로 tinker 인용 문제가 없다.
 *
 *   php tests/Playwright/fixtures/layout-db-probe.php <템플릿> <레이아웃이름>
 *
 * 편집기 API 메타만으로는 「저장됐다」를 단정할 수 없다(응답은 초안을 그대로 비춰 줄 수 있다).
 * 계획 9-2 A-T6·F-T4 가 요구하는 대로 **DB `content` 를 직접** 읽어 다음을 한 줄 JSON 으로 낸다.
 *
 *   - `lock_version`  저장마다 오르는 값
 *   - `sha256`        `content` 를 키 순서까지 고정해 직렬화한 해시 — 「변경 없이 저장해도 같은 바이트인가」
 *   - `data_source_ids`  레이아웃이 소유한 데이터소스 id 목록
 *   - `node_names`    트리에 실린 컴포넌트 이름 전량(중복 포함) — 노드가 영속됐는지
 *
 * 쓰기는 하지 않는다.
 */

use App\Models\Template;
use App\Models\TemplateLayout;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../../vendor/autoload.php';

$app = require_once __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$templateId = $argv[1] ?? null;
$layoutName = $argv[2] ?? null;

if ($templateId === null || $layoutName === null) {
    fwrite(STDERR, "usage: layout-db-probe.php <template> <layout-name>\n");
    exit(2);
}

$template = Template::query()->where('identifier', $templateId)->first();

if ($template === null) {
    fwrite(STDERR, "template not found: {$templateId}\n");
    exit(3);
}

$layout = TemplateLayout::query()
    ->where('template_id', $template->id)
    ->where('name', $layoutName)
    ->first();

if ($layout === null) {
    echo json_encode(['found' => false], JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(0);
}

$content = $layout->content ?? [];

/**
 * 키를 재귀로 정렬한다 — 저장 경로가 키 순서를 흔들어도 해시가 흔들리지 않게,
 * 「내용이 같은가」만 재도록 한다.
 *
 * @param  mixed  $node
 * @return mixed
 */
$sortDeep = function ($node) use (&$sortDeep) {
    if (! is_array($node)) {
        return $node;
    }

    $out = [];

    foreach ($node as $key => $value) {
        $out[$key] = $sortDeep($value);
    }

    if (! array_is_list($out)) {
        ksort($out);
    }

    return $out;
};

/**
 * 트리를 돌며 컴포넌트 이름을 모은다.
 *
 * @param  mixed  $node
 * @param  array<int, string>  $acc
 * @return array<int, string>
 */
$names = function ($node, array $acc = []) use (&$names) {
    if (! is_array($node)) {
        return $acc;
    }

    if (isset($node['name']) && is_string($node['name'])) {
        $acc[] = $node['name'];
    }

    foreach ($node as $value) {
        $acc = $names($value, $acc);
    }

    return $acc;
};

$sources = $content['data_sources'] ?? [];

// 두 해시를 함께 낸다.
//
// `sha256` 은 키를 정렬한 뒤 낸 값이라 「내용이 같은가」만 잰다 — 저장 경로가 키 순서를 흔들어도
// 흔들리지 않는다. 그런데 계획 9-2 F-T4 가 요구한 것은 **byte-identical** 이다. 정렬본만 내면
// 「엔진 변경이 초안 직렬화를 바꿨는가」라는 그 축의 질문이 정규화에 지워진다.
// 그래서 원문 그대로의 `sha256_raw` 를 함께 내고, F-T4 는 그쪽을 단언한다.
echo json_encode([
    'found' => true,
    'lock_version' => (int) $layout->lock_version,
    'sha256' => hash('sha256', json_encode($sortDeep($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
    'sha256_raw' => hash('sha256', json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
    'data_source_ids' => array_values(array_filter(array_map(
        static fn ($source) => is_array($source) ? ($source['id'] ?? null) : null,
        is_array($sources) ? $sources : [],
    ))),
    'node_names' => $names($content['tree'] ?? $content),
], JSON_UNESCAPED_UNICODE), PHP_EOL;

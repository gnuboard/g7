<?php

namespace Tests\Unit\Support\TemplateCompat;

use App\Support\TemplateCompat\TemplateSlotContract;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 템플릿이 열어야 하는 자리의 문서 표와 점검 목록(상수)이 같다.
 *
 * 새 자리를 문서에만 적으면 사이트 점검이 놓치고, 상수에만 넣으면 템플릿 제작자가 모른다.
 */
class TemplateSlotContractDocSyncTest extends TestCase
{
    /**
     * 문서 절의 표에서 이름을 뽑습니다.
     *
     * @param  string  $doc  문서 경로
     * @param  string  $heading  절 제목 줄(`#` 포함)
     * @param  string  $pattern  이름을 잡는 정규식(줄 단위)
     * @return array<int, string> 정렬한 이름 목록
     */
    private function namesInSection(string $doc, string $heading, string $pattern): array
    {
        $text = (string) file_get_contents(base_path($doc));
        $start = strpos($text, $heading."\n");
        $this->assertNotFalse($start, "{$doc} 에 {$heading} 절이 없다");
        $body = substr($text, $start + strlen($heading));
        $end = preg_match('/\n#{2,5} /', $body, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : strlen($body);
        preg_match_all($pattern, substr($body, 0, $end), $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);

        return $names;
    }

    /**
     * 상수 키를 정렬해 돌려줍니다.
     *
     * @param  array<string, string>  $slots  자리 목록
     * @return array<int, string> 이름 목록
     */
    private function sorted(array $slots): array
    {
        $names = array_keys($slots);
        sort($names);

        return $names;
    }

    /**
     * 사용자 템플릿의 확장점 표·앵커 표가 상수와 같다.
     *
     * @scenario case=slot_contract
     *
     * @effects slot_contract_matches_documents
     *
     * @return void 반환값 없음
     */
    public function test_user_tables_match_constants(): void
    {
        $doc = 'docs/extension/layout-extensions.md';

        $this->assertSame($this->namesInSection($doc, '#### 템플릿이 열어 두어야 하는 확장점', '/^\| `([a-z0-9_:]+)`[^|]*\|/m'), $this->sorted(TemplateSlotContract::USER_POINTS));
        $this->assertSame($this->namesInSection($doc, '##### 사용자 템플릿의 표준 앵커 id', '/^\| `([a-z0-9_:]+)`[^|]*\|/m'), $this->sorted(TemplateSlotContract::USER_ANCHORS));
    }

    /**
     * 관리자 템플릿의 조각 앵커 표가 상수와 같다.
     *
     * @scenario case=slot_contract
     *
     * @effects slot_contract_matches_documents
     *
     * @return void 반환값 없음
     */
    public function test_admin_table_matches_constants(): void
    {
        $doc = 'docs/extension/admin-template-contract.md';
        // 한 행에 이름이 여럿일 수 있어 종류 칸 뒤의 이름 칸을 통째로 읽는다. 본인인증 자리는 제공자 이름 대신 공용 자리로 적는다
        $names = function (string $kind) use ($doc): array {
            $cells = $this->namesInSection($doc, '### 조각 앵커', '/^\| '.$kind.' \| ([^|]+)\|/m');
            preg_match_all('/`([a-z0-9_:{}]+)`/', implode(' ', $cells), $matches);
            $found = array_map(static fn (string $name): string => str_replace('{provider}', 'provider', $name), $matches[1]);
            sort($found);

            return $found;
        };

        $this->assertSame($names('확장점'), $this->sorted(TemplateSlotContract::ADMIN_POINTS));
        $this->assertSame($names('앵커 id'), $this->sorted(TemplateSlotContract::ADMIN_ANCHORS));
    }

    /**
     * 지원 언어 목록.
     *
     * @return array<string, array{0: string}> 언어
     */
    public static function localeProvider(): array
    {
        return ['ko' => ['lang/ko/template_compat.php'], 'en' => ['lang/en/template_compat.php'], 'ja' => ['lang-packs/_bundled/g7-core-ja/backend/ja/template_compat.php']];
    }

    /**
     * 자리마다 「빠지면 어떻게 되는지」 문구가 세 언어에 있다.
     *
     * @param  string  $file  문구 파일
     *
     * @scenario case=slot_contract
     *
     * @effects every_slot_has_symptom_text
     *
     * @return void 반환값 없음
     */
    #[DataProvider('localeProvider')]
    public function test_every_slot_has_a_symptom(string $file): void
    {
        $texts = ['template_compat' => require base_path($file)];

        foreach (['user', 'admin'] as $type) {
            foreach ([...TemplateSlotContract::points($type), ...TemplateSlotContract::anchors($type)] as $slot => $layout) {
                $this->assertNotEmpty(data_get($texts, TemplateSlotContract::symptomKey($type, $slot)), "{$type} {$slot}");
            }
        }
        foreach (TemplateSlotContract::USER_PROPS as $point => $props) {
            foreach (array_keys($props) as $prop) {
                $this->assertNotEmpty($texts['template_compat']['slot_props'][$point][$prop] ?? null, "{$point}.{$prop}");
            }
        }
    }
}

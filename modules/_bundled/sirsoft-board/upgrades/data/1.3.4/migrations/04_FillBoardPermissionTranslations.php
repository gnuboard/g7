<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_4\Migrations;

use App\Extension\HookManager;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\LocalizedValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기존 게시판 권한의 이름·설명에 켜져 있는 언어팩의 번역을 더합니다.
 *
 * 모듈 업데이트는 시더를 다시 돌리지 않으므로, 언어팩을 먼저 켜 둔 사이트는 언어팩을 다시 켜기 전까지 게시판 권한 이름이
 * 한국어·영어로만 남는다. 03 스텝이 새 권한과 「글 읽기」를 한국어·영어 동결본으로 쓰므로 반드시 그 뒤에 돈다.
 *
 * 한국어·영어 문구, 역할 연결, 범위는 건드리지 않는다. 켜진 언어팩에 번역이 없으면 아무것도 바꾸지 않는다.
 *
 * idempotent: 이미 같은 번역이 있으면 0건이다.
 * V-1 안전: DB·Schema 파사드와 코어 헬퍼만 쓰고 모듈 클래스를 참조하지 않는다. 언어팩 번역은 시더와 같은 필터 훅으로 받는다.
 */
class FillBoardPermissionTranslations implements DataMigration
{
    private const MODULE_IDENTIFIER = 'sirsoft-board';

    /** 게시판 분류 권한(`sirsoft-board.{slug}`)의 번역 키 */
    private const BOARD_TEXT_KEY = 'board';

    /** 모듈이 직접 갖는 언어 — 언어팩이 더하는 언어만 쓴다 */
    private const MODULE_LOCALES = ['ko' => true, 'en' => true];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'FillBoardPermissionTranslations';
    }

    /**
     * 게시판마다 권한 이름·설명에 언어팩 번역을 더합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        foreach (['boards', 'permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $context->logger->warning("[board:1.3.4] {$table} 테이블 미존재 — 권한 이름 번역 스킵");

                return;
            }
        }

        $updated = 0;

        foreach (DB::table('boards')->orderBy('id')->get(['slug', 'name']) as $board) {
            $root = self::MODULE_IDENTIFIER.".{$board->slug}";
            $boardName = json_decode((string) $board->name, true) ?? (string) $board->name;
            $rows = DB::table('permissions')
                ->where('identifier', $root)
                ->orWhereLike('identifier', addcslashes($root, '%_\\').'.%')
                ->get(['id', 'identifier', 'name', 'description']);

            $entries = $rows->map(fn (object $row): array => [
                'key' => $row->identifier === $root ? self::BOARD_TEXT_KEY : substr($row->identifier, strlen($root) + 1),
                'name' => $this->texts($row->name),
                'description' => $this->texts($row->description),
            ])->values()->all();

            $translated = HookManager::applyFilters('seed.sirsoft-board.board_permissions.translations', $entries);

            foreach ($rows->values() as $index => $row) {
                $changes = [];
                foreach (['name', 'description'] as $field) {
                    $before = $entries[$index][$field];
                    $after = $before;
                    foreach (array_diff_key((array) ($translated[$index][$field] ?? []), self::MODULE_LOCALES) as $locale => $text) {
                        $after[$locale] = str_replace(':name', (string) (LocalizedValue::pick($boardName, (string) $locale) ?? ''), (string) $text);
                    }
                    if ($after !== $before) {
                        $changes[$field] = json_encode($after, JSON_UNESCAPED_UNICODE);
                    }
                }

                if ($changes !== []) {
                    $updated += DB::table('permissions')->where('id', $row->id)->update($changes);
                }
            }
        }

        $context->logger->info("[board:1.3.4] 게시판 권한 이름 번역 완료: {$updated}건");
    }

    /**
     * 저장된 다국어 문구를 언어별 배열로 읽습니다.
     *
     * @param  string|null  $json  저장값
     * @return array<string, string> 언어별 문구
     */
    private function texts(?string $json): array
    {
        $texts = json_decode((string) $json, true);

        return is_array($texts) ? $texts : [];
    }
}

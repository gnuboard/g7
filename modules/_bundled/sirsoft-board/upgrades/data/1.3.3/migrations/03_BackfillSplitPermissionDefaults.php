<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_3\Migrations;

use App\Extension\Helpers\FilePermissionHelper;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use App\Support\ExtensionStoragePath;
use Illuminate\Support\Facades\File;

/**
 * 저장된 게시판 기본 권한 설정에 1.3.3 의 새 권한 3종 기본값을 기입합니다.
 *
 * 1.3.3 는 게시판 사용자 권한에 목록 보기(posts.list)·답변글 작성(posts.write-reply)·HTML 사용(posts.use-html)을 더한다.
 * 신규 설치는 config/settings/defaults.json 이 기본값을 갖지만, 기존 설치본은 basic_defaults.json 이 default_board_permissions 를
 * 통째로 저장하고 있어 defaults 병합(카테고리 1단계 array_merge)이 새 키를 채우지 못한다. 그대로 두면 업그레이드 뒤 새로 만드는
 * 게시판의 새 권한에 아무 역할도 붙지 않아 목록이 막힌다.
 *
 * 값은 저장된 원본 키에서 복사한다 — 목록 보기는 글 읽기(posts.read), 나머지 둘은 글쓰기(posts.write). 운영자가 원본 키를 고쳐 두었으면
 * 그 값이 그대로 따라온다(「지금과 같은 동작」, 계획 S5). 원본 키가 저장돼 있지 않으면 1.3.3 시점 기본값을 쓴다.
 *
 * 이미 키가 있으면(운영자가 조정했거나 재실행) 건드리지 않는다(idempotent). 파일이 없으면 신규 설치이므로 스킵한다.
 *
 * V-1 안전: Illuminate\Support\Facades\File + 코어 헬퍼만 사용하고 모듈 클래스에 의존하지 않는다.
 */
class BackfillSplitPermissionDefaults implements DataMigration
{
    private const MODULE_IDENTIFIER = 'sirsoft-board';

    /**
     * 새 키 => [원본 키, 끼워 넣을 기준 키(그 키 «앞» 또는 «뒤»), 위치, 원본이 없을 때 쓰는 1.3.3 기본값(동결)]
     *
     * 위치는 권한 탭 정렬(config/board.php 정의 순서)과 맞춘다.
     */
    private const KEYS = [
        'posts.list' => ['posts.read', 'posts.read', 'before', ['admin', 'user', 'guest']],
        'posts.write-reply' => ['posts.write', 'posts.write', 'after', ['admin', 'user']],
        'posts.use-html' => ['posts.write', 'posts.write-link', 'after', ['admin', 'user']],
    ];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'BackfillSplitPermissionDefaults';
    }

    /**
     * 저장된 기본 권한 설정에 새 권한 3종의 기본값을 기입합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        $path = ExtensionStoragePath::module(self::MODULE_IDENTIFIER, 'settings').'/basic_defaults.json';

        if (! File::exists($path)) {
            $context->logger->info('[board:1.3.3] basic_defaults.json 미존재 — 새 기본 권한 백필 스킵');

            return;
        }

        $settings = json_decode((string) File::get($path), true);

        if (! is_array($settings) || ! isset($settings['default_board_permissions']) || ! is_array($settings['default_board_permissions'])) {
            $context->logger->info('[board:1.3.3] default_board_permissions 미저장 — 새 기본 권한 백필 스킵');

            return;
        }

        $permissions = $settings['default_board_permissions'];
        $added = [];

        foreach (self::KEYS as $key => [$sourceKey, $anchor, $position, $fallback]) {
            if (array_key_exists($key, $permissions)) {
                continue;
            }

            $roles = is_array($permissions[$sourceKey] ?? null) ? array_values($permissions[$sourceKey]) : $fallback;
            $permissions = $this->insertAt($permissions, $key, $roles, $anchor, $position);
            $added[] = $key.'←'.$sourceKey;
        }

        if ($added === []) {
            $context->logger->info('[board:1.3.3] 새 기본 권한 이미 기입됨 — 스킵 (idempotent)');

            return;
        }

        $settings['default_board_permissions'] = $permissions;

        File::put($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        // sudo 코어 업데이트 경로에서 root 로 실행되면 파일이 root 소유로 남는다 — 부모 소유권 상속
        FilePermissionHelper::inheritOwnershipFromParent($path);

        $context->logger->info('[board:1.3.3] 새 기본 권한 백필 완료 ('.implode(', ', $added).')');
    }

    /**
     * 기준 키의 앞 또는 뒤에 새 권한 키를 끼워 넣습니다. 기준 키가 없으면 맨 뒤에 붙입니다.
     *
     * @param  array<string, mixed>  $permissions  저장된 기본 권한 맵
     * @param  string  $key  새 키
     * @param  array<int, string>  $roles  새 키의 역할
     * @param  string  $anchor  기준 키
     * @param  string  $position  before|after
     * @return array<string, mixed> 새 키가 추가된 기본 권한 맵
     */
    private function insertAt(array $permissions, string $key, array $roles, string $anchor, string $position): array
    {
        if (! array_key_exists($anchor, $permissions)) {
            $permissions[$key] = $roles;

            return $permissions;
        }

        $result = [];

        foreach ($permissions as $existing => $value) {
            if ($existing === $anchor && $position === 'before') {
                $result[$key] = $roles;
            }

            $result[$existing] = $value;

            if ($existing === $anchor && $position === 'after') {
                $result[$key] = $roles;
            }
        }

        return $result;
    }
}

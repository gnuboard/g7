<?php

namespace Modules\Sirsoft\Board\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Sirsoft\Board\Services\BoardPermissionService;

/**
 * 게시판 권한 이름 시더.
 *
 * 게시판마다 생기는 권한의 이름·설명을 활성 언어팩의 seed/board_permissions.json 으로 다시 쓴다. 코어가 언어팩을 켜고
 * 끌 때 모듈 시더를 다시 돌리므로, 이미 만든 게시판의 권한 이름도 역할 관리 화면에서 관리자 언어로 보인다.
 */
class BoardPermissionNameSeeder extends Seeder
{
    /**
     * 이미 있는 게시판 권한의 이름·설명을 다시 씁니다.
     *
     * @return void 반환값 없음
     */
    public function run(): void
    {
        $count = app(BoardPermissionService::class)->refreshPermissionTexts();
        $this->command?->info('  '.__('sirsoft-board::messages.seeders.board_permission_name.synced', ['count' => $count]));
    }
}

<?php

namespace Modules\Sirsoft\Board\Tests\Feature\Permission;

require_once __DIR__.'/../../BoardTestCase.php';

use Modules\Sirsoft\Board\Tests\BoardTestCase;

/**
 * 검증 오류 문구의 권한 이름 사전과 권한 정의의 짝
 *
 * 게시판 저장 때 어떤 권한의 역할을 비우면 오류 문구가 그 권한 이름을 `validation.permission_names.*` 에서 찾는다
 * (`PermissionRolesRequiredRule`·`StoreBoardRequest::attributes`). 이름이 없으면 원시 키(`posts_list`)가 화면에 나온다.
 * 모집단은 권한 정의(config `board_permission_definitions`, 21키)에서 파생한다 — 키를 더하면 사전도 함께 채워야 한다.
 *
 * @scenario board-list-read-split
 */
class PermissionNameDictionaryTest extends BoardTestCase
{
    /**
     * ko·en 사전과 ja 언어팩 사전에 권한 정의의 모든 키 이름이 있고, 이름이 바뀐 글 읽기·새 키 3종은 정의 이름과 같다.
     *
     * @scenario actor=member, list=granted, read=granted, access=allowed
     *
     * @effects permission_name_dictionary_covers_definitions
     *
     * @return void 반환값 없음
     */
    public function test_every_defined_permission_has_validation_name_in_each_locale(): void
    {
        $definitions = config('sirsoft-board.board_permission_definitions', []);
        $this->assertCount(21, $definitions, '권한 정의는 21키다(D16)');

        $ja = require base_path('lang-packs/_bundled/g7-module-sirsoft-board-ja/backend/ja/validation.php');

        foreach (['ko', 'en'] as $locale) {
            foreach ($definitions as $key => $definition) {
                $translationKey = "sirsoft-board::validation.permission_names.{$key}";
                $name = __($translationKey, [], $locale);
                $this->assertNotSame($translationKey, $name, "{$locale} 사전에 {$key} 이름이 없다");
            }

            foreach (['posts.list', 'posts.read', 'posts.write-reply', 'posts.use-html'] as $key) {
                $this->assertSame(
                    $definitions[$key]['name'][$locale],
                    __("sirsoft-board::validation.permission_names.{$key}", [], $locale),
                    "{$locale} {$key} 이름이 권한 정의와 다르다"
                );
            }
        }

        foreach (array_keys($definitions) as $key) {
            $this->assertNotNull(data_get($ja, "permission_names.{$key}"), "ja 사전에 {$key} 이름이 없다");
        }
    }
}

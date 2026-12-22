<?php

namespace App\Upgrades\Data\Ext\Modules\SirsoftBoard\V1_3_4\Migrations;

use App\Extension\Cache\CacheDriverFactory;
use App\Extension\Upgrade\DataMigration;
use App\Extension\UpgradeContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기존 게시판마다 1.3.4 의 새 권한 3종(목록 보기·답변글 작성·HTML 사용) 행을 만들고, 원본 권한과 같은 역할을 붙입니다.
 *
 * 1.3.4 는 「게시글 조회(목록 및 상세)」 한 권한을 목록 보기(posts.list)와 글 읽기(posts.read)로 나누고, 답변글 작성
 * (posts.write-reply)·HTML 사용(posts.use-html) 권한을 더한다. 권한 행이 없거나 역할이 비어 있으면 판정이 거부되므로
 * (`User::hasPermission`), 기존 게시판은 업그레이드 직후 목록이 막히고 답변·HTML 이 막힌다. 이 스텝이 업그레이드 전과
 * 같은 동작이 되도록 채운다(이슈 수용 기준 「업그레이드 직후 접근 결과가 같다」).
 *
 * 원본 키: posts.list ← posts.read, posts.write-reply ← posts.write, posts.use-html ← posts.write.
 * 복사 대상: 원본 키에 붙은 역할 연결 전부(게시판 관리자·스텝·그룹 관리자 역할 포함)와 그 범위(scope_type)·부여 시각·부여자.
 * 「본인 글만 읽기」로 설정된 역할은 「본인 글만 목록」이 된다(계획 S3).
 *
 * 채우는 조건(계획 S4): 대상 키의 권한 행이 없으면 만든다. 행이 있어도 연결된 역할이 0개면 원본 연결 전부를 복사한다 —
 * 모듈 업데이트의 선언 동기화나 게시판 저장이 이 스텝보다 먼저 빈 행을 만들 수 있어서다. 역할이 하나라도 붙어 있으면
 * 운영자가 조정한 것으로 보고 건드리지 않는다(재실행해도 변경 0건, idempotent). 원본 키가 비어 있으면 빈 채로 둔다(동작 동일).
 *
 * posts.read 는 뜻이 「글 읽기(상세)」로 좁아졌으므로 이름·설명도 1.3.4 문구로 고친다(역할 관리 화면 표시).
 *
 * V-1 안전: Facades\DB/Schema + 코어 캐시 팩토리만 사용하고 Permission·Role·Board 모델과 config 를 참조하지 않는다.
 * 이름·설명은 1.3.4 시점 정의 동결본이다. 훅은 내지 않는다.
 */
class SeedSplitBoardPermissions implements DataMigration
{
    private const MODULE_IDENTIFIER = 'sirsoft-board';

    /** 새 키 => [원본 키, 이름, 설명, 범위 메타(resource_route_key, owner_key)] — config/board.php 1.3.4 정의 동결본 */
    private const KEYS = [
        'posts.list' => [
            'posts.read',
            ['ko' => '목록 보기', 'en' => 'View List'],
            ['ko' => '게시글 목록에서 제목·작성자·날짜를 봅니다. 본문은 「글 읽기」가 있어야 열립니다', 'en' => 'See titles, authors and dates in the post list. Opening a post also needs "Read Posts"'],
            ['post', 'user_id'],
        ],
        'posts.write-reply' => [
            'posts.write',
            ['ko' => '답변글 작성', 'en' => 'Write Replies'],
            ['ko' => '답변글을 씁니다. 회원인 원글 작성자는 이 권한이 없어도 자기 글 묶음에 답변할 수 있습니다', 'en' => 'Write reply posts. A member who wrote the original post can reply within their own thread without this permission'],
            null,
        ],
        'posts.use-html' => [
            'posts.write',
            ['ko' => 'HTML 사용', 'en' => 'Use HTML'],
            ['ko' => '글·답변 본문을 HTML 편집기로 씁니다. 없으면 글자 편집기만 보이고 HTML 저장이 거부됩니다', 'en' => 'Write post and reply bodies with the HTML editor. Without it only the text editor is shown and saving HTML is refused'],
            null,
        ],
    ];

    /** posts.read 의 1.3.4 이름·설명 동결본 */
    private const READ_NAME = ['ko' => '글 읽기', 'en' => 'Read Posts'];

    private const READ_DESCRIPTION = ['ko' => '게시글 상세(본문·첨부·댓글)를 봅니다', 'en' => 'View post details (body, attachments and comments)'];

    /** 업그레이드 뒤 비울 게시판 캐시 태그 (1.3.4 동결본) */
    private const CACHE_TAGS = ['board-menu', 'board-list', 'board-posts', 'board-stats'];

    /**
     * 마이그레이션 이름을 반환합니다.
     *
     * @return string 마이그레이션 이름
     */
    public function name(): string
    {
        return 'SeedSplitBoardPermissions';
    }

    /**
     * 기존 게시판마다 새 권한 3종을 만들고 원본 권한의 역할 연결을 복사합니다.
     *
     * @param  UpgradeContext  $context  업그레이드 컨텍스트
     * @return void 반환값 없음
     */
    public function run(UpgradeContext $context): void
    {
        foreach (['boards', 'permissions', 'roles', 'role_permissions'] as $table) {
            if (! Schema::hasTable($table)) {
                $context->logger->warning("[board:1.3.4] {$table} 테이블 미존재 — 권한 분리 시드 스킵");

                return;
            }
        }

        $created = 0;
        $copied = 0;
        $renamed = 0;

        foreach (DB::table('boards')->orderBy('id')->pluck('slug') as $slug) {
            $prefix = self::MODULE_IDENTIFIER.".{$slug}.";

            // 게시판 카테고리 권한이 없으면 권한 체계가 아직 만들어지지 않은 게시판이다 — 다음 저장 때 전체가 함께 생긴다
            $categoryId = DB::table('permissions')->where('identifier', self::MODULE_IDENTIFIER.".{$slug}")->value('id');

            if ($categoryId === null) {
                continue;
            }

            [$c, $p] = DB::transaction(function () use ($prefix, $categoryId) {
                $c = 0;
                $p = 0;

                foreach (self::KEYS as $key => [$sourceKey, $name, $description, $scope]) {
                    $sourceId = DB::table('permissions')->where('identifier', $prefix.$sourceKey)->value('id');
                    $targetId = DB::table('permissions')->where('identifier', $prefix.$key)->value('id');

                    if ($targetId === null) {
                        $now = now();
                        $targetId = DB::table('permissions')->insertGetId([
                            'parent_id' => $categoryId,
                            'identifier' => $prefix.$key,
                            'name' => json_encode($name, JSON_UNESCAPED_UNICODE),
                            'description' => json_encode($description, JSON_UNESCAPED_UNICODE),
                            'extension_type' => 'module',
                            'extension_identifier' => self::MODULE_IDENTIFIER,
                            'type' => 'user',
                            'resource_route_key' => $scope[0] ?? null,
                            'owner_key' => $scope[1] ?? null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $c++;
                    }

                    if ($sourceId === null) {
                        continue;
                    }

                    // 「연결 0개면 채움」 — 그룹 관리자 역할(sirsoft-board.groups.{slug}.admin)은 게시판 저장·그룹 소속
                    // 동기화가 스텝보다 먼저 새 행에 붙일 수 있으므로 운영자가 고른 연결로 세지 않는다.
                    // 그 역할만 붙은 행을 「일부러 비워 둔 권한」으로 보고 건너뛰면 그룹 소속 게시판의 회원·비회원이
                    // 목록을 잃는다
                    $linkedRoleIds = DB::table('role_permissions')->where('permission_id', $targetId)->pluck('role_id')->map(fn ($id) => (int) $id)->all();
                    $operatorLinked = $linkedRoleIds !== [] && DB::table('roles')
                        ->whereIn('id', $linkedRoleIds)
                        ->where('identifier', 'not like', 'sirsoft-board.groups.%')
                        ->exists();

                    if ($operatorLinked) {
                        continue;
                    }

                    $rows = DB::table('role_permissions')->where('permission_id', $sourceId)->get(['role_id', 'scope_type', 'granted_at', 'granted_by']);
                    $now = now();

                    foreach ($rows as $row) {
                        if (in_array((int) $row->role_id, $linkedRoleIds, true)) {
                            continue;
                        }

                        DB::table('role_permissions')->insert([
                            'role_id' => $row->role_id,
                            'permission_id' => $targetId,
                            'scope_type' => $row->scope_type,
                            'granted_at' => $row->granted_at ?? $now,
                            'granted_by' => $row->granted_by,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $p++;
                    }
                }

                return [$c, $p];
            });

            $created += $c;
            $copied += $p;

            $renamed += DB::table('permissions')
                ->where('identifier', $prefix.'posts.read')
                ->update([
                    'name' => json_encode(self::READ_NAME, JSON_UNESCAPED_UNICODE),
                    'description' => json_encode(self::READ_DESCRIPTION, JSON_UNESCAPED_UNICODE),
                ]);
        }

        try {
            CacheDriverFactory::extension('module', self::MODULE_IDENTIFIER)->flushTags(self::CACHE_TAGS);
        } catch (\Throwable $e) {
            $context->logger->warning('[board:1.3.4] 게시판 캐시 비우기 실패(다음 저장 때 갱신됨): '.$e->getMessage());
        }

        $context->logger->info("[board:1.3.4] 권한 분리 시드 완료: 권한 행 {$created}개 생성, 역할 연결 {$copied}건 복사, 글 읽기 문구 {$renamed}건 갱신");
    }
}

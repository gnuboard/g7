<?php

namespace Modules\Sirsoft\Board\Tests\Concerns;

use App\Contracts\Repositories\FieldDefinitionRepositoryInterface;
use App\Extension\ModuleManager;
use App\Fields\FieldSetRegistry;
use App\Models\FieldDefinition;
use App\Services\FieldDefinitionService;
use Illuminate\Support\Facades\DB;
use Modules\Sirsoft\Board\Fields\PostFields;
use Modules\Sirsoft\Board\Models\Board;
use Modules\Sirsoft\Board\Models\Post;

/**
 * 게시판별 글 추가 항목 시험이 함께 쓰는 준비 도구입니다.
 */
trait BuildsPostFields
{
    /**
     * 항목 정의와 값을 비우고 게시판 집합을 다시 모읍니다.
     *
     * @return void 반환값 없음
     */
    protected function resetPostFields(): void
    {
        // 시험 클라이언트의 기본 언어 헤더는 영어다 — 화면 문구와 항목 이름을 한국어로 받는다
        $this->withHeader('Accept-Language', 'ko');
        ModuleManager::invalidateModuleStatusCache();
        DB::table('field_values')->where('owner_type', PostFields::OWNER_POST)->delete();
        DB::table('field_definitions')->where('field_set', 'like', PostFields::SET_PREFIX.'%')->delete();
        $this->forgetPostFieldMemo();
    }

    /**
     * 한 요청 안에서만 쓰는 메모(집합 목록, 항목 정의)를 비웁니다. 시험은 요청 여러 개를 한 컨테이너로 보낸다.
     *
     * @return void 반환값 없음
     */
    protected function forgetPostFieldMemo(): void
    {
        app(FieldSetRegistry::class)->flush();
        app(FieldDefinitionRepositoryInterface::class)->forgetMemo();
    }

    /**
     * 게시판에 글 추가 항목을 만듭니다.
     *
     * @param  string  $key  항목 키
     * @param  string  $type  유형
     * @param  array<string, mixed>  $attributes  덮어쓸 속성
     * @param  Board|null  $board  게시판 (없으면 시험 게시판)
     * @return FieldDefinition 만든 항목
     */
    protected function definePostField(string $key, string $type, array $attributes = [], ?Board $board = null): FieldDefinition
    {
        app(FieldSetRegistry::class)->flush();
        $set = app(FieldSetRegistry::class)->get(PostFields::setKey($board ?? $this->board));
        $this->assertNotNull($set, '게시판의 글 추가 항목 집합이 등록돼 있어야 한다');

        return app(FieldDefinitionService::class)->create($set, array_merge([
            'key' => $key,
            'type' => $type,
            'name' => ['ko' => $key.' 이름', 'en' => $key.' name'],
            'enabled' => true,
            'required' => false,
        ], $attributes));
    }

    /**
     * 행사 게시판의 기본 항목 세 개(행사일, 지역, 참가비)를 만듭니다. 모두 목록 표시와 검색 대상이다.
     *
     * @return array<string, FieldDefinition> 항목 키 => 항목
     */
    protected function defineEventFields(): array
    {
        $flags = ['admin_list_column' => true, 'admin_searchable' => true];

        return [
            'event_date' => $this->definePostField('event_date', 'date', ['name' => ['ko' => '행사일', 'en' => 'Event Date']] + $flags),
            'region' => $this->definePostField('region', 'choice', [
                'name' => ['ko' => '지역', 'en' => 'Region'],
                'options' => [
                    ['value' => 'seoul', 'label' => ['ko' => '서울', 'en' => 'Seoul']],
                    ['value' => 'busan', 'label' => ['ko' => '부산', 'en' => 'Busan']],
                ],
                'constraints' => ['allow_other' => true],
            ] + $flags),
            'fee' => $this->definePostField('fee', 'number', ['name' => ['ko' => '참가비', 'en' => 'Fee'], 'constraints' => ['unit' => ['ko' => '원', 'en' => 'KRW']]] + $flags),
        ];
    }

    /**
     * 항목 값이 있는 글을 만듭니다.
     *
     * @param  array<string, mixed>  $values  항목 키 => 값
     * @param  array<string, mixed>  $attributes  글 속성
     * @return int 글 ID
     */
    protected function postWithFields(array $values, array $attributes = []): int
    {
        $postId = $this->createTestPost($attributes);
        app(PostFields::class)->store(
            Post::withTrashed()->findOrFail($postId),
            $this->board,
            $values,
        );

        return $postId;
    }

    /**
     * 글에 저장된 값 행을 항목 키별로 읽습니다.
     *
     * @param  int  $postId  글 ID
     * @return array<string, string|null> 항목 키 => 색인 값
     */
    protected function storedPostFields(int $postId): array
    {
        return DB::table('field_values')
            ->join('field_definitions', 'field_definitions.id', '=', 'field_values.field_definition_id')
            ->where('field_values.owner_type', PostFields::OWNER_POST)
            ->where('field_values.owner_id', $postId)
            ->where('field_definitions.field_set', 'like', PostFields::SET_PREFIX.'%')
            ->orderBy('field_definitions.sort_order')
            ->pluck('field_values.value_index', 'field_definitions.key')
            ->all();
    }

    /**
     * 사용자 화면 글 API 주소를 만듭니다.
     *
     * @param  string  $suffix  뒤에 붙일 경로
     * @return string 주소
     */
    protected function postsUrl(string $suffix = ''): string
    {
        return "/api/modules/sirsoft-board/boards/{$this->board->slug}/posts{$suffix}";
    }
}

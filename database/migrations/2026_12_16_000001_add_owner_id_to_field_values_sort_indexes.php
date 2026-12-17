<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 항목 값의 정렬 색인 세 개에 소유자 번호를 덧붙입니다.
 *
 * 값 순서로 목록을 뽑을 때 값이 같은 것끼리는 소유자 번호로 순서를 정한다. 색인에 그 번호가 없으면 항목의 값 전체를 다시
 * 정렬해야 해서, 값이 많은 게시판의 항목순 목록이 느려진다. 색인 수는 그대로다(새 색인을 만든 뒤 옛 색인을 지운다).
 */
return new class extends Migration
{
    /** 값 칸 => [옛 색인 이름, 새 색인 이름] */
    private const INDEXES = [
        'value_index' => ['idx_fval_def_index', 'idx_fval_def_index_owner'],
        'value_number' => ['idx_fval_def_number', 'idx_fval_def_number_owner'],
        'value_date' => ['idx_fval_def_date', 'idx_fval_def_date_owner'],
    ];

    /**
     * 색인을 바꿉니다.
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (! Schema::hasTable('field_values')) {
            return;
        }

        foreach (self::INDEXES as $column => [$old, $new]) {
            $this->swap(['field_definition_id', $column, 'owner_id'], $new, $old);
        }
    }

    /**
     * 색인을 되돌립니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        if (! Schema::hasTable('field_values')) {
            return;
        }

        foreach (self::INDEXES as $column => [$old, $new]) {
            $this->swap(['field_definition_id', $column], $old, $new);
        }
    }

    /**
     * 색인 하나를 만들고 다른 하나를 지웁니다 (이미 되어 있으면 건너뛴다).
     *
     * @param  array<int, string>  $columns  만들 색인의 칸
     * @param  string  $create  만들 색인 이름
     * @param  string  $drop  지울 색인 이름
     * @return void 반환값 없음
     */
    private function swap(array $columns, string $create, string $drop): void
    {
        $names = array_column(Schema::getIndexes('field_values'), 'name');

        Schema::table('field_values', function (Blueprint $table) use ($columns, $create, $drop, $names) {
            if (! in_array($create, $names, true)) {
                $table->index($columns, $create);
            }
            if (in_array($drop, $names, true)) {
                $table->dropIndex($drop);
            }
        });
    }
};

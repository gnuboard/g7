<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 새글 모음 집계 테이블(board_new)을 만듭니다.
 *
 * 「전체 게시판의 새 글과 댓글을 한 화면에서 시간순으로 쪽 나눠 본다」가 요구라, 글과 댓글을 한 줄로
 * 섞어 정렬해야 한다. 두 테이블을 UNION 하면 정렬·쪽나눔이 매 요청마다 임시 테이블을 만들지만, 집계
 * 테이블 하나를 두면 통합 정렬과 쪽나눔이 단일 인덱스로 끝난다(그누보드5 의 `g5_board_new` 와 같은 설계).
 *
 * 대상은 라라벨 다형성 관례를 그대로 쓴다 — `newable_type`·`newable_id` + `morphTo()`. 「글 또는 댓글
 * 하나를 가리키는 행」이 다형성 관계의 교과서적 용례다.
 *
 * **상태는 복제하지 않는다.** `status`·`deleted_at`·`is_secret` 을 이 테이블에 베껴 두면 동기화 지점이
 * 생성·삭제·블라인드 전환·비밀글 전환·게시판 표시 전환·게시판 삭제·글 이동·복사·일괄 처리로 늘어나고,
 * 한 곳만 빠지면 지운 글이 목록에 남으면서 예외도 로그도 남지 않는다. 조회 시
 * `whereHasMorph()` 로 원본을 본다 — WHERE 절이라 총 건수와 페이지 경계가 정확하다.
 *
 * 외래키는 걸지 않는다. 대상 행은 다형성이라 FK 를 걸 수 없고, `board_id` 는 게시판 삭제 훅 리스너가
 * 지운다(「DB CASCADE 에 의존한 삭제 금지」 규정과도 맞는다).
 *
 * `morphs()` 헬퍼를 쓰지 않고 컬럼을 직접 선언한다 — 컬럼마다 한국어 `comment()` 를 달아야 하고,
 * `morphs()` 가 만드는 인덱스 이름이 프리픽스 길이 제한에 걸린 전례가 있다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_new')) {
            return;
        }

        Schema::create('board_new', function (Blueprint $table) {
            $table->id()->comment('집계 행 ID');
            $table->unsignedBigInteger('board_id')->comment('게시판 ID');
            $table->string('newable_type', 255)->comment('대상 유형 (게시글 또는 댓글 모델 클래스)');
            $table->unsignedBigInteger('newable_id')->comment('대상 ID (게시글 ID 또는 댓글 ID)');
            $table->unsignedBigInteger('user_id')->nullable()->comment('작성자 회원 ID (비회원 글·댓글은 비움)');
            $table->timestamp('created_at')->nullable()->comment('글·댓글이 쓰인 시각 (집계 행을 만든 시각이 아니라 원본 값)');

            // 멱등 적재 — 백필 재실행과 중복 훅 발화가 같은 대상을 두 번 싣지 못하게 한다
            $table->unique(['newable_type', 'newable_id'], 'board_new_target_unique');
            // 통합 정렬·쪽나눔의 주 인덱스 (정렬 마지막이 id 라 전순서가 보장된다)
            $table->index(['created_at', 'id'], 'board_new_created_index');
            // 게시판 필터
            $table->index(['board_id', 'created_at', 'id'], 'board_new_board_index');
            // 회원 필터 (작성자 이름 클릭)
            $table->index(['user_id', 'created_at', 'id'], 'board_new_user_index');
            // 글·댓글 구분 필터
            $table->index(['newable_type', 'created_at', 'id'], 'board_new_type_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_new');
    }
};

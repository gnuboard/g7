<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 게시판 글 포함 복사 작업 테이블(board_copy_jobs)을 만듭니다 (1.3.3, 계획 S14).
 *
 * 「설정과 글 데이터」로 게시판을 복사하면 복사본 게시판을 비활성으로 만든 뒤 큐 작업이 원본의 원글을 청크로 나눠 복사합니다.
 * 이 테이블은 그 작업의 진행(처리한 원글 수/전체)·결과·실패 사유를 담습니다. 관리자 게시판 목록 카드의 「복사 중 n/N」 배지와
 * 실패 띠가 이 행을 읽습니다. 진행을 캐시가 아닌 표에 두어 캐시가 비워져도 남습니다.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('board_copy_jobs')) {
            return;
        }

        Schema::create('board_copy_jobs', function (Blueprint $table) {
            $table->id()->comment('복사 작업 ID');
            $table->unsignedBigInteger('source_board_id')->nullable()->comment('원본 게시판 ID (원본이 지워져도 행은 남는다)');
            $table->string('source_board_slug')->comment('시작 당시 원본 게시판 슬러그');
            $table->text('source_board_name')->nullable()->comment('시작 당시 원본 게시판 이름 (다국어 JSON)');
            $table->unsignedBigInteger('target_board_id')->nullable()->comment('복사본 게시판 ID (실패·취소로 지워지면 null)');
            $table->string('target_board_slug')->comment('복사본 게시판 슬러그');
            $table->text('target_board_name')->nullable()->comment('복사본 게시판 이름 (다국어 JSON)');
            $table->string('status', 20)->default('queued')->comment('상태 (queued: 대기, running: 진행, completed: 완료, failed: 실패, cancelled: 취소)');
            $table->unsignedInteger('total_roots')->default(0)->comment('복사할 원글 수 (시작 시점)');
            $table->unsignedInteger('processed_roots')->default(0)->comment('처리한 원글 수');
            $table->unsignedBigInteger('snapshot_max_post_id')->default(0)->comment('시작 시점 원본 최대 글 ID (이 ID 까지 복사)');
            $table->unsignedBigInteger('last_root_id')->default(0)->comment('마지막으로 처리한 원글 ID (이어 하기 기준)');
            $table->boolean('target_is_active')->default(true)->comment('끝나면 복사본에 둘 활성 상태 (폼 값)');
            $table->json('counts')->nullable()->comment('복사한 수 (posts·comments·attachments·skipped)');
            $table->string('error_code', 40)->nullable()->comment('실패 사유 코드 (source_deleted·stalled·copy_error·queue_error)');
            $table->text('error_message')->nullable()->comment('실패 상세 (운영 로그용, 화면에는 사유 코드 문구를 쓴다)');
            $table->unsignedBigInteger('started_by')->nullable()->comment('복사를 시작한 회원 ID');
            $table->timestamp('started_at')->nullable()->comment('작업 시작 시각');
            $table->timestamp('heartbeat_at')->nullable()->comment('마지막 진행 시각 (30분 멈춤 판정)');
            $table->timestamp('finished_at')->nullable()->comment('작업 종료 시각');
            $table->timestamp('dismissed_at')->nullable()->comment('실패 띠를 닫은 시각');
            $table->timestamps();

            $table->index(['status', 'id'], 'board_copy_jobs_status_index');
            $table->index('target_board_id', 'board_copy_jobs_target_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('board_copy_jobs');
    }
};

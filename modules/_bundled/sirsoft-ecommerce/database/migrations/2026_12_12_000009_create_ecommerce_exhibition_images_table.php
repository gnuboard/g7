<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 기획전 이미지 표를 만듭니다.
 *
 * 칸 구성은 분류 이미지 표와 같고, 자리(collection)는 thumbnail(목록 카드)·banner_pc·banner_mobile(상세 배너)·
 * section_pc·section_mobile(이미지 구역)입니다. 자리마다 1장입니다. 저장 전 새 구역에 올린 이미지는 section_key 로 찾습니다.
 */
return new class extends Migration
{
    /**
     * 표를 만듭니다 (이미 있으면 건너뜁니다).
     *
     * @return void 반환값 없음
     */
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_exhibition_images')) {
            return;
        }

        Schema::create('ecommerce_exhibition_images', function (Blueprint $table) {
            $table->id()->comment('이미지 ID');
            $table->foreignId('exhibition_id')->nullable()->comment('기획전 ID (null: 임시 업로드)')->constrained('ecommerce_exhibitions')->cascadeOnDelete();
            $table->foreignId('exhibition_section_id')->nullable()->comment('이미지 구역 ID (null: 기획전 자체 이미지 또는 저장 전 새 구역)')->constrained('ecommerce_exhibition_sections')->cascadeOnDelete();
            $table->string('section_key', 40)->nullable()->comment('저장 전 새 구역의 임시 열쇠 (저장 때 구역 ID 로 바뀜)');
            $table->string('temp_key', 64)->nullable()->comment('임시 업로드 키 (기획전 생성 전 업로드용)');
            $table->string('hash', 12)->unique('uq_ecexi_hash')->comment('URL용 고유 해시 (12자)');
            $table->string('original_filename', 255)->comment('원본 파일명');
            $table->string('stored_filename', 255)->comment('저장된 파일명 (UUID 기반)');
            $table->string('disk', 50)->default('local')->comment('스토리지 디스크 (local, public, s3 등)');
            $table->string('path', 500)->comment('저장 경로 (디스크 기준 상대 경로)');
            $table->string('mime_type', 100)->comment('MIME 타입 (예: image/jpeg, image/webp)');
            $table->unsignedBigInteger('file_size')->comment('파일 크기 (바이트)');
            $table->unsignedInteger('width')->nullable()->comment('이미지 너비 (px)');
            $table->unsignedInteger('height')->nullable()->comment('이미지 높이 (px)');
            $table->text('alt_text')->nullable()->comment('대체 텍스트 (다국어 JSON)');
            $table->string('collection', 100)->default('thumbnail')->comment('자리 (thumbnail: 목록 카드, banner_pc/banner_mobile: 상세 배너, section_pc/section_mobile: 이미지 구역)');
            $table->unsignedInteger('sort_order')->default(0)->comment('정렬 순서');
            $table->foreignId('created_by')->nullable()->comment('업로드한 회원 ID')->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes()->comment('소프트 삭제 일시');

            $table->index(['exhibition_id', 'collection'], 'idx_ecexi_exhibition_collection');
            $table->index('temp_key', 'idx_ecexi_temp_key');
            $table->index('section_key', 'idx_ecexi_section_key');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('ecommerce_exhibition_images', function (Blueprint $table) {
                $table->comment('기획전 이미지');
            });
        }
    }

    /**
     * 표를 지웁니다.
     *
     * @return void 반환값 없음
     */
    public function down(): void
    {
        Schema::dropIfExists('ecommerce_exhibition_images');
    }
};

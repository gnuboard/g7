<?php

namespace Tests\Unit\Support\ApiDoc;

use App\Support\ApiDoc\ResponseSchemaInferrer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 키가 데이터 값(주문번호·ID)인 맵 응답의 필드 추론 회귀 시험.
 */
class ResponseSchemaDataKeyedMapTest extends TestCase
{
    /**
     * 주문번호를 키로 쓰는 맵은 키 자리 한 행으로 적는다 — 키마다 행을 내면 실측 데이터만큼 표가 늘어난다.
     *
     * @scenario stage=response_inference
     *
     * @effects data_keyed_map_single_row
     *
     * @return void 반환값 없음
     */
    #[Test]
    public function 데이터를_키로_쓰는_맵은_키_자리_한_행으로_적는다(): void
    {
        $inferrer = new ResponseSchemaInferrer;

        $map = $inferrer->infer(['success' => true, 'data' => [
            '20260619-1358556131' => true,
            '20261217-1621092727' => true,
        ]]);

        $this->assertSame('object', $map['shape']);
        $this->assertCount(1, $map['fields']);
        $this->assertSame('{키}', $map['fields'][0]['name']);
        $this->assertSame('boolean', $map['fields'][0]['type']);

        // 이름 꼴 키(점·하이픈 포함)를 가진 객체는 지금처럼 필드마다 행을 낸다.
        $object = $inferrer->infer(['success' => true, 'data' => ['general.site_name' => 'a', 'sirsoft-board' => 'b']]);
        $this->assertSame(['general.site_name', 'sirsoft-board'], array_column($object['fields'], 'name'));
    }
}

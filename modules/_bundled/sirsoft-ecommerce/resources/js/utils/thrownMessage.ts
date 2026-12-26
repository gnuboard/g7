/**
 * 오류 객체의 `message` 중 사용자에게 보여도 되는 것만 돌려줍니다.
 *
 * 우리 코드는 서버가 준 문구를 `new Error(response.message)` 로 던지므로 그 문구는 쓴다. 통신 라이브러리가 만든
 * 오류의 `message` 는 「Network Error」·「Request failed with status code 502」 같은 영문 내부 문자열이라 쓰지 않는다 —
 * 부르는 쪽이 가진 번역된 기본 문구로 넘긴다.
 *
 * @param error catch 로 받은 오류
 * @returns 보여도 되는 문구 (없으면 undefined)
 */
export function thrownMessage(error: any): string | undefined {
    const fromTransport = error?.isAxiosError === true
        || error?.code === 'ERR_NETWORK'
        || error?.code === 'ECONNABORTED'
        || error instanceof TypeError;

    if (fromTransport) return undefined;

    return typeof error?.message === 'string' && error.message !== '' ? error.message : undefined;
}

/**
 * 요청 실패를 사용자에게 보일 문구로 바꿉니다.
 *
 * 서버가 준 문구 → 연결이 끊겼을 때의 공용 안내 → 우리 코드가 던진 문구 → 기본 문구 순서다. 통신 라이브러리의
 * `error.message`(「Network Error」·「Request failed with status code 422」)는 영문 내부 문자열이라 쓰지 않는다.
 *
 * @param error catch 로 받은 오류
 * @param fallback 번역된 기본 문구
 * @returns 화면에 보일 문구
 */
export declare function requestErrorMessage(error: unknown, fallback: string): string;

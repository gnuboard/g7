/**
 * 주소(`?id=…`)로 연 패널이 늦게 도착한 항목으로 운영자의 새 선택을 덮지 않게 합니다.
 *
 * 목록이나 단건 응답을 기다리는 동안 운영자가 다른 항목을 고르거나(주소의 id 가 바뀐다) 등록을 누르거나
 * (패널이 `create` 로 바뀐다) 다른 화면으로 떠날 수 있다. 그 뒤에 도착한 항목은 버린다.
 *
 * @return 처음 잡은 상태에서 운영자가 움직였으면 true 를 주는 함수
 */
export function watchPanelSelection(): () => boolean {
    const idOf = () => new URLSearchParams(window.location.search).get('id');
    const modeOf = () => (window as any).G7Core?.state?.get?.()?.panelMode;

    // base-path:allow 앞뒤 주소가 같은지만 견주므로 접두사가 있어도 결과가 같다
    const path = window.location.pathname;
    const id = idOf();
    const mode = modeOf();

    return () =>
        // base-path:allow 앞뒤 주소가 같은지만 견주므로 접두사가 있어도 결과가 같다
        window.location.pathname !== path
        || idOf() !== id
        || (modeOf() === 'create' && mode !== 'create');
}

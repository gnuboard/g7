/**
 * 목록-편집 패널 화면에서 첫 쪽 목록에 없는 항목을 단건으로 받습니다.
 *
 * 목록 데이터소스는 한 쪽(20건)만 들고 있어, 뒤쪽 항목의 주소(`?id=…`)를 새로고침하거나 새 탭으로 열면
 * 목록에서 찾지 못해 패널이 비어 있었다.
 *
 * @param resource 관리자 API 자원 이름 (예: `brands`)
 * @param id 항목 ID
 * @return 항목, 없거나 볼 수 없으면 null
 */
export async function fetchPanelItem(resource: string, id: number): Promise<any | null> {
    const api = (window as any).G7Core?.api;
    if (typeof api?.get !== 'function' || !Number.isInteger(id) || id <= 0) {
        return null;
    }

    try {
        const response = await api.get(`/api/modules/sirsoft-ecommerce/admin/${resource}/${id}`);
        const item = response?.data;

        return item?.id === id ? item : null;
    } catch {
        return null;
    }
}

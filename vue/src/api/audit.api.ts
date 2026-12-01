import { mintApi } from './api'

export interface AuditEntry {
    id: string
    field_name: string
    field_label: string
    data_type: string
    before: string | null
    after: string | null
    before_display: string | null
    after_display: string | null
    created_by: string | null
    created_by_name: string
    date_created: string
}

export interface AuditResponse {
    items: AuditEntry[]
    total: number
    page: number
    paginate_by: number
}

export type AuditSortKey = 'date_created' | 'field_name' | 'created_by'

class AuditApi {
    /** `page` is 1-based, as in the API. */
    public async fetchAudit(
        module: string,
        recordId: string,
        params: { page: number; paginateBy: number; sortBy: AuditSortKey; sortOrder: 'asc' | 'desc' },
        signal?: AbortSignal,
    ) {
        return await mintApi.get<AuditResponse>(`${module}/${recordId}/audit`, {
            validateStatus: () => true,
            params: {
                page: params.page,
                paginate_by: params.paginateBy,
                sort_by: params.sortBy,
                sort_order: params.sortOrder,
            },
            signal,
        })
    }
}

export const auditApi = new AuditApi()

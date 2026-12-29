export type StockStatusState = 'active' | 'inactive';

export type StockStatusBulkAction = 'activate' | 'deactivate' | 'delete';

export interface StockStatusRecord {
    id: number;
    status_code: string;
    status_name: string;
    description: string | null;
    status_color: string;
    display_order: number;
    status: StockStatusState;
    available_for_production: boolean;
    available_for_stock_issue: boolean;
    available_for_transfer: boolean;
    available_for_dispatch: boolean;
    allow_stock_reservation: boolean;
    requires_quality_inspection: boolean;
    requires_approval_to_release: boolean;
    allow_stock_adjustment: boolean;
    remarks: string | null;
    created_by: number | null;
    updated_by: number | null;
    creator_name: string | null;
    updater_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
    updated_at: string | null;
    updated_at_formatted: string | null;
}

export interface StockStatusActivityLog {
    id: number;
    stock_status_id: number;
    action: string;
    description: string;
    metadata: Record<string, unknown> | null;
    performer_name: string;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface StockStatusSummary {
    total: number;
    active: number;
    inactive: number;
    production_ready: number;
    inspection_required: number;
}

export interface StockStatusFiltersState {
    search: string;
    status: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface PaginatedStockStatuses {
    data: StockStatusRecord[];
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        path: string;
        per_page: number;
        to: number | null;
        total: number;
        links: Array<{
            url: string | null;
            label: string;
            active: boolean;
        }>;
    };
}

export type ItemTypeStatus = 'active' | 'inactive';

export type ItemTypeBulkAction = 'activate' | 'deactivate' | 'delete';

export interface ItemTypeRecord {
    id: number;
    item_type_code: string;
    item_type_name: string;
    system_key: string | null;
    description: string | null;
    status_color: string;
    display_order: number;
    status: ItemTypeStatus;
    maintain_stock: boolean;
    allow_purchase: boolean;
    allow_production: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_stock_adjustment: boolean;
    allow_negative_stock: boolean;
    track_batch_lot: boolean;
    track_serial_number: boolean;
    can_be_used_as_bom_component: boolean;
    can_be_produced: boolean;
    can_be_used_in_production: boolean;
    can_be_dispatched: boolean;
    linked_items_count: number;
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

export interface ItemTypeActivityLog {
    id: number;
    item_type_id: number;
    action: string;
    description: string;
    metadata: Record<string, unknown> | null;
    performer_name: string;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface ItemTypeSummary {
    total: number;
    active: number;
    inactive: number;
    stock_maintained: number;
    production_enabled: number;
}

export interface ItemTypeFiltersState {
    search: string;
    status: string;
    maintain_stock: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface PaginatedItemTypes {
    data: ItemTypeRecord[];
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

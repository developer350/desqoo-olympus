import type { PaginationLinkItem } from '@/types/item-categories';

export type WarehouseStatus = 'active' | 'inactive';

export type WarehouseBulkAction = 'activate' | 'deactivate' | 'delete';

export type WarehouseTypeValue =
    | 'raw_material'
    | 'component'
    | 'work_in_progress'
    | 'finished_goods'
    | 'packing_material'
    | 'spare_parts'
    | 'scrap'
    | 'general';

export interface WarehouseTypeOption {
    value: WarehouseTypeValue | string;
    label: string;
}

export interface WarehouseSummary {
    total: number;
    active: number;
    inactive: number;
    stored_items: number;
}

export interface WarehouseFiltersState {
    search: string;
    warehouse_type: string;
    status: string;
    sort: string;
    direction: string;
    per_page: number;
}

export interface WarehouseRecord {
    id: number;
    warehouse_code: string;
    warehouse_name: string;
    warehouse_type: WarehouseTypeValue | string;
    warehouse_type_label: string;
    description: string | null;
    address_line_1: string | null;
    address_line_2: string | null;
    country: string | null;
    state: string | null;
    district: string | null;
    city: string | null;
    pin_code: string | null;
    formatted_address: string;
    contact_person: string | null;
    contact_number: string | null;
    email: string | null;
    allow_stock_receipt: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_production_issue: boolean;
    allow_finished_goods_storage: boolean;
    allow_negative_stock: boolean;
    is_default: boolean;
    track_storage_locations: boolean;
    track_rack_shelf_bin: boolean;
    display_order: number;
    remarks: string | null;
    status: WarehouseStatus;
    storage_locations_count: number;
    racks_count: number;
    linked_records_count: number;
    has_dependencies: boolean;
    created_by: number | null;
    updated_by: number | null;
    creator_name: string | null;
    updater_name: string | null;
    created_at: string | null;
    updated_at: string | null;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
    can: {
        view: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

export interface WarehouseStorageLocationRecord {
    id: number;
    warehouse_id: number;
    location_code: string;
    location_name: string;
    location_type: string;
    description: string | null;
    display_order: number;
    status: WarehouseStatus;
    racks_count: number;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
}

export interface WarehouseRackRecord {
    id: number;
    warehouse_id: number;
    storage_location_id: number | null;
    storage_location?: {
        id: number;
        location_code: string;
        location_name: string;
        status: WarehouseStatus;
    } | null;
    rack_code: string;
    rack_name: string;
    rack_type: string;
    aisle: string | null;
    shelf_count: number;
    bin_count: number;
    description: string | null;
    display_order: number;
    status: WarehouseStatus;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
}

export interface WarehouseActivityLogRecord {
    id: number;
    warehouse_id: number;
    action: string;
    description: string;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    performed_by: number | null;
    performer_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface PaginatedWarehouses {
    data: WarehouseRecord[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        links: PaginationLinkItem[];
        path: string;
        per_page: number;
        to: number | null;
        total: number;
    };
}

export interface WarehouseImportPreviewRow {
    row_number: number;
    warehouse_code: string;
    warehouse_name: string;
    warehouse_type: string;
    city: string;
    status: string;
    is_valid: boolean;
    errors: string[];
}

export interface WarehouseImportPreviewResponse {
    import_token: string;
    expires_at: string;
    total_rows: number;
    valid_count: number;
    invalid_count: number;
    rows: WarehouseImportPreviewRow[];
}

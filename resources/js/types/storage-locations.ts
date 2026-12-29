export type StorageLocationStatus = 'active' | 'inactive';

export type StorageLocationBulkAction = 'activate' | 'deactivate' | 'delete';

export interface StorageLocationTypeOption {
    value: string;
    label: string;
    restricted_flags: string[];
    restriction_hint: string | null;
}

export interface StorageLocationWarehouseRef {
    id: number;
    warehouse_code: string;
    warehouse_name: string;
    status: string;
}

export interface StorageLocationParentRef {
    id: number;
    warehouse_id?: number;
    location_code: string;
    location_name: string;
    status: string;
}

export interface StorageLocationUnitRef {
    id: number;
    unit_code: string;
    unit_name: string;
    unit_symbol: string;
}

export interface StorageLocationRecord {
    id: number;
    location_code: string;
    location_name: string;
    warehouse_id: number;
    warehouse?: StorageLocationWarehouseRef | null;
    parent_location_id: number | null;
    parent?: StorageLocationParentRef | null;
    location_type: string;
    location_type_label: string;
    description: string | null;
    zone_code: string | null;
    aisle: string | null;
    row: string | null;
    area_name: string | null;
    location_barcode: string | null;
    qr_code: string;
    qr_code_svg_uri: string;
    allow_stock_receipt: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_production_issue: boolean;
    allow_finished_goods: boolean;
    allow_mixed_items: boolean;
    capacity_tracking: boolean;
    maximum_capacity: string | null;
    capacity_unit_id: number | null;
    capacity_unit?: StorageLocationUnitRef | null;
    display_order: number;
    remarks: string | null;
    status: StorageLocationStatus;
    racks_count: number;
    children_count: number;
    items_count: number;
    created_by?: { id: number; name: string; email: string } | null;
    updated_by?: { id: number; name: string; email: string } | null;
    created_at: string | null;
    created_at_formatted: string | null;
    updated_at: string | null;
    updated_at_formatted: string | null;
    can: {
        view: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

export interface StorageLocationSummary {
    total: number;
    active: number;
    inactive: number;
    occupied: number;
}

export interface StorageLocationFiltersState {
    search: string;
    warehouse_id: string;
    location_type: string;
    status: string;
    parent_location_id: string;
    zone_code: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface PaginatedStorageLocations {
    data: StorageLocationRecord[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
}

export interface StorageLocationActivityLog {
    id: number;
    storage_location_id: number;
    action: string;
    description: string;
    metadata: Record<string, unknown> | null;
    performer_name: string;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface StorageLocationCapacityOverview {
    capacity_tracking: boolean;
    maximum_capacity: string | null;
    capacity_unit: StorageLocationUnitRef | null;
    current_utilization: number;
    available_capacity: number | null;
    utilization_percent: number | null;
    has_inventory_module: boolean;
}

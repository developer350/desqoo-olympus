export type RackStatus = 'active' | 'inactive';

export type RackBulkAction = 'activate' | 'deactivate' | 'delete';

export interface RackTypeOption {
    value: string;
    label: string;
}

export interface RackWarehouseRef {
    id: number;
    warehouse_code: string;
    warehouse_name: string;
    status: string;
}

export interface RackStorageLocationRef {
    id: number;
    warehouse_id?: number;
    location_code: string;
    location_name: string;
    zone_code?: string | null;
    aisle?: string | null;
    row?: string | null;
    status: string;
}

export interface RackUnitRef {
    id: number;
    unit_code: string;
    unit_name: string;
    unit_symbol: string;
}

export interface RackRecord {
    id: number;
    rack_code: string;
    rack_name: string;
    warehouse_id: number;
    warehouse?: RackWarehouseRef | null;
    master_storage_location_id: number | null;
    storage_location?: RackStorageLocationRef | null;
    rack_type: string;
    rack_type_label: string;
    description: string | null;
    zone_code: string | null;
    aisle: string | null;
    row: string | null;
    rack_number: string | null;
    shelf_count: number;
    bin_count: number;
    shelves_count: number;
    bins_count: number;
    capacity_tracking: boolean;
    maximum_capacity: string | null;
    capacity_unit_id: number | null;
    capacity_unit?: RackUnitRef | null;
    max_weight_per_shelf: string | null;
    display_order: number;
    remarks: string | null;
    status: RackStatus;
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

export interface RackShelfRecord {
    id: number;
    rack_id: number;
    shelf_code: string;
    shelf_name: string;
    level_number: number;
    max_weight: string | null;
    max_capacity: string | null;
    description: string | null;
    display_order: number;
    status: RackStatus;
    bins_count: number;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
}

export interface RackBinRecord {
    id: number;
    rack_id: number;
    shelf_id: number | null;
    shelf?: {
        id: number;
        shelf_code: string;
        shelf_name: string;
        level_number: number;
    } | null;
    bin_code: string;
    bin_name: string;
    bin_barcode: string | null;
    max_capacity: string | null;
    description: string | null;
    display_order: number;
    status: RackStatus;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
}

export interface RackSummary {
    total: number;
    active: number;
    inactive: number;
    warehouses_with_racks: number;
}

export interface RackFiltersState {
    search: string;
    warehouse_id: string;
    storage_location_id: string;
    rack_type: string;
    zone_code: string;
    status: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface PaginatedRacks {
    data: RackRecord[];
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

export interface RackActivityLog {
    id: number;
    rack_id: number;
    action: string;
    description: string;
    metadata: Record<string, unknown> | null;
    performer_name: string;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface RackCapacityOverview {
    capacity_tracking: boolean;
    maximum_capacity: string | null;
    max_weight_per_shelf: string | null;
    capacity_unit: RackUnitRef | null;
    current_utilization: number;
    available_capacity: number | null;
    utilization_percent: number | null;
    configured_shelves_count: number;
    configured_bins_count: number;
    has_inventory_module: boolean;
}

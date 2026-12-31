export type SerialLifecycleStatusValue =
    | 'created'
    | 'awaiting_receipt'
    | 'available'
    | 'reserved'
    | 'in_production'
    | 'under_inspection'
    | 'in_transit'
    | 'dispatched'
    | 'sold'
    | 'returned'
    | 'under_repair'
    | 'damaged'
    | 'scrapped';

export interface SerialLifecycleStatusOption {
    value: SerialLifecycleStatusValue;
    label: string;
}

export interface SerialNumberRecord {
    id: number;
    serial_code: string | null;
    serial_number: string;
    item_id: number;
    internal_reference: string | null;
    description: string | null;
    remarks: string | null;
    lifecycle_status: SerialLifecycleStatusValue;
    lifecycle_status_label: string;
    is_transaction_controlled: boolean;
    is_terminal: boolean;
    allowed_manual_transitions: SerialLifecycleStatusOption[];
    selectable_for_transaction: boolean;
    has_linked_history: boolean;

    item_code: string | null;
    item_name: string | null;
    item_status: string | null;
    item_track_serial_number: boolean;
    item_category_name: string | null;
    item_category_code: string | null;
    item_type_name: string | null;
    item_type_code: string | null;
    stock_uom_name: string | null;
    stock_uom_symbol: string | null;
    stock_uom_code: string | null;

    warehouse_id: number | null;
    warehouse_name: string | null;
    warehouse_code: string | null;
    storage_location_id: number | null;
    storage_location_name: string | null;
    storage_location_code: string | null;
    rack_id: number | null;
    rack_name: string | null;
    rack_code: string | null;
    stock_status_id: number | null;
    stock_status_name: string | null;
    stock_status_code: string | null;
    stock_status_color: string | null;
    current_quantity: string;

    created_by: number | null;
    updated_by: number | null;
    creator_name: string | null;
    updater_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
    updated_at: string | null;
    updated_at_formatted: string | null;
}

export interface SerialNumberFiltersState {
    search: string;
    item_id: string;
    warehouse_id: string;
    storage_location_id: string;
    lifecycle_status: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface SerialNumberSummary {
    total: number;
    available: number;
    reserved: number;
    in_production: number;
    dispatched: number;
    damaged: number;
}

export type SerialNumberBulkAction = 'delete';

export interface PaginatedSerialNumbers {
    data: SerialNumberRecord[];
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}

export interface SerialNumberFormOptions {
    items: Array<{
        id: number;
        item_code: string;
        item_name: string;
        status: string;
        category_name: string | null;
        item_type_name: string | null;
        stock_uom_name: string | null;
        stock_uom_symbol: string | null;
        default_warehouse_id: number | null;
        default_storage_location_id: number | null;
        default_rack_id: number | null;
        default_stock_status_id: number | null;
    }>;
    warehouses: Array<{
        id: number;
        warehouse_code: string;
        warehouse_name: string;
        status: string;
    }>;
    storageLocations: Array<{
        id: number;
        warehouse_id: number;
        location_code: string;
        location_name: string;
        status: string;
    }>;
    racks: Array<{
        id: number;
        warehouse_id: number;
        master_storage_location_id: number | null;
        rack_code: string;
        rack_name: string;
        status: string;
    }>;
    stockStatuses: Array<{
        id: number;
        status_code: string;
        status_name: string;
        status_color: string | null;
        status: string;
    }>;
    initialLifecycleOptions: SerialLifecycleStatusOption[];
}

export interface SerialNumberStatusHistoryRecord {
    id: number;
    from_lifecycle_status: string | null;
    from_lifecycle_status_label: string | null;
    to_lifecycle_status: string;
    to_lifecycle_status_label: string;
    from_warehouse_name: string | null;
    to_warehouse_name: string | null;
    from_storage_location_name: string | null;
    to_storage_location_name: string | null;
    from_rack_name: string | null;
    to_rack_name: string | null;
    from_stock_status_name: string | null;
    to_stock_status_name: string | null;
    reason: string | null;
    remarks: string | null;
    reference_type: string | null;
    reference_id: number | null;
    changer_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface SerialNumberAttachmentRecord {
    id: number;
    serial_number_id: number;
    file_name: string;
    mime_type: string | null;
    file_size: number;
    uploader_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
    download_url: string;
}

export interface SerialNumberActivityLogRecord {
    id: number;
    action: string;
    description: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    performer_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
}

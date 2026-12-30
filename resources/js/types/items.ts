export type ItemStatus = 'active' | 'inactive';

export type ItemBulkAction = 'activate' | 'deactivate' | 'delete';

export interface ItemRecord {
    id: number;
    item_code: string;
    item_name: string;
    short_name: string | null;
    description: string | null;
    item_category_id: number;
    category_name: string | null;
    category_code: string | null;
    item_type_id: number;
    item_type_name: string | null;
    item_type_code: string | null;
    item_type_color: string | null;
    item_image: string | null;
    image_url: string | null;
    internal_reference: string | null;
    hsn_code: string | null;
    display_order: number;
    remarks: string | null;
    status: ItemStatus;

    // Unit Configuration
    stock_uom_id: number | null;
    stock_uom_name: string | null;
    stock_uom_symbol: string | null;
    stock_uom_code: string | null;
    purchase_uom_id: number | null;
    purchase_uom_name: string | null;
    purchase_uom_symbol: string | null;
    production_uom_id: number | null;
    production_uom_name: string | null;
    production_uom_symbol: string | null;
    sales_uom_id: number | null;
    sales_uom_name: string | null;
    sales_uom_symbol: string | null;
    allow_decimal_quantity: boolean;
    decimal_precision: number;

    // Inventory Configuration
    maintain_stock: boolean;
    allow_purchase: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_stock_adjustment: boolean;
    allow_negative_stock: boolean;
    track_batch_lot: boolean;
    track_serial_number: boolean;
    default_stock_status_id: number | null;
    default_stock_status_name: string | null;
    default_stock_status_color: string | null;

    // Purchase Configuration
    minimum_purchase_quantity: string | null;
    minimum_order_quantity: string | null;
    lead_time_days: number | null;
    preferred_supplier_id: number | null;
    purchase_description: string | null;

    // Production Configuration (No BOM fields)
    can_be_produced: boolean;
    can_be_used_in_production: boolean;
    production_issue_allowed: boolean;
    production_description: string | null;

    // Stock Control
    minimum_stock_level: string | null;
    maximum_stock_level: string | null;
    reorder_level: string | null;
    reorder_quantity: string | null;
    safety_stock: string | null;
    default_warehouse_id: number | null;
    default_warehouse_name: string | null;
    default_warehouse_code: string | null;
    default_storage_location_id: number | null;
    default_storage_location_name: string | null;
    default_storage_location_code: string | null;
    default_rack_id: number | null;
    default_rack_name: string | null;
    default_rack_code: string | null;

    current_stock: string | null;

    created_by: number | null;
    updated_by: number | null;
    creator_name: string | null;
    updater_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
    updated_at: string | null;
    updated_at_formatted: string | null;
}

export interface ItemAttachmentRecord {
    id: number;
    item_id: number;
    document_type: string;
    title: string | null;
    file_name: string;
    mime_type: string | null;
    file_size: number;
    remarks: string | null;
    uploaded_by: number | null;
    uploader_name: string | null;
    download_url: string;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface ItemActivityLogRecord {
    id: number;
    item_id: number;
    action: string;
    description: string;
    metadata: Record<string, unknown>;
    performed_by: number | null;
    performer_name: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
}

export interface ItemStockOverview {
    integrated: boolean;
    total_stock: string;
    available_stock: string;
    reserved_stock: string;
    quality_hold_stock: string;
    rejected_stock: string;
    damaged_stock: string;
    warehouses: Array<Record<string, unknown>>;
    locations: Array<Record<string, unknown>>;
}

export interface ItemSummary {
    total: number;
    active: number;
    raw_materials: number;
    components: number;
    finished_goods: number;
    batch_tracked: number;
}

export interface ItemFiltersState {
    search: string;
    item_category_id: string;
    item_type_id: string;
    stock_uom_id: string;
    status: string;
    track_batch_lot: string;
    track_serial_number: string;
    stock_availability: string;
    allow_purchase: string;
    production_allowed: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
}

export interface PaginatedItems {
    data: ItemRecord[];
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

export interface ItemFormOptions {
    categories: Array<{
        id: number;
        category_code: string;
        category_name: string;
        default_item_type: string | null;
        default_unit_id: number | null;
        status: string;
    }>;
    itemTypes: Array<{
        id: number;
        item_type_code: string;
        item_type_name: string;
        system_key: string | null;
        status_color: string;
        status: string;
        maintain_stock: boolean;
        allow_purchase: boolean;
        allow_production: boolean;
        allow_stock_issue: boolean;
        allow_stock_transfer: boolean;
        allow_stock_adjustment: boolean;
        allow_negative_stock: boolean;
        track_batch_lot: boolean;
        track_serial_number: boolean;
        can_be_produced: boolean;
        can_be_used_in_production: boolean;
        can_be_dispatched: boolean;
    }>;
    uoms: Array<{
        id: number;
        unit_code: string;
        unit_name: string;
        unit_symbol: string;
        allow_decimal_quantity: boolean;
        decimal_precision: number;
        status: string;
    }>;
    stockStatuses: Array<{
        id: number;
        status_code: string;
        status_name: string;
        status_color: string;
        status: string;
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
}

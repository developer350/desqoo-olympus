export type CategoryStatus = 'active' | 'inactive';

export type ItemCategoryBulkAction = 'activate' | 'deactivate' | 'delete';

export interface ItemTypeOption {
    value: string;
    label: string;
}

export interface ParentCategoryOption {
    id: number;
    category_code: string;
    category_name: string;
    category_level: number;
    full_path: string;
}

export interface UnitOption {
    id: number;
    name: string;
    code?: string | null;
    unit_symbol?: string | null;
    category_name?: string | null;
    status?: CategoryStatus;
}

export interface DefaultUnitSummary {
    id: number;
    unit_code: string;
    unit_name: string;
    unit_symbol: string;
    status: CategoryStatus;
}

export interface ItemCategorySummary {
    total: number;
    active: number;
    inactive: number;
    parents: number;
    subcategories: number;
}

export interface ItemCategoryFiltersState {
    search: string;
    parent_id: string;
    default_item_type: string;
    status: string;
    sort: string;
    direction: string;
    per_page: number;
    view: 'table' | 'tree';
}

export interface ItemCategoryParentSummary {
    id: number;
    category_code: string;
    category_name: string;
    status: CategoryStatus;
}

export interface ItemCategoryRecord {
    id: number;
    category_code: string;
    category_name: string;
    parent_id: number | null;
    parent: ItemCategoryParentSummary | null;
    full_path: string;
    description: string | null;
    category_image: string | null;
    image_url: string | null;
    default_item_type: string | null;
    default_item_type_label: string | null;
    default_unit_id: number | null;
    default_unit?: DefaultUnitSummary | null;
    track_inventory: boolean;
    allow_batch_tracking: boolean;
    allow_serial_tracking: boolean;
    allow_variants: boolean;
    category_level: number;
    display_order: number;
    remarks: string | null;
    status: CategoryStatus;
    children_count: number;
    active_children_count: number;
    items_count: number;
    has_dependencies: boolean;
    created_by: number | null;
    updated_by: number | null;
    creator_name: string | null;
    updater_name: string | null;
    created_at: string | null;
    updated_at: string | null;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
    children?: ItemCategoryRecord[];
    can: {
        view: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

export interface PaginationLinkItem {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedItemCategories {
    data: ItemCategoryRecord[];
    links?: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
        links?: PaginationLinkItem[];
    };
}

export interface ImportPreviewRow {
    row_number: number;
    valid: boolean;
    errors: string[];
    data: {
        category_code: string | null;
        category_name: string;
        parent_code: string | null;
        description: string | null;
        default_item_type: string | null;
        track_inventory: boolean;
        allow_batch_tracking: boolean;
        allow_serial_tracking: boolean;
        allow_variants: boolean;
        display_order: number;
        remarks: string | null;
        status: CategoryStatus;
    };
}

export interface ImportPreviewResponse {
    import_token: string;
    expires_at: string;
    total_rows: number;
    valid_count: number;
    invalid_count: number;
    rows: ImportPreviewRow[];
}

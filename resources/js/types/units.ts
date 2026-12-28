import type { PaginationLinkItem } from '@/types/item-categories';

export type UnitStatus = 'active' | 'inactive';

export type UnitBulkAction = 'activate' | 'deactivate' | 'delete';

export interface UnitCategoryOption {
    id: number;
    category_code: string;
    category_name: string;
    allows_standard_conversion: boolean;
    status: UnitStatus;
}

export interface UnitCategoryRecord {
    id: number;
    category_code: string;
    category_name: string;
    description: string | null;
    allows_standard_conversion: boolean;
    display_order: number;
    status: UnitStatus;
    units_count: number;
    active_units_count: number;
    has_dependencies: boolean;
    created_at_formatted: string | null;
    updated_at_formatted: string | null;
    can: {
        view: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

export interface BaseUnitOption {
    id: number;
    unit_code: string;
    unit_name: string;
    unit_symbol: string;
}

export interface UnitSummary {
    total: number;
    active: number;
    inactive: number;
    base_units: number;
}

export interface UnitFiltersState {
    search: string;
    unit_type: 'all' | 'base' | 'derived';
    status: string;
    sort: string;
    direction: string;
    per_page: number;
}

export interface UnitRecord {
    id: number;
    unit_code: string;
    unit_name: string;
    unit_symbol: string;
    is_base_unit: boolean;
    base_unit_id: number | null;
    base_unit: {
        id: number;
        unit_code: string;
        unit_name: string;
        unit_symbol: string;
        status: UnitStatus;
    } | null;
    conversion_factor: string;
    conversion_factor_raw: string;
    is_variable_factor: boolean;
    decimal_precision: number;
    allow_decimal_quantity: boolean;
    display_order: number;
    description: string | null;
    remarks: string | null;
    status: UnitStatus;
    derived_units_count: number;
    item_categories_count: number;
    linked_items_count: number;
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

export interface PaginatedUnits {
    data: UnitRecord[];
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

export interface UnitImportPreviewRow {
    row_number: number;
    valid: boolean;
    errors: string[];
    data: {
        unit_code: string | null;
        unit_name: string;
        unit_symbol: string;
        is_base_unit: boolean;
        base_unit_ref: string | null;
        base_unit_label: string | null;
        conversion_factor: string;
        is_variable_factor: boolean;
        allow_decimal_quantity: boolean;
        decimal_precision: number;
        display_order: number;
        description: string | null;
        remarks: string | null;
        status: UnitStatus;
    };
}

export interface UnitImportPreviewResponse {
    import_token: string;
    expires_at: string;
    total_rows: number;
    valid_count: number;
    invalid_count: number;
    rows: UnitImportPreviewRow[];
}

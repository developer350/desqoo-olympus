export type NavIconKey =
    | 'dashboard'
    | 'production-orders'
    | 'pre-production'
    | 'cutting-optimisation'
    | 'off-cut-management'
    | 'production-planning'
    | 'production-scheduling'
    | 'shop-floor'
    | 'quality-control'
    | 'packing-labelling'
    | 'production-inventory'
    | 'production-reports'
    | 'masters'
    | 'machine-maintenance'
    | 'user-management';

export interface ImplementedNavigationItem {
    id: string;
    label: string;
    icon: NavIconKey;
    implemented: true;
    route: string;
    matchPrefix?: string;
    requiredPermission?: string;
    children?: NavigationItem[];
}

export interface PlaceholderNavigationItem {
    id: string;
    label: string;
    icon: NavIconKey;
    implemented: false;
    badge?: string;
    requiredPermission?: string;
    children?: NavigationItem[];
}

export interface GroupNavigationItem {
    id: string;
    label: string;
    icon: NavIconKey;
    implemented: 'group';
    matchPrefix?: string;
    requiredPermission?: string;
    children: NavigationItem[];
}

export type NavigationItem =
    | ImplementedNavigationItem
    | PlaceholderNavigationItem
    | GroupNavigationItem;

export interface NavigationGroup {
    id: string;
    label: string;
    items: NavigationItem[];
}

export interface BreadcrumbItem {
    label: string;
    href?: string;
}

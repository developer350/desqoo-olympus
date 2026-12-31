import { routes } from '@/lib/routes';
import type { NavigationGroup, NavigationItem } from '@/types/navigation';

export const NAVIGATION_GROUPS: NavigationGroup[] = [
    {
        id: 'main',
        label: 'Main',
        items: [
            {
                id: 'dashboard',
                label: 'Dashboard',
                icon: 'dashboard',
                implemented: true,
                route: routes.dashboard,
            },
        ],
    },
    {
        id: 'production',
        label: 'Production',
        items: [
            {
                id: 'production-orders',
                label: 'Production Orders',
                icon: 'production-orders',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'pre-production',
                label: 'Pre-Production',
                icon: 'pre-production',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'cutting-optimisation',
                label: 'Cutting Optimisation',
                icon: 'cutting-optimisation',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'off-cut-management',
                label: 'Off-Cut Management',
                icon: 'off-cut-management',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'production-planning',
                label: 'Production Planning',
                icon: 'production-planning',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'production-scheduling',
                label: 'Production Scheduling',
                icon: 'production-scheduling',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'shop-floor',
                label: 'Shop Floor',
                icon: 'shop-floor',
                implemented: false,
                badge: 'Soon',
            },
        ],
    },
    {
        id: 'quality-packing',
        label: 'Quality & Packing',
        items: [
            {
                id: 'quality-control',
                label: 'Quality Control',
                icon: 'quality-control',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'packing-labelling',
                label: 'Packing & Labelling',
                icon: 'packing-labelling',
                implemented: false,
                badge: 'Soon',
            },
        ],
    },
    {
        id: 'inventory',
        label: 'Inventory',
        items: [
            {
                id: 'inventory-items',
                label: 'Items',
                icon: 'production-inventory',
                implemented: true,
                route: routes.items,
                matchPrefix: '/masters/items',
                requiredPermission: 'items.view',
            },
            {
                id: 'production-inventory',
                label: 'Production Inventory',
                icon: 'production-inventory',
                implemented: false,
                badge: 'Soon',
            },
        ],
    },
    {
        id: 'analytics',
        label: 'Analytics',
        items: [
            {
                id: 'production-reports',
                label: 'Production Reports',
                icon: 'production-reports',
                implemented: false,
                badge: 'Soon',
            },
        ],
    },
    {
        id: 'configuration',
        label: 'Configuration',
        items: [
            {
                id: 'masters',
                label: 'Masters',
                icon: 'masters',
                implemented: 'group',
                matchPrefix: '/masters',
                children: [
                    {
                        id: 'item-category-master',
                        label: 'Item Category Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.itemCategories,
                        matchPrefix: '/masters/item-categories',
                        requiredPermission: 'item_categories.view',
                    },
                    {
                        id: 'item-type-master',
                        label: 'Item Type Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.itemTypes,
                        matchPrefix: '/masters/item-types',
                        requiredPermission: 'item_types.view',
                    },
                    {
                        id: 'unit-of-measurement',
                        label: 'Unit of Measurement',
                        icon: 'masters',
                        implemented: true,
                        route: routes.units,
                        matchPrefix: '/masters/units',
                        requiredPermission: 'units.view',
                    },
                    {
                        id: 'warehouse-master',
                        label: 'Warehouse / Store Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.warehouses,
                        matchPrefix: '/masters/warehouses',
                        requiredPermission: 'warehouses.view',
                    },
                    {
                        id: 'storage-location-master',
                        label: 'Storage Location Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.storageLocations,
                        matchPrefix: '/masters/storage-locations',
                        requiredPermission: 'storage_locations.view',
                    },
                    {
                        id: 'rack-management-master',
                        label: 'Rack Management Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.racks,
                        matchPrefix: '/masters/racks',
                        requiredPermission: 'racks.view',
                    },
                    {
                        id: 'stock-status-master',
                        label: 'Stock Status Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.stockStatuses,
                        matchPrefix: '/masters/stock-statuses',
                        requiredPermission: 'stock_statuses.view',
                    },
                    {
                        id: 'serial-number-master',
                        label: 'Serial Number Master',
                        icon: 'masters',
                        implemented: true,
                        route: routes.serialNumbers,
                        matchPrefix: '/masters/serial-numbers',
                        requiredPermission: 'serial_numbers.view',
                    },
                    {
                        id: 'machine-master',
                        label: 'Machine Master',
                        icon: 'masters',
                        implemented: false,
                        badge: 'Soon',
                    },
                    {
                        id: 'shift-master',
                        label: 'Shift Master',
                        icon: 'masters',
                        implemented: false,
                        badge: 'Soon',
                    },
                    {
                        id: 'vendor-master',
                        label: 'Vendor / Supplier Master',
                        icon: 'masters',
                        implemented: false,
                        badge: 'Soon',
                    },
                ],
            },
            {
                id: 'machine-maintenance',
                label: 'Machine Maintenance',
                icon: 'machine-maintenance',
                implemented: false,
                badge: 'Soon',
            },
            {
                id: 'user-management',
                label: 'User Management',
                icon: 'user-management',
                implemented: true,
                route: routes.users,
                requiredPermission: 'users.view',
            },
        ],
    },
];

function normalizePath(url: string): string {
    const stripped = url.split('?')[0]?.split('#')[0] ?? '';
    if (stripped.length > 1 && stripped.endsWith('/')) {
        return stripped.slice(0, -1);
    }
    return stripped || '/';
}

export function isNavigationItemActive(
    item: NavigationItem,
    currentUrl: string
): boolean {
    if (item.implemented === 'group') {
        return item.children.some((child) =>
            isNavigationItemActive(child, currentUrl)
        );
    }

    if (!item.implemented) {
        return false;
    }

    const currentPath = normalizePath(currentUrl);
    const targetPath = normalizePath(item.matchPrefix ?? item.route);

    if (currentPath === targetPath) {
        return true;
    }

    return targetPath !== '/' && currentPath.startsWith(`${targetPath}/`);
}

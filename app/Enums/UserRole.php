<?php

namespace App\Enums;

use App\Models\User;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case ProductionManager = 'production_manager';
    case Supervisor = 'supervisor';
    case Operator = 'operator';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::ProductionManager => 'Production Manager',
            self::Supervisor => 'Supervisor',
            self::Operator => 'Operator',
            self::Viewer => 'Viewer',
        };
    }

    public function isPrivileged(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin], true);
    }

    public function canManageUsers(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin], true);
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [
                'users.view',
                'users.create',
                'users.update',
                'users.delete',
                'users.toggle_status',
                'users.send_reset_link',
                'users.assign_privileged_roles',
                'item_categories.view',
                'item_categories.create',
                'item_categories.update',
                'item_categories.delete',
                'item_categories.toggle_status',
                'item_categories.import',
                'item_categories.export',
                'units.view',
                'units.create',
                'units.update',
                'units.delete',
                'units.toggle_status',
                'units.import',
                'units.export',
                'unit_categories.view',
                'unit_categories.create',
                'unit_categories.update',
                'unit_categories.delete',
                'unit_categories.toggle_status',
                'warehouses.view',
                'warehouses.create',
                'warehouses.update',
                'warehouses.delete',
                'warehouses.toggle_status',
                'warehouses.import',
                'warehouses.export',
                'storage_locations.view',
                'storage_locations.create',
                'storage_locations.update',
                'storage_locations.delete',
                'storage_locations.toggle_status',
                'storage_locations.import',
                'storage_locations.export',
                'racks.view',
                'racks.create',
                'racks.update',
                'racks.delete',
                'racks.toggle_status',
                'racks.import',
                'racks.export',
                'stock_statuses.view',
                'stock_statuses.create',
                'stock_statuses.update',
                'stock_statuses.delete',
                'stock_statuses.toggle_status',
                'stock_statuses.import',
                'stock_statuses.export',
                'item_types.view',
                'item_types.create',
                'item_types.update',
                'item_types.delete',
                'item_types.toggle_status',
                'item_types.import',
                'item_types.export',
                'items.view',
                'items.create',
                'items.update',
                'items.delete',
                'items.toggle_status',
                'items.import',
                'items.export',
                'items.view_stock',
                'items.view_attachments',
                'serial_numbers.view',
                'serial_numbers.create',
                'serial_numbers.update',
                'serial_numbers.delete',
                'serial_numbers.transition_status',
                'serial_numbers.export',
                'serial_numbers.view_attachments',
            ],
            self::Admin => [
                'users.view',
                'users.create',
                'users.update',
                'users.delete',
                'users.toggle_status',
                'users.send_reset_link',
                'item_categories.view',
                'item_categories.create',
                'item_categories.update',
                'item_categories.delete',
                'item_categories.toggle_status',
                'item_categories.import',
                'item_categories.export',
                'units.view',
                'units.create',
                'units.update',
                'units.delete',
                'units.toggle_status',
                'units.import',
                'units.export',
                'unit_categories.view',
                'unit_categories.create',
                'unit_categories.update',
                'unit_categories.delete',
                'unit_categories.toggle_status',
                'warehouses.view',
                'warehouses.create',
                'warehouses.update',
                'warehouses.delete',
                'warehouses.toggle_status',
                'warehouses.import',
                'warehouses.export',
                'storage_locations.view',
                'storage_locations.create',
                'storage_locations.update',
                'storage_locations.delete',
                'storage_locations.toggle_status',
                'storage_locations.import',
                'storage_locations.export',
                'racks.view',
                'racks.create',
                'racks.update',
                'racks.delete',
                'racks.toggle_status',
                'racks.import',
                'racks.export',
                'stock_statuses.view',
                'stock_statuses.create',
                'stock_statuses.update',
                'stock_statuses.delete',
                'stock_statuses.toggle_status',
                'stock_statuses.import',
                'stock_statuses.export',
                'item_types.view',
                'item_types.create',
                'item_types.update',
                'item_types.delete',
                'item_types.toggle_status',
                'item_types.import',
                'item_types.export',
                'items.view',
                'items.create',
                'items.update',
                'items.delete',
                'items.toggle_status',
                'items.import',
                'items.export',
                'items.view_stock',
                'items.view_attachments',
                'serial_numbers.view',
                'serial_numbers.create',
                'serial_numbers.update',
                'serial_numbers.delete',
                'serial_numbers.transition_status',
                'serial_numbers.export',
                'serial_numbers.view_attachments',
            ],
            self::ProductionManager => [
                'item_categories.view',
                'item_categories.create',
                'item_categories.update',
                'item_categories.toggle_status',
                'item_categories.export',
                'units.view',
                'units.create',
                'units.update',
                'units.toggle_status',
                'units.export',
                'unit_categories.view',
                'warehouses.view',
                'warehouses.create',
                'warehouses.update',
                'warehouses.toggle_status',
                'warehouses.export',
                'storage_locations.view',
                'storage_locations.create',
                'storage_locations.update',
                'storage_locations.toggle_status',
                'storage_locations.export',
                'racks.view',
                'racks.create',
                'racks.update',
                'racks.toggle_status',
                'racks.export',
                'stock_statuses.view',
                'stock_statuses.create',
                'stock_statuses.update',
                'stock_statuses.toggle_status',
                'stock_statuses.export',
                'item_types.view',
                'item_types.create',
                'item_types.update',
                'item_types.toggle_status',
                'item_types.export',
                'items.view',
                'items.create',
                'items.update',
                'items.toggle_status',
                'items.export',
                'items.view_stock',
                'items.view_attachments',
                'serial_numbers.view',
                'serial_numbers.create',
                'serial_numbers.update',
                'serial_numbers.transition_status',
                'serial_numbers.export',
                'serial_numbers.view_attachments',
            ],
            self::Supervisor => [
                'item_categories.view',
                'item_categories.export',
                'units.view',
                'units.export',
                'unit_categories.view',
                'warehouses.view',
                'warehouses.export',
                'storage_locations.view',
                'storage_locations.export',
                'racks.view',
                'racks.export',
                'stock_statuses.view',
                'stock_statuses.export',
                'item_types.view',
                'item_types.export',
                'items.view',
                'items.export',
                'items.view_stock',
                'items.view_attachments',
                'serial_numbers.view',
                'serial_numbers.export',
                'serial_numbers.view_attachments',
            ],
            self::Operator,
            self::Viewer => [
                'item_categories.view',
                'units.view',
                'unit_categories.view',
                'warehouses.view',
                'storage_locations.view',
                'racks.view',
                'stock_statuses.view',
                'item_types.view',
                'items.view',
                'items.view_stock',
                'items.view_attachments',
                'serial_numbers.view',
                'serial_numbers.view_attachments',
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string, privileged: bool}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $role): array => [
                'value' => $role->value,
                'label' => $role->label(),
                'privileged' => $role->isPrivileged(),
            ],
            self::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string, privileged: bool}>
     */
    public static function assignableFor(User $actor): array
    {
        if ($actor->isSuperAdmin()) {
            return self::options();
        }

        if ($actor->isAdmin()) {
            return array_values(array_filter(
                self::options(),
                static fn (array $option): bool => ! $option['privileged'],
            ));
        }

        return [];
    }
}

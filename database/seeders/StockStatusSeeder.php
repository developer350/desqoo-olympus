<?php

namespace Database\Seeders;

use App\Models\StockStatus;
use App\Services\StockStatusService;
use Illuminate\Database\Seeder;

class StockStatusSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(StockStatusService::class);

        $defaults = [
            [
                'status_name' => 'Available',
                'description' => 'Unrestricted stock ready for production, issue, transfer, and dispatch.',
                'status_color' => '#10B981',
                'display_order' => 10,
                'available_for_production' => true,
                'available_for_stock_issue' => true,
                'available_for_transfer' => true,
                'available_for_dispatch' => true,
                'allow_stock_reservation' => true,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => false,
                'allow_stock_adjustment' => true,
            ],
            [
                'status_name' => 'Quality Inspection',
                'description' => 'Stock awaiting quality control inspection before release.',
                'status_color' => '#3B82F6',
                'display_order' => 20,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => true,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => true,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => false,
            ],
            [
                'status_name' => 'Quality Hold',
                'description' => 'Stock placed on quality hold pending investigation or authorized release.',
                'status_color' => '#F59E0B',
                'display_order' => 30,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => false,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => true,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => false,
            ],
            [
                'status_name' => 'Rejected',
                'description' => 'Stock that failed quality inspection and cannot be used for production or dispatch.',
                'status_color' => '#EF4444',
                'display_order' => 40,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => true,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => true,
            ],
            [
                'status_name' => 'Damaged',
                'description' => 'Physically damaged stock segregated for review, repair, or write-off.',
                'status_color' => '#DC2626',
                'display_order' => 50,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => true,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => true,
            ],
            [
                'status_name' => 'Quarantine',
                'description' => 'Isolated stock under strict quarantine; all movements blocked until released.',
                'status_color' => '#8B5CF6',
                'display_order' => 60,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => false,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => true,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => false,
            ],
            [
                'status_name' => 'Restricted',
                'description' => 'Stock with restricted usage requiring authorized release before consumption.',
                'status_color' => '#F97316',
                'display_order' => 70,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => true,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => false,
            ],
            [
                'status_name' => 'Expired',
                'description' => 'Stock past its shelf life or validity date.',
                'status_color' => '#6B7280',
                'display_order' => 80,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => false,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => true,
                'allow_stock_adjustment' => true,
            ],
            [
                'status_name' => 'Scrap',
                'description' => 'Non-usable material designated for scrap disposal or recycling.',
                'status_color' => '#475569',
                'display_order' => 90,
                'available_for_production' => false,
                'available_for_stock_issue' => false,
                'available_for_transfer' => true,
                'available_for_dispatch' => false,
                'allow_stock_reservation' => false,
                'requires_quality_inspection' => false,
                'requires_approval_to_release' => false,
                'allow_stock_adjustment' => true,
            ],
        ];

        foreach ($defaults as $item) {
            $normalizedName = StockStatus::normalizeName($item['status_name']);
            if (StockStatus::query()->where('normalized_name', $normalizedName)->exists()) {
                continue;
            }

            $service->create(
                array_merge($item, [
                    'status_code' => $service->generateNextCode(scanExisting: true),
                    'status' => 'active',
                ]),
                actor: null,
                reconcileSequence: false,
                activityAction: 'seeded',
            );
        }

        $service->reconcileCodeSequence();
    }
}

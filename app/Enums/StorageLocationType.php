<?php

namespace App\Enums;

enum StorageLocationType: string
{
    case MainStorageArea = 'main_storage_area';
    case StorageZone = 'storage_zone';
    case ReceivingArea = 'receiving_area';
    case InspectionArea = 'inspection_area';
    case ProductionStagingArea = 'production_staging_area';
    case WorkInProgressArea = 'work_in_progress_area';
    case FinishedGoodsArea = 'finished_goods_area';
    case PackingArea = 'packing_area';
    case DispatchArea = 'dispatch_area';
    case RejectionArea = 'rejection_area';
    case ScrapArea = 'scrap_area';
    case QuarantineArea = 'quarantine_area';

    public function label(): string
    {
        return match ($this) {
            self::MainStorageArea => 'Main Storage Area',
            self::StorageZone => 'Storage Zone',
            self::ReceivingArea => 'Receiving Area',
            self::InspectionArea => 'Inspection Area',
            self::ProductionStagingArea => 'Production Staging Area',
            self::WorkInProgressArea => 'Work-in-Progress Area',
            self::FinishedGoodsArea => 'Finished Goods Area',
            self::PackingArea => 'Packing Area',
            self::DispatchArea => 'Dispatch Area',
            self::RejectionArea => 'Rejection Area',
            self::ScrapArea => 'Scrap Area',
            self::QuarantineArea => 'Quarantine Area',
        };
    }

    /**
     * Operation flags that are disallowed for this location type.
     *
     * @return list<string>
     */
    public function restrictedFlags(): array
    {
        return match ($this) {
            self::MainStorageArea,
            self::StorageZone => [],
            self::ReceivingArea,
            self::InspectionArea,
            self::RejectionArea,
            self::ScrapArea => ['allow_production_issue', 'allow_finished_goods'],
            self::ProductionStagingArea,
            self::WorkInProgressArea => ['allow_finished_goods'],
            self::FinishedGoodsArea,
            self::PackingArea => ['allow_production_issue'],
            self::DispatchArea => ['allow_stock_receipt', 'allow_production_issue'],
            self::QuarantineArea => ['allow_stock_issue', 'allow_production_issue', 'allow_finished_goods'],
        };
    }

    public function restrictionHint(): ?string
    {
        return match ($this) {
            self::MainStorageArea,
            self::StorageZone => null,
            self::ReceivingArea => 'Receiving Areas cannot be enabled for Production Issue or Finished Goods storage.',
            self::InspectionArea => 'Inspection Areas cannot be enabled for Production Issue or Finished Goods storage.',
            self::ProductionStagingArea => 'Production Staging Areas cannot be enabled for Finished Goods storage.',
            self::WorkInProgressArea => 'Work-in-Progress Areas cannot be enabled for Finished Goods storage.',
            self::FinishedGoodsArea => 'Finished Goods Areas cannot be enabled for Production Issue.',
            self::PackingArea => 'Packing Areas cannot be enabled for Production Issue.',
            self::DispatchArea => 'Dispatch Areas cannot be enabled for Stock Receipt or Production Issue.',
            self::RejectionArea => 'Rejection Areas cannot be enabled for Production Issue or Finished Goods storage.',
            self::ScrapArea => 'Scrap Areas cannot be enabled for Production Issue or Finished Goods storage.',
            self::QuarantineArea => 'Quarantine Areas cannot be enabled for Stock Issue, Production Issue, or Finished Goods storage.',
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
     * @return list<array{value: string, label: string, restricted_flags: list<string>, restriction_hint: ?string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'restricted_flags' => $type->restrictedFlags(),
                'restriction_hint' => $type->restrictionHint(),
            ],
            self::cases(),
        );
    }
}

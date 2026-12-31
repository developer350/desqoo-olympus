<?php

namespace App\Enums;

enum SerialLifecycleStatus: string
{
    case Created = 'created';
    case AwaitingReceipt = 'awaiting_receipt';
    case Available = 'available';
    case Reserved = 'reserved';
    case InProduction = 'in_production';
    case UnderInspection = 'under_inspection';
    case InTransit = 'in_transit';
    case Dispatched = 'dispatched';
    case Sold = 'sold';
    case Returned = 'returned';
    case UnderRepair = 'under_repair';
    case Damaged = 'damaged';
    case Scrapped = 'scrapped';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::AwaitingReceipt => 'Awaiting Receipt',
            self::Available => 'Available',
            self::Reserved => 'Reserved',
            self::InProduction => 'In Production',
            self::UnderInspection => 'Under Inspection',
            self::InTransit => 'In Transit',
            self::Dispatched => 'Dispatched',
            self::Sold => 'Sold',
            self::Returned => 'Returned',
            self::UnderRepair => 'Under Repair',
            self::Damaged => 'Damaged',
            self::Scrapped => 'Scrapped',
        };
    }

    /**
     * System-managed stock quantity represented by one serial unit in this lifecycle state.
     */
    public function systemQuantity(): string
    {
        return match ($this) {
            self::Available,
            self::Reserved,
            self::InProduction,
            self::UnderInspection,
            self::Returned,
            self::UnderRepair,
            self::Damaged => '1.0000',
            self::Created,
            self::AwaitingReceipt,
            self::InTransit,
            self::Dispatched,
            self::Sold,
            self::Scrapped => '0.0000',
        };
    }

    /**
     * Lifecycle states that may be selected when initially registering a serial number in the master.
     *
     * @return list<self>
     */
    public static function allowedInitialStates(): array
    {
        return [
            self::Created,
            self::AwaitingReceipt,
            self::UnderInspection,
        ];
    }

    /**
     * Controlled manual transitions permitted from Serial Number Master.
     * Transaction-driven states (reserved, in_production, in_transit, dispatched, sold)
     * must be updated by their respective inventory/production transactions.
     *
     * @return list<self>
     */
    public function allowedManualTransitions(): array
    {
        return match ($this) {
            self::Created => [self::AwaitingReceipt, self::UnderInspection, self::Damaged, self::Scrapped],
            self::AwaitingReceipt => [self::UnderInspection, self::Damaged, self::Scrapped],
            self::UnderInspection => [self::Available, self::Damaged, self::UnderRepair, self::Scrapped],
            self::Available => [self::UnderInspection, self::UnderRepair, self::Damaged, self::Scrapped],
            self::Returned => [self::UnderInspection, self::UnderRepair, self::Damaged, self::Scrapped],
            self::UnderRepair => [self::UnderInspection, self::Available, self::Damaged, self::Scrapped],
            self::Damaged => [self::UnderRepair, self::Scrapped],
            self::Reserved,
            self::InProduction,
            self::InTransit,
            self::Dispatched,
            self::Sold,
            self::Scrapped => [],
        };
    }

    public function canManuallyTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedManualTransitions(), true);
    }

    public function isTransactionControlled(): bool
    {
        return in_array($this, [
            self::Reserved,
            self::InProduction,
            self::InTransit,
            self::Dispatched,
            self::Sold,
        ], true);
    }

    public function isTerminal(): bool
    {
        return $this === self::Scrapped;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}

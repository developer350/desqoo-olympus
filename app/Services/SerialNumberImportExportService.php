<?php

namespace App\Services;

use App\Models\SerialNumber;
use App\Services\Spreadsheet\NativeSpreadsheetWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SerialNumberImportExportService
{
    public function __construct(
        private readonly NativeSpreadsheetWriter $writer,
    ) {}

    /**
     * @return array{
     *   search: string,
     *   item_id: string,
     *   warehouse_id: string,
     *   storage_location_id: string,
     *   lifecycle_status: string,
     *   sort: string,
     *   direction: 'asc'|'desc',
     *   per_page: int
     * }
     */
    public function extractFilters(Request $request, bool $paginate = true): array
    {
        $allowedSort = [
            'serial_code',
            'serial_number',
            'lifecycle_status',
            'created_at',
        ];
        $sort = (string) $request->query('sort', 'created_at');
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = (int) $request->query('per_page', 15);
        if (! in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        return [
            'search' => trim((string) $request->query('search', '')),
            'item_id' => trim((string) $request->query('item_id', '')),
            'warehouse_id' => trim((string) $request->query('warehouse_id', '')),
            'storage_location_id' => trim((string) $request->query('storage_location_id', '')),
            'lifecycle_status' => trim((string) $request->query('lifecycle_status', '')),
            'sort' => $sort,
            'direction' => $direction,
            'per_page' => $paginate ? $perPage : 1000,
        ];
    }

    /**
     * @param  Builder<SerialNumber>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('serial_number', 'like', $like)
                    ->orWhere('serial_code', 'like', $like)
                    ->orWhere('normalized_serial_number', 'like', mb_strtoupper($like, 'UTF-8'))
                    ->orWhere('internal_reference', 'like', $like)
                    ->orWhereHas('item', function (Builder $iq) use ($like): void {
                        $iq->where('item_code', 'like', $like)
                            ->orWhere('item_name', 'like', $like);
                    });
            });
        }

        if (($filters['item_id'] ?? '') !== '') {
            $query->where('item_id', (int) $filters['item_id']);
        }

        if (($filters['warehouse_id'] ?? '') !== '') {
            $query->where('warehouse_id', (int) $filters['warehouse_id']);
        }

        if (($filters['storage_location_id'] ?? '') !== '') {
            $query->where('storage_location_id', (int) $filters['storage_location_id']);
        }

        if (($filters['lifecycle_status'] ?? '') !== '') {
            $query->where('lifecycle_status', (string) $filters['lifecycle_status']);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function export(array $filters, string $format = 'xlsx'): BinaryFileResponse
    {
        $query = SerialNumber::query()->with([
            'item',
            'warehouse',
            'storageLocation',
            'rack',
            'stockStatus',
        ]);
        $this->applyFilters($query, $filters);

        $rows = $query
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id', 'asc')
            ->get();

        $headers = [
            'Serial Code',
            'Serial Number',
            'Item Code',
            'Item Name',
            'Internal Reference',
            'Lifecycle Status',
            'Current Quantity',
            'Warehouse',
            'Storage Location',
            'Rack',
            'Stock Status',
        ];

        $dataRows = [];
        foreach ($rows as $serial) {
            $dataRows[] = [
                $serial->serial_code ?? '',
                $serial->serial_number,
                $serial->item?->item_code ?? '',
                $serial->item?->item_name ?? '',
                $serial->internal_reference ?? '',
                $serial->lifecycle_status->label(),
                number_format((float) $serial->current_quantity, 4, '.', ''),
                $serial->warehouse?->warehouse_code ?? '',
                $serial->storageLocation?->location_code ?? '',
                $serial->rack?->rack_code ?? '',
                $serial->stockStatus?->status_code ?? '',
            ];
        }

        $ext = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $fileName = 'serial-numbers-'.now()->format('Ymd-His').'.'.$ext;
        $tempPath = $ext === 'csv'
            ? $this->writer->writeCsv($headers, $dataRows)
            : $this->writer->writeXlsx($headers, $dataRows, 'Serial Numbers');

        return response()->download($tempPath, $fileName)->deleteFileAfterSend(true);
    }
}

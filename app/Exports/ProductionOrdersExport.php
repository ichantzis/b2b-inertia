<?php

namespace App\Exports;

use App\Models\ProductionOrder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Production orders, one row per item, with totals: the statement of what each shop owes
 * (filter by shop and month in the production queue, then export).
 */
class ProductionOrdersExport implements FromArray, WithHeadings, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    /** @param  Collection<int, ProductionOrder>  $orders  with shop and order loaded */
    public function __construct(protected Collection $orders)
    {
    }

    public function headings(): array
    {
        return [
            'Sent',
            'Shop',
            'Order #',
            'Status',
            'Ship to',
            'Artwork ID',
            'Title',
            'Type',
            'Frame',
            'Print type',
            'Size',
            'Quantity',
            'Wholesale unit',
            'Wholesale line',
            'Tracking number',
        ];
    }

    public function array(): array
    {
        $rows = [];
        $quantity = 0;
        $total = 0.0;
        $unpriced = 0;

        foreach ($this->orders as $production) {
            foreach ($production->items as $item) {
                $price = $item['wholesale_price'];
                $line = $price === null ? null : round($price * $item['quantity'], 2);

                $quantity += $item['quantity'];
                $total += $line ?? 0;
                $unpriced += $production->isWholesale() && $price === null ? 1 : 0;

                $rows[] = [
                    $production->sent_at?->format('Y-m-d H:i'),
                    $production->shop?->name ?? ('Shop #' . $production->shop_id),
                    $production->order?->order_number,
                    $production->status,
                    $production->ship_to,
                    $item['artwork_id'],
                    $item['title'],
                    $item['type'],
                    $item['frame'],
                    $item['print_type'],
                    $item['size'],
                    $item['quantity'],
                    $price,
                    $line,
                    $production->tracking_number,
                ];
            }
        }

        $rows[] = [];
        $rows[] = [
            'Totals',
            $this->orders->count() . ' orders',
            ...array_fill(0, 9, null),
            $quantity,
            null,
            round($total, 2),
            $unpriced ? "{$unpriced} item(s) without a wholesale price" : null,
        ];

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'M' => NumberFormat::FORMAT_NUMBER_00,
            'N' => NumberFormat::FORMAT_NUMBER_00,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $sheet->getHighestRow();

        return [
            1 => ['font' => ['bold' => true]],
            $lastRow => ['font' => ['bold' => true]],
        ];
    }
}

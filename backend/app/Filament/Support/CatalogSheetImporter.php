<?php

namespace App\Filament\Support;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Currency;
use App\Models\ImportRun;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Excel/CSV sync with the accounting system (SRS §5): read a sheet, preview what would change, then apply it.
 *
 * Two kinds of sheet, matched to the variant by SKU:
 *  - stock:  sku | branch | quantity
 *  - prices: sku | price | compare_at_price (optional), typed in whole units of the base currency
 */
class CatalogSheetImporter
{
    /** Header aliases (Arabic or English, case-insensitive) → canonical column. */
    private const ALIASES = [
        'sku' => ['sku', 'كود', 'الكود', 'كود الصنف', 'الصنف'],
        'branch' => ['branch', 'الفرع', 'فرع'],
        'quantity' => ['quantity', 'qty', 'الكمية', 'كمية'],
        'price' => ['price', 'السعر', 'سعر'],
        'compare_at_price' => ['compare_at_price', 'السعر قبل الخصم', 'سعر قبل الخصم'],
    ];

    /** Names shown to the admin when a column is missing. */
    private const LABELS = ['sku' => 'sku', 'branch' => 'الفرع', 'quantity' => 'الكمية', 'price' => 'السعر', 'compare_at_price' => 'السعر قبل الخصم'];

    private const REQUIRED = [
        'stock' => ['sku', 'branch', 'quantity'],
        'prices' => ['sku', 'price'],
    ];

    /**
     * Read the sheet and work out, row by row, what applying it would do. Nothing is written.
     *
     * @return array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}
     */
    public function analyze(string $type, string $path, string $extension, ?User $user = null): array
    {
        $plan = ['type' => $type, 'changes' => [], 'failures' => [], 'created' => 0, 'updated' => 0, 'unchanged' => 0];

        // Prices are catalog data: importing them needs the same permission as editing them by hand.
        if ($type === 'prices' && $user !== null && ! $user->hasPermission('catalog.manage')) {
            $plan['failures'][] = ['row' => 1, 'reason' => 'لا تملك صلاحية تعديل الأسعار.'];

            return $plan;
        }

        $rows = $this->readRows($path, $extension);

        $header = array_shift($rows);
        $columns = $this->mapColumns($header ?? []);
        $missing = array_diff(self::REQUIRED[$type], array_keys($columns));

        if ($missing !== []) {
            $names = collect($missing)->map(fn (string $column): string => self::LABELS[$column])->implode('، ');
            $plan['failures'][] = ['row' => 1, 'reason' => "أعمدة ناقصة في الملف: {$names}"];

            return $plan;
        }

        return $type === 'stock'
            ? $this->analyzeStock($plan, $rows, $columns, $user?->restrictedBranchId())
            : $this->analyzePrices($plan, $rows, $columns);
    }

    /**
     * Write a previewed plan to the database in one transaction and log the run.
     *
     * @param  array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}  $plan
     */
    public function apply(array $plan, string $filename, ?User $user): ImportRun
    {
        return DB::transaction(function () use ($plan, $filename, $user): ImportRun {
            foreach ($plan['changes'] as $change) {
                if ($change['action'] === 'unchanged') {
                    continue;
                }

                if ($plan['type'] === 'stock') {
                    BranchStock::updateOrCreate(
                        ['product_variant_id' => $change['variant_id'], 'branch_id' => $change['branch_id']],
                        ['quantity' => $change['to']],
                    );
                } else {
                    ProductVariant::whereKey($change['variant_id'])->update($change['values']);
                }
            }

            return ImportRun::create([
                'user_id' => $user?->getKey(),
                'type' => $plan['type'],
                'filename' => $filename,
                'created_count' => $plan['created'],
                'updated_count' => $plan['updated'],
                'unchanged_count' => $plan['unchanged'],
                'failed_count' => count($plan['failures']),
                'failures' => $plan['failures'] ?: null,
            ]);
        });
    }

    /**
     * An .xlsx the admin can fill in and upload back: every variant (× every active branch for stock, or only the
     * user's own branch when they are restricted to one) with today's values.
     */
    public function writeTemplate(string $type, string $path, ?User $user = null): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        $variants = ProductVariant::query()->with('product')->orderBy('product_id')->orderBy('sort_order')->get();

        if ($type === 'stock') {
            $restrictedBranchId = $user?->restrictedBranchId();
            $branches = Branch::active()->when($restrictedBranchId !== null, fn ($query) => $query->whereKey($restrictedBranchId))->orderBy('sort_order')->get();
            $held = BranchStock::query()->get()->keyBy(fn (BranchStock $stock): string => "{$stock->product_variant_id}:{$stock->branch_id}");

            $writer->addRow(Row::fromValues(['sku', 'الفرع', 'الكمية', 'المنتج', 'اللون']));

            foreach ($variants as $variant) {
                foreach ($branches as $branch) {
                    $writer->addRow(Row::fromValues([
                        $variant->sku, $branch->name, $held["{$variant->id}:{$branch->id}"]->quantity ?? 0,
                        $variant->product->name, $variant->color_name,
                    ]));
                }
            }
        } else {
            $factor = 10 ** Currency::base()['decimals'];
            $writer->addRow(Row::fromValues(['sku', 'السعر', 'السعر قبل الخصم', 'المنتج', 'اللون']));

            foreach ($variants as $variant) {
                $writer->addRow(Row::fromValues([
                    $variant->sku, $variant->price / $factor, $variant->compare_at_price === null ? '' : $variant->compare_at_price / $factor,
                    $variant->product->name, $variant->color_name,
                ]));
            }
        }

        $writer->close();
    }

    /**
     * @param  array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}  $plan
     * @param  list<array{number: int, cells: array<int, mixed>}>  $rows
     * @param  array<string, int>  $columns
     * @return array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}
     */
    private function analyzeStock(array $plan, array $rows, array $columns, ?int $restrictedBranchId = null): array
    {
        $variants = ProductVariant::query()->get(['id', 'sku'])->keyBy(fn (ProductVariant $variant): string => $this->key($variant->sku));
        $branches = Branch::query()->get(['id', 'name'])->keyBy(fn (Branch $branch): string => $this->key($branch->name));
        $current = BranchStock::query()->get()->keyBy(fn (BranchStock $stock): string => "{$stock->product_variant_id}:{$stock->branch_id}");
        $seen = [];

        foreach ($rows as ['number' => $number, 'cells' => $cells]) {
            $sku = $this->text($cells[$columns['sku']] ?? null);
            $branchName = $this->text($cells[$columns['branch']] ?? null);
            $quantity = $this->wholeNumber($cells[$columns['quantity']] ?? null);

            $variant = $variants[$this->key($sku)] ?? null;
            $branch = $branches[$this->key($branchName)] ?? null;

            $reason = match (true) {
                $variant === null => "الصنف «{$sku}» غير موجود",
                $branch === null => "الفرع «{$branchName}» غير موجود",
                $restrictedBranchId !== null && $branch->id !== $restrictedBranchId => "لا يمكنك تعديل مخزون الفرع «{$branchName}»",
                $quantity === null || $quantity < 0 => 'الكمية يجب أن تكون عددًا صحيحًا من صفر فأكثر',
                isset($seen["{$variant->id}:{$branch->id}"]) => 'الصنف مكرر لنفس الفرع في الملف',
                default => null,
            };

            if ($reason !== null) {
                $plan['failures'][] = ['row' => $number, 'reason' => $reason];

                continue;
            }

            $key = "{$variant->id}:{$branch->id}";
            $seen[$key] = true;
            $from = $current[$key]->quantity ?? null;
            $action = $from === null ? 'create' : ($from === $quantity ? 'unchanged' : 'update');
            $plan[$action === 'create' ? 'created' : ($action === 'update' ? 'updated' : 'unchanged')]++;
            $plan['changes'][] = [
                'row' => $number, 'label' => "{$variant->sku} — {$branch->name}", 'action' => $action,
                'from' => $from, 'to' => $quantity, 'variant_id' => $variant->id, 'branch_id' => $branch->id,
            ];
        }

        return $plan;
    }

    /**
     * @param  array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}  $plan
     * @param  list<array{number: int, cells: array<int, mixed>}>  $rows
     * @param  array<string, int>  $columns
     * @return array{type: string, changes: list<array<string, mixed>>, failures: list<array{row: int, reason: string}>, created: int, updated: int, unchanged: int}
     */
    private function analyzePrices(array $plan, array $rows, array $columns): array
    {
        $factor = 10 ** Currency::base()['decimals'];
        $variants = ProductVariant::query()->get()->keyBy(fn (ProductVariant $variant): string => $this->key($variant->sku));
        $seen = [];

        foreach ($rows as ['number' => $number, 'cells' => $cells]) {
            $sku = $this->text($cells[$columns['sku']] ?? null);
            $variant = $variants[$this->key($sku)] ?? null;
            $price = $this->amount($cells[$columns['price']] ?? null);
            $hasCompare = isset($columns['compare_at_price']) && $this->text($cells[$columns['compare_at_price']] ?? null) !== '';
            $compare = $hasCompare ? $this->amount($cells[$columns['compare_at_price']] ?? null) : null;

            $reason = match (true) {
                $variant === null => "الصنف «{$sku}» غير موجود",
                $price === null || $price < 0 => 'السعر يجب أن يكون رقمًا من صفر فأكثر',
                $hasCompare && ($compare === null || $compare <= $price) => 'السعر قبل الخصم يجب أن يكون رقمًا أكبر من السعر',
                isset($seen[$variant->id]) => 'الصنف مكرر في الملف',
                default => null,
            };

            if ($reason !== null) {
                $plan['failures'][] = ['row' => $number, 'reason' => $reason];

                continue;
            }

            $seen[$variant->id] = true;
            $values = ['price' => (int) round($price * $factor)];

            if (isset($columns['compare_at_price'])) {
                $values['compare_at_price'] = $compare === null ? null : (int) round($compare * $factor);
            }

            $unchanged = collect($values)->every(fn (?int $value, string $column): bool => $variant->{$column} === $value);
            $plan[$unchanged ? 'unchanged' : 'updated']++;
            $plan['changes'][] = [
                'row' => $number, 'label' => $variant->sku, 'action' => $unchanged ? 'unchanged' : 'update',
                'from' => $variant->price / $factor, 'to' => $values['price'] / $factor, 'variant_id' => $variant->id, 'values' => $values,
            ];
        }

        return $plan;
    }

    /**
     * Data rows keyed by their sheet row number (header = 1); blank rows are skipped.
     *
     * @return list<array{number: int, cells: array<int, mixed>}>|list<array<int, mixed>>
     */
    private function readRows(string $path, string $extension): array
    {
        $reader = strtolower($extension) === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($path);
        $rows = [];
        $number = 0;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $number++;
                $cells = array_map(fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value, $row->toArray());

                if ($number === 1) {
                    $rows[] = $cells;
                } elseif (collect($cells)->contains(fn ($value): bool => $this->text($value) !== '')) {
                    $rows[] = ['number' => $number, 'cells' => $cells];
                }
            }

            break; // only the first sheet
        }

        $reader->close();

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $columns = [];

        foreach ($header as $index => $title) {
            foreach (self::ALIASES as $column => $aliases) {
                if (! isset($columns[$column]) && in_array($this->key($this->text($title)), array_map($this->key(...), $aliases), true)) {
                    $columns[$column] = $index;
                }
            }
        }

        return $columns;
    }

    private function key(string $value): string
    {
        return Str::lower(trim($value));
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function wholeNumber(mixed $value): ?int
    {
        $number = $this->amount($value);

        return $number !== null && floor($number) === $number ? (int) $number : null;
    }

    private function amount(mixed $value): ?float
    {
        $text = str_replace(' ', '', $this->text($value));

        // A comma is only accepted between thousands: «12,50» would otherwise import as 1250.
        if (preg_match('/[,٬]/u', $text) && ! preg_match('/^-?\d{1,3}([,٬]\d{3})+(\.\d+)?$/u', $text)) {
            return null;
        }
        $text = str_replace([',', '٬'], '', $text);

        return is_numeric($text) ? (float) $text : null;
    }
}

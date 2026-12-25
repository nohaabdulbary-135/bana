<?php

namespace App\Filament\Pages;

use App\Filament\Support\ReportExporter;
use App\Models\Branch;
use App\Services\SalesReport;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use UnitEnum;

/**
 * Sales reports. Staff of a branch-scoped role see their own branch whatever the request says.
 */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'المبيعات';

    protected static ?string $navigationLabel = 'التقارير';

    protected static ?string $title = 'التقارير';

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.reports';

    public const PERIODS = [
        'today' => 'اليوم',
        'week' => 'آخر 7 أيام',
        'month' => 'هذا الشهر',
        'last_month' => 'الشهر الماضي',
        'year' => 'هذه السنة',
        'custom' => 'من تاريخ إلى تاريخ',
    ];

    public string $period = 'month';

    public ?string $from = null;

    public ?string $to = null;

    public ?string $branch = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // A branch-scoped account with no branch would otherwise see every branch.
        return $user !== null && $user->hasPermission('reports.view') && ! ($user->role?->is_branch_scoped && $user->branch_id === null);
    }

    public function mount(): void
    {
        $today = CarbonImmutable::now(config('bana.timezone'));
        $this->from = $today->startOfMonth()->toDateString();
        $this->to = $today->toDateString();
    }

    /**
     * The chosen days. Anything unreadable in a custom range falls back to today, and a range is at most two years.
     *
     * @return array{string, string}
     */
    public function range(): array
    {
        $today = CarbonImmutable::now(config('bana.timezone'))->startOfDay();
        $day = function (?string $value) use ($today): CarbonImmutable {
            try {
                return $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value, config('bana.timezone')) : $today;
            } catch (Throwable) {
                return $today;
            }
        };

        [$from, $to] = match ($this->period) {
            'today' => [$today, $today],
            'week' => [$today->subDays(6), $today],
            'last_month' => [$today->startOfMonth()->subMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today],
            'custom' => [$day($this->from), $day($this->to)],
            default => [$today->startOfMonth(), $today],
        };
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from->max($to->subYears(2))->toDateString(), $to->toDateString()];
    }

    public function report(): SalesReport
    {
        $user = auth()->user();
        abort_unless(static::canAccess(), 403);

        return new SalesReport(
            ...$this->range(),
            branchId: $user->restrictedBranchId() ?? ($this->branch ? (int) $this->branch : null),
            // Names and phones only for those who may see customers anyway.
            withCustomers: $user->hasPermission('customers.view') || $user->hasPermission('orders.manage'),
        );
    }

    /**
     * @return array<int, string>
     */
    public function branchOptions(): array
    {
        $own = auth()->user()->restrictedBranchId();

        return Branch::query()->when($own, fn ($q) => $q->whereKey($own))->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('تصدير Excel')
                ->action(function (): BinaryFileResponse {
                    $path = tempnam(sys_get_temp_dir(), 'report');
                    app(ReportExporter::class)->write($this->report(), $path);

                    return response()->download($path, 'report-'.implode('_', $this->range()).'.xlsx')->deleteFileAfterSend();
                }),
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Administration (admin.lotwise.local) — operational view over the scraped/
 * synced inventory: stats, the lots DB browser, and storefront settings.
 */
class DashboardController extends Controller
{
    /** GET / — stats dashboard. */
    public function index(Request $request): View
    {
        $active = Lot::active();
        $totalExpr = 'current_bid + estimated_fees + COALESCE(estimated_repair,0)';

        return view('admin.dashboard', [
            'user' => $request->user('admin'),
            'totalLots' => Lot::count(),
            'activeLots' => (clone $active)->count(),
            'endingSoon' => (clone $active)->where('auction_ends_at', '<', now()->addDays(2))->count(),
            'avgTotal' => (float) (clone $active)->selectRaw("AVG($totalExpr) AS t")->value('t'),
            'avgRetail' => (float) (clone $active)->whereNotNull('retail_value')->avg('retail_value'),
            'byMake' => Lot::select('make', DB::raw('count(*) c'))->groupBy('make')->orderByDesc('c')->limit(8)->pluck('c', 'make'),
            'byState' => Lot::whereNotNull('location_state')->select('location_state', DB::raw('count(*) c'))->groupBy('location_state')->orderByDesc('c')->limit(8)->pluck('c', 'location_state'),
            'byDamage' => Lot::select('damage_severity', DB::raw('count(*) c'))->groupBy('damage_severity')->pluck('c', 'damage_severity'),
            'byBodyType' => Lot::select('body_type', DB::raw('count(*) c'))->groupBy('body_type')->orderByDesc('c')->pluck('c', 'body_type'),
            'byTitle' => Lot::select('title_status', DB::raw('count(*) c'))->groupBy('title_status')->orderByDesc('c')->pluck('c', 'title_status'),
            'recent' => Lot::latest()->limit(10)->get(),
        ]);
    }

    /** GET /lots — full DB browser with advanced filters + pagination. */
    public function lots(Request $request): View
    {
        $lots = $this->filtered($request)
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.lots', [
            'lots' => $lots,
            'filters' => $request->only([
                'q', 'make', 'model', 'body_type', 'title_status',
                'damage_severity', 'state', 'source', 'year_min', 'year_max',
            ]),
            'makes' => Lot::distinct()->orderBy('make')->pluck('make'),
            'bodyTypes' => Lot::distinct()->orderBy('body_type')->pluck('body_type'),
            'titleStatuses' => Lot::distinct()->orderBy('title_status')->pluck('title_status'),
            'states' => Lot::whereNotNull('location_state')->distinct()->orderBy('location_state')->pluck('location_state'),
            'sources' => Lot::distinct()->orderBy('source')->pluck('source'),
        ]);
    }

    /** Shared filter builder for the lots browser + bulk delete. */
    private function filtered(Request $request)
    {
        $query = Lot::query();

        if ($request->filled('q')) {
            $q = $request->string('q')->toString();
            $query->where(fn ($w) => $w
                ->where('title', 'ilike', "%{$q}%")
                ->orWhere('vin', 'ilike', "%{$q}%")
                ->orWhere('lot_number', 'ilike', "%{$q}%"));
        }
        foreach (['make', 'model', 'body_type', 'title_status', 'damage_severity', 'source'] as $exact) {
            if ($request->filled($exact)) {
                $query->where($exact, $request->string($exact));
            }
        }
        if ($request->filled('state')) {
            $query->where('location_state', $request->string('state'));
        }
        if ($request->filled('year_min')) {
            $query->where('year', '>=', (int) $request->integer('year_min'));
        }
        if ($request->filled('year_max')) {
            $query->where('year', '<=', (int) $request->integer('year_max'));
        }

        return $query;
    }

    /** GET /lots/{lot} — admin detail. */
    public function show(Lot $lot): View
    {
        return view('admin.lot-show', ['lot' => $lot]);
    }

    /** DELETE /lots/{lot} — remove a single lot. */
    public function destroy(Lot $lot): RedirectResponse
    {
        $lot->delete();

        return back()->with('status', "Deleted lot {$lot->lot_number}.");
    }

    /** DELETE /lots — bulk remove: selected ids, or all rows matching the filter. */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        if ($request->boolean('all_matching')) {
            $count = $this->filtered($request)->delete();

            return redirect()->route('admin.lots')->with('status', "Deleted {$count} matching lots.");
        }

        $ids = collect(explode(',', $request->string('ids')->toString()))
            ->filter()->map(fn ($v) => (int) $v)->all();
        $count = $ids ? Lot::whereIn('id', $ids)->delete() : 0;

        return back()->with('status', "Deleted {$count} selected lots.");
    }

    /** GET /settings — storefront settings (placeholder scaffold). */
    public function settings(): View
    {
        return view('admin.settings');
    }

    /**
     * GET /fields — reference of every datum we capture per lot, mapped to the
     * Copart member CSV export / authorized feed. Shows what we can grab.
     */
    public function fields(): View
    {
        // [ group, our column, CSV column (EN), example/notes ]
        $fields = [
            ['Identity', 'lot_number', '№ лота/счёта (Lot/account #)', '75005585'],
            ['Identity', 'lot_url', 'Ссылка на лот (Lot link)', 'copart.com/lot/…'],
            ['Identity', 'item_number', 'Номер позиции (Item #)', '0'],
            ['Identity', 'vin', 'Номер VIN', '5YJ3E1EAXLF****** (masked)'],
            ['Vehicle', 'year', 'Год (Year)', '2020'],
            ['Vehicle', 'make', 'Марка (Make)', 'TESL / Tesla'],
            ['Vehicle', 'model', 'Модель (Model)', 'Model 3'],
            ['Vehicle', 'body_type', '(derived)', 'sedan / crossover'],
            ['Vehicle', 'trim', '(derived/feed)', 'LE'],
            ['Powertrain', 'engine', 'Тип двигателя (Engine type)', '2.5L 4'],
            ['Powertrain', 'cylinders', 'Цилиндры (Cylinders)', '4'],
            ['Powertrain', 'fuel_type', '(feed)', 'Gas / Hybrid / EV'],
            ['Powertrain', 'drive', '(feed)', 'FWD / AWD'],
            ['Powertrain', 'color', '(feed)', 'White'],
            ['Condition', 'damage_primary', 'Описание повреждения (Primary damage)', 'Front End'],
            ['Condition', 'secondary_damage', '(feed: secondary damage)', 'Side'],
            ['Condition', 'damage_severity', '(derived)', 'minor / moderate / severe'],
            ['Condition', 'odometer', 'Одометр (Odometer)', '64,267'],
            ['Condition', 'odometer_brand', 'Описание одометра (Odometer brand)', 'ACTUAL / NOT ACTUAL / EXEMPT'],
            ['Condition', 'runs_and_drives', '(feed: run & drive)', 'Yes / No'],
            ['Condition', 'has_keys', '(feed: keys)', 'Yes / No'],
            ['Title', 'title_status', '(derived)', 'salvage / clean / rebuilt'],
            ['Title', 'title_code', 'Код свидетельства (Title code)', 'SALVAGE CERTIFICATE OF TITLE'],
            ['Title', 'title_state', '(feed)', 'FL'],
            ['Sale', 'sale_name', 'Наименование продажи (Sale/yard)', 'FL - CLEWISTON'],
            ['Sale', 'sale_date', 'Дата продажи (Sale date)', 'Future / 2026-07-01'],
            ['Sale', 'auto_grade', 'AutoGrade', '0 / 3.5'],
            ['Sale', 'sale_color', 'Цветовой индикатор (Sale color)', 'Green / N/A'],
            ['Sale', 'announcements', 'Объявления (Announcements)', 'Run and Drive'],
            ['Location', 'location_city / location_state', '(parsed from sale name)', 'Clewiston, FL'],
            ['Money', 'current_bid', 'Текущая ставка (Current bid)', '$0'],
            ['Money', 'retail_value', 'Оценочная розничная стоимость (Est. retail)', '$17,216'],
            ['Money', 'estimated_fees', '(computed: buyer fees)', '$875'],
            ['Money', 'estimated_repair', '(computed/estimated)', '$600'],
            ['Money', 'buy_now_price', '(feed: buy-it-now)', '$—'],
            ['Media', 'photo_urls', '(feed: image URLs — license-gated)', 'cs.copart.com/…_ful.jpg'],
        ];

        $groups = collect($fields)->groupBy(0);

        return view('admin.fields', [
            'groups' => $groups,
            'csvCount' => 21,   // columns in the member export
            'dbCount' => count($fields),
        ]);
    }
}

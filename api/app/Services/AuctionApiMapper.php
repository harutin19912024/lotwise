<?php

namespace App\Services;

use App\Models\Lot;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Maps an auction-API "car" object (with nested lots[]) onto our `lots` schema
 * and upserts it. One API car can carry multiple auction lots; we upsert each.
 */
class AuctionApiMapper
{
    /** Upsert every auction lot in an API car. Returns the rows touched. */
    public function upsertCar(array $car, string $source = 'auctionsapi'): int
    {
        $lots = Arr::get($car, 'lots', []);
        $count = 0;
        foreach ($lots as $lot) {
            $this->upsertLot($car, $lot, $source);
            $count++;
        }
        return $count;
    }

    private function upsertLot(array $car, array $lot, string $source): void
    {
        $g = fn (string $key, $default = null) => data_get($lot, $key, $default);
        $c = fn (string $key, $default = null) => data_get($car, $key, $default);

        $lotNumber = (string) $g('lot');
        if ($lotNumber === '') {
            return;
        }

        // Skip incomplete records (our NOT NULL columns) so one bad row from the
        // feed can't abort a whole sync.
        $make = $c('manufacturer.name');
        $model = $c('model.name');
        $year = (int) $c('year');
        if (! $make || ! $model || $year < 1900) {
            return;
        }

        $domain = (string) $g('domain.name');                 // copart_com | iaai_com
        $bid = (float) ($g('bid') ?? 0);
        $saleDate = $this->date($g('sale_date'));
        $stateCode = $this->stateCode($g('location.state.code'), $g('location.state.name'));
        $damageMain = $g('damage.main.name');
        $condition = Str::lower((string) $g('condition.name'));
        $titleName = (string) $g('title.name');

        $data = [
            'lot_url' => $this->lotUrl($domain, $lotNumber),
            'item_number' => $g('line'),
            'vin' => $c('vin'),
            'title' => $c('title') ?: trim("{$year} {$make} {$model}"),
            'make' => $make,
            'model' => $model,
            'year' => $year,
            'body_type' => $this->bodyType($c('body_type.name')),
            'trim' => null,
            'engine' => $c('engine.name'),
            'cylinders' => $c('cylinders'),
            'fuel_type' => $c('fuel.name'),
            'drive' => $c('drive_wheel.name'),
            'color' => $c('color.name'),
            'damage_primary' => $damageMain,
            'secondary_damage' => $g('damage.second.name'),
            'damage_severity' => $this->severity($damageMain),
            'odometer' => $g('odometer.mi'),
            'odometer_brand' => Str::upper((string) $g('odometer.status.name')) ?: null,
            'title_status' => $this->titleStatus($titleName),
            'title_code' => $titleName ?: null,
            'title_state' => $stateCode,
            'runs_and_drives' => $condition !== '' && ($condition === 'run' || str_contains($condition, 'run_and') || $condition === 'starts'),
            'has_keys' => (bool) $g('keys_available'),
            'location_city' => Str::title((string) $g('location.city.name')) ?: null,
            'location_state' => $stateCode,
            'sale_name' => Str::title((string) $g('selling_branch.name')) ?: null,
            'sale_date' => $saleDate,
            'auto_grade' => $g('grade_iaai'),
            'sale_color' => null,
            'announcements' => $g('status.name'),
            'current_bid' => $bid,
            'estimated_fees' => round($bid * 0.12 + 250, 2),
            'estimated_repair' => $g('estimate_repair_price'),
            'retail_value' => $g('actual_cash_value'),
            'buy_now_price' => ($g('buy_now') ?: null),
            'photo_urls' => array_slice((array) $g('images.normal', []), 0, 8) ?: null,
            'auction_ends_at' => $saleDate,        // archived lots will simply not be "active"
        ];

        Lot::updateOrCreate(['source' => $source, 'lot_number' => $lotNumber], $data);
    }

    /** Normalize the API's body labels onto our taxonomy. */
    private function bodyType(?string $name): string
    {
        return match (Str::lower((string) $name)) {
            '' => 'other',
            'pickup' => 'truck',
            'cabrio', 'convertible', 'roadster' => 'coupe',
            'minivan', 'van' => 'minivan',
            default => Str::lower((string) $name),
        };
    }

    private function lotUrl(string $domain, string $lot): ?string
    {
        return match ($domain) {
            'copart_com' => "https://www.copart.com/lot/{$lot}",
            // IAAI's vehicle-detail route needs the stock number WITH a region
            // suffix (e.g. "45760795~US"); without "~US" the page renders blank.
            'iaai_com' => "https://www.iaai.com/vehicledetail/{$lot}~US",
            default => null,
        };
    }

    private function date(?string $v): ?Carbon
    {
        if (! $v) {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Keep 2-letter US state codes; otherwise null (Canadian provinces, etc.). */
    private function stateCode(?string $code, ?string $name): ?string
    {
        $code = strtoupper(trim((string) $code));
        return strlen($code) === 2 ? $code : null;
    }

    private function severity(?string $damage): string
    {
        $d = Str::lower((string) $damage);
        foreach (['rollover', 'flood', 'water', 'burn', 'all over'] as $s) {
            if (str_contains($d, $s)) {
                return 'severe';
            }
        }
        foreach (['minor', 'scratch', 'hail', 'vandal', 'normal wear'] as $s) {
            if (str_contains($d, $s)) {
                return 'minor';
            }
        }
        return $d === '' ? 'moderate' : 'moderate';
    }

    private function titleStatus(?string $title): string
    {
        $t = Str::lower((string) $title);
        return match (true) {
            str_contains($t, 'rebuild') => 'rebuilt',
            str_contains($t, 'destruction') || str_contains($t, 'junk') || str_contains($t, 'parts') => 'parts only',
            str_contains($t, 'salvage') || str_contains($t, 'slvg') || str_contains($t, 'v.g.a') || str_contains($t, 'non-repair') => 'salvage',
            default => 'clean',
        };
    }
}

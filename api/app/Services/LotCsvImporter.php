<?php

namespace App\Services;

use App\Models\Lot;
use App\Support\BodyType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Imports auction lots from a Copart/IAAI-style CSV export into the `lots` table.
 *
 * Provider-agnostic: it maps the columns of the Copart member export (the shape
 * our schema mirrors — see admin "Feed fields") onto our model, deriving the
 * fields the CSV doesn't carry (title_status, damage_severity, location). Use it
 * ONLY with data you are authorized to ingest (an authorized feed/license) — the
 * raw member export is a personal convenience, not a product license (D-014).
 */
class LotCsvImporter
{
    private const MAX_ROWS = 10000;

    /**
     * Header → field aliases (lowercased substrings), in priority order so the
     * specific ones win (odometer_brand before odometer, sale_color before color).
     *
     * @var array<string, string[]>
     */
    private const ALIASES = [
        'lot_url' => ['ссылка на лот', 'lot link', 'lot url'],
        'lot_number' => ['№ лота', 'лота/сч', 'lot number', 'lot/account', 'lotnumber', 'lot #'],
        'retail_value' => ['оценочная розничная', 'est. retail', 'estimated retail', 'retail'],
        'sale_date' => ['дата продажи', 'sale date'],
        'year' => ['год', 'year'],
        'make' => ['марка', 'make'],
        'model' => ['модель', 'model'],
        'engine' => ['тип двигателя', 'engine'],
        'cylinders' => ['цилиндры', 'cylinder'],
        'vin' => ['номер vin', 'vin'],
        'title_code' => ['свидетельства', 'title code', 'sale title'],
        'odometer_brand' => ['описание одометра', 'odometer brand', 'odometer description'],
        'odometer' => ['одометр', 'odometer'],
        'damage_primary' => ['описание повреждения', 'primary damage', 'damage'],
        'current_bid' => ['текущая ставка', 'current bid', 'high bid'],
        'item_number' => ['номер позиции', 'item'],
        'sale_name' => ['наименование продажи', 'sale name', 'yard', 'branch'],
        'auto_grade' => ['autograde', 'auto grade'],
        'sale_color' => ['цветовой индикатор', 'sale color'],
        'announcements' => ['объявления', 'announcement'],
    ];

    /** @var array{created:int,updated:int,skipped:int,errors:string[]} */
    private array $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

    public function import(string $path, string $source = 'import'): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            $this->result['errors'][] = 'Could not open the uploaded file.';
            return $this->result;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            $this->result['errors'][] = 'The file is empty.';
            fclose($handle);
            return $this->result;
        }
        // Strip UTF-8 BOM from the first header cell.
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        $map = $this->mapColumns($header);

        if (! isset($map['lot_number'], $map['make'], $map['model'])) {
            $this->result['errors'][] = 'Required columns (lot number, make, model) not found in the header.';
            fclose($handle);
            return $this->result;
        }

        $row = 1;
        while (($cells = fgetcsv($handle)) !== false) {
            $row++;
            if ($row - 1 > self::MAX_ROWS) {
                $this->result['errors'][] = 'Stopped at '.self::MAX_ROWS.' rows (limit).';
                break;
            }
            try {
                $this->importRow($cells, $map, $source);
            } catch (\Throwable $e) {
                $this->result['skipped']++;
                if (count($this->result['errors']) < 10) {
                    $this->result['errors'][] = "Row {$row}: ".$e->getMessage();
                }
            }
        }
        fclose($handle);

        return $this->result;
    }

    /** Resolve each header cell to one of our field names. */
    private function mapColumns(array $header): array
    {
        $map = [];
        foreach ($header as $i => $name) {
            $h = Str::lower(trim((string) $name));
            if ($h === '') {
                continue;
            }
            foreach (self::ALIASES as $field => $aliases) {
                if (isset($map[$field])) {
                    continue;
                }
                foreach ($aliases as $a) {
                    if (str_contains($h, $a)) {
                        $map[$field] = $i;
                        continue 3;
                    }
                }
            }
        }
        return $map;
    }

    private function importRow(array $cells, array $map, string $source): void
    {
        $get = fn (string $field) => isset($map[$field]) ? trim((string) ($cells[$map[$field]] ?? '')) : '';

        $lotNumber = $get('lot_number');
        $make = $get('make');
        $model = $get('model');
        $year = (int) preg_replace('/\D/', '', $get('year'));
        if ($lotNumber === '' || $make === '' || $model === '' || $year < 1900) {
            $this->result['skipped']++;
            return;
        }

        $titleCode = $get('title_code');
        $damage = $get('damage_primary');
        [$city, $state] = $this->parseSale($get('sale_name'));
        $currentBid = $this->money($get('current_bid'));
        $saleDate = $this->date($get('sale_date'));

        $data = [
            'lot_url' => $get('lot_url') ?: null,
            'item_number' => $get('item_number') ?: null,
            'vin' => $get('vin') ?: null,
            'title' => trim("{$year} {$make} {$model}"),
            'make' => $make,
            'model' => $model,
            'year' => $year,
            'body_type' => BodyType::guess($model), // CSV has no body style; derive from model
            'engine' => $get('engine') ?: null,
            'cylinders' => $this->cylinders($get('cylinders'), $get('engine')),
            'damage_primary' => $damage ?: null,
            'damage_severity' => $this->severity($damage),
            'odometer' => (int) preg_replace('/\D/', '', $get('odometer')) ?: null,
            'odometer_brand' => $get('odometer_brand') ?: null,
            'title_status' => $this->titleStatus($titleCode),
            'title_code' => $titleCode ?: null,
            'title_state' => $state,
            'location_city' => $city,
            'location_state' => $state,
            'sale_name' => $get('sale_name') ?: null,
            'sale_date' => $saleDate,
            'auto_grade' => $get('auto_grade') ?: null,
            'sale_color' => $get('sale_color') ?: null,
            'announcements' => ($get('announcements') && $get('announcements') !== 'N/A') ? $get('announcements') : null,
            'current_bid' => $currentBid,
            'estimated_fees' => round($currentBid * 0.12 + 250, 2),
            'estimated_repair' => null,             // unknown from the CSV
            'retail_value' => $this->money($get('retail_value')) ?: null,
            // Keep imported lots in the active window so they surface in search.
            'auction_ends_at' => $saleDate && $saleDate->isFuture()
                ? $saleDate
                : Carbon::now()->addDays(random_int(3, 14)),
        ];

        $lot = Lot::updateOrCreate(
            ['source' => $source, 'lot_number' => $lotNumber],
            $data,
        );

        $lot->wasRecentlyCreated ? $this->result['created']++ : $this->result['updated']++;
    }

    private function money(string $v): float
    {
        $v = preg_replace('/[^\d.]/', '', $v);
        return $v === '' ? 0.0 : (float) $v;
    }

    private function date(string $v): ?Carbon
    {
        $v = trim($v);
        if ($v === '' || stripos($v, 'futur') !== false || str_contains($v, 'Будущий')) {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    private function cylinders(string $cyl, string $engine): ?int
    {
        $n = (int) preg_replace('/\D/', '', $cyl);
        if ($n > 0 && $n <= 16) {
            return $n;
        }
        // Fall back to the trailing number of "2.5L 4".
        if (preg_match('/(\d+)\s*$/', trim($engine), $m)) {
            return (int) $m[1] ?: null;
        }
        return null;
    }

    /** "FL - CLEWISTON" → ["Clewiston", "FL"]. */
    private function parseSale(string $sale): array
    {
        if ($sale === '') {
            return [null, null];
        }
        $parts = array_map('trim', explode('-', $sale, 2));
        $state = strtoupper($parts[0] ?? '');
        $state = strlen($state) === 2 ? $state : null;
        $city = isset($parts[1]) ? Str::title(strtolower($parts[1])) : null;
        return [$city, $state];
    }

    private function titleStatus(string $code): string
    {
        $c = strtoupper($code);
        return match (true) {
            str_contains($c, 'REBUILD') || str_contains($c, 'SLVG REBUILD') => 'rebuilt',
            str_contains($c, 'DESTRUCTION') => 'parts only',
            str_contains($c, 'SALVAGE') || str_contains($c, 'SLVG') => 'salvage',
            default => 'clean',
        };
    }

    private function severity(string $damage): string
    {
        $d = Str::lower($damage);
        $severe = ['rollover', 'flood', 'water', 'burn', 'all over', 'переворот', 'затопление', 'сгорел'];
        $minor = ['minor', 'hail', 'vandal', 'normal wear', 'незначительны', 'вандализм', 'нормальный', 'град'];
        foreach ($severe as $s) {
            if (str_contains($d, $s)) {
                return 'severe';
            }
        }
        foreach ($minor as $s) {
            if (str_contains($d, $s)) {
                return 'minor';
            }
        }
        return $d === '' ? 'moderate' : 'moderate';
    }
}

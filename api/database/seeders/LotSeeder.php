<?php

namespace Database\Seeders;

use App\Models\Lot;
use Illuminate\Database\Seeder;

class LotSeeder extends Seeder
{
    public function run(): void
    {
        // Bulk realistic inventory.
        Lot::factory()->count(120)->create();

        // A few hand-tuned lots that satisfy the canonical demo query:
        // "$8,000 total, reliable family crossover, low damage, near Texas".
        $demo = [
            [
                'title' => '2016 Toyota RAV4 LE', 'make' => 'Toyota', 'model' => 'RAV4',
                'year' => 2016, 'body_type' => 'crossover', 'trim' => 'LE',
                'damage_primary' => 'minor dents/scratches', 'damage_severity' => 'minor',
                'odometer' => 98000, 'title_status' => 'clean', 'runs_and_drives' => true,
                'location_city' => 'Houston', 'location_state' => 'TX',
                'current_bid' => 5200, 'estimated_fees' => 875, 'estimated_repair' => 600,
                'retail_value' => 14500,
            ],
            [
                'title' => '2015 Honda CR-V EX', 'make' => 'Honda', 'model' => 'CR-V',
                'year' => 2015, 'body_type' => 'crossover', 'trim' => 'EX',
                'damage_primary' => 'hail', 'damage_severity' => 'minor',
                'odometer' => 112000, 'title_status' => 'clean', 'runs_and_drives' => true,
                'location_city' => 'Dallas', 'location_state' => 'TX',
                'current_bid' => 4800, 'estimated_fees' => 826, 'estimated_repair' => 500,
                'retail_value' => 13200,
            ],
            [
                'title' => '2017 Nissan Rogue SV', 'make' => 'Nissan', 'model' => 'Rogue',
                'year' => 2017, 'body_type' => 'crossover', 'trim' => 'SV',
                'damage_primary' => 'rear end', 'damage_severity' => 'moderate',
                'odometer' => 87000, 'title_status' => 'salvage', 'runs_and_drives' => true,
                'location_city' => 'San Antonio', 'location_state' => 'TX',
                'current_bid' => 4200, 'estimated_fees' => 754, 'estimated_repair' => 1900,
                'retail_value' => 12800,
            ],
        ];

        foreach ($demo as $i => $d) {
            Lot::factory()->create(array_merge($d, [
                'source' => 'mock',
                'lot_number' => 'DEMO-' . (1000 + $i),
                'auction_ends_at' => now()->addDays(3 + $i),
                'buy_now_price' => null,
            ]));
        }
    }
}

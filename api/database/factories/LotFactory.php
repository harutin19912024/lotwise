<?php

namespace Database\Factories;

use App\Models\Lot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Generates believable mock auction lots so the AI pipeline + UI can be built
 * before a real authorized feed lands (Phase 1). NOT real inventory.
 *
 * @extends Factory<Lot>
 */
class LotFactory extends Factory
{
    protected $model = Lot::class;

    /** make => [models...] with their typical body type. */
    private const CATALOG = [
        'Toyota'    => [['Camry', 'sedan'], ['Corolla', 'sedan'], ['RAV4', 'crossover'], ['Highlander', 'suv'], ['Tacoma', 'truck']],
        'Honda'     => [['Civic', 'sedan'], ['Accord', 'sedan'], ['CR-V', 'crossover'], ['Pilot', 'suv'], ['Odyssey', 'minivan']],
        'Ford'      => [['Fusion', 'sedan'], ['Escape', 'crossover'], ['Explorer', 'suv'], ['F-150', 'truck'], ['Focus', 'hatchback']],
        'Chevrolet' => [['Malibu', 'sedan'], ['Equinox', 'crossover'], ['Tahoe', 'suv'], ['Silverado', 'truck'], ['Cruze', 'sedan']],
        'Nissan'    => [['Altima', 'sedan'], ['Rogue', 'crossover'], ['Pathfinder', 'suv'], ['Sentra', 'sedan'], ['Frontier', 'truck']],
        'Hyundai'   => [['Elantra', 'sedan'], ['Tucson', 'crossover'], ['Santa Fe', 'suv'], ['Sonata', 'sedan']],
    ];

    // Copart-canonical primary-damage labels (English equivalents of the CSV).
    private const DAMAGE = [
        'none'     => ['Normal Wear'],
        'minor'    => ['Minor Dent/Scratches', 'Hail', 'Vandalism'],
        'moderate' => ['Front End', 'Rear End', 'Side', 'Undercarriage'],
        'severe'   => ['Front End', 'Rollover', 'All Over', 'Water/Flood', 'Burn-Engine'],
    ];

    // Raw Copart title codes, keyed by our normalized title_status (from the CSV).
    private const TITLE_CODES = [
        'clean'      => ['CERTIFICATE OF TITLE'],
        'salvage'    => ['SALVAGE CERTIFICATE OF TITLE', 'CERT OF TITLE - SALVAGE', 'SALVAGE VEHICLE TITLE'],
        'rebuilt'    => ['CERT OF TITLE SLVG REBUILDABLE'],
        'parts only' => ['CERTIFICATE OF DESTRUCTION'],
    ];

    // "<displacement>L <cylinders>" — exactly the CSV "Engine type" format.
    private const ENGINES = [
        '1.5L 4', '1.8L 4', '2.0L 4', '2.4L 4', '2.5L 4', '3.5L 6', '3.6L 6', '5.7L 8',
    ];

    /** [city, state] yards, weighted toward a few states for realistic clustering. */
    private const YARDS = [
        ['Houston', 'TX'], ['Dallas', 'TX'], ['San Antonio', 'TX'],
        ['Los Angeles', 'CA'], ['Sacramento', 'CA'],
        ['Phoenix', 'AZ'], ['Atlanta', 'GA'], ['Orlando', 'FL'],
        ['Chicago', 'IL'], ['Newark', 'NJ'],
    ];

    public function definition(): array
    {
        $make = fake()->randomElement(array_keys(self::CATALOG));
        [$model, $bodyType] = fake()->randomElement(self::CATALOG[$make]);
        $year = fake()->numberBetween(2008, 2021);

        $severity = fake()->randomElement(['none', 'minor', 'minor', 'moderate', 'moderate', 'severe']);
        $damagePrimary = fake()->randomElement(self::DAMAGE[$severity]);

        // Money scales with year and inversely with damage severity.
        $repairBySeverity = ['none' => 0, 'minor' => 600, 'moderate' => 2200, 'severe' => 5500];
        $base = ($year - 2007) * 380;                              // newer => pricier
        $currentBid = max(500, $base - $repairBySeverity[$severity] + fake()->numberBetween(-700, 900));
        $fees = round($currentBid * 0.12 + 250, 2);               // rough buyer-fee model
        $repair = $repairBySeverity[$severity] === 0
            ? null
            : $repairBySeverity[$severity] + fake()->numberBetween(-300, 800);

        [$city, $state] = fake()->randomElement(self::YARDS);
        $titleStatus = $severity === 'severe'
            ? fake()->randomElement(['salvage', 'parts only'])
            : fake()->randomElement(['clean', 'clean', 'salvage', 'rebuilt']);

        $lotNumber = (string) fake()->unique()->numberBetween(40000000, 89999999);
        $engine = fake()->randomElement(self::ENGINES);
        $cylinders = (int) substr($engine, -1);
        $slug = strtolower("{$year}-{$make}-{$model}");
        $saleDate = fake()->dateTimeBetween('+1 day', '+10 days');

        return [
            'source' => 'mock',
            'lot_number' => $lotNumber,
            'lot_url' => "https://www.copart.com/lot/{$lotNumber}/{$slug}",
            'item_number' => (string) fake()->numberBetween(1, 800),
            'vin' => strtoupper(fake()->bothify('?#?##?#?#?')).'******', // masked like the CSV
            'title' => "{$year} {$make} {$model}",
            'make' => $make,
            'model' => $model,
            'year' => $year,
            'body_type' => $bodyType,
            'trim' => fake()->randomElement(['LE', 'SE', 'XLE', 'Sport', 'Limited', 'Base', null]),
            'engine' => $engine,
            'cylinders' => $cylinders,
            'fuel_type' => fake()->randomElement(['Gas', 'Gas', 'Gas', 'Hybrid', 'Diesel', 'Electric']),
            'drive' => fake()->randomElement(['FWD', 'FWD', 'AWD', 'RWD', '4WD']),
            'color' => fake()->randomElement(['White', 'Black', 'Silver', 'Gray', 'Blue', 'Red']),
            'damage_primary' => $damagePrimary,
            'secondary_damage' => fake()->boolean(30) ? fake()->randomElement(self::DAMAGE['moderate']) : null,
            'damage_severity' => $severity,
            'odometer' => fake()->numberBetween(15000, 210000),
            'odometer_brand' => fake()->randomElement(['ACTUAL', 'ACTUAL', 'ACTUAL', 'NOT ACTUAL', 'EXEMPT']),
            'title_status' => $titleStatus,
            'title_code' => fake()->randomElement(self::TITLE_CODES[$titleStatus]),
            'title_state' => $state,
            'runs_and_drives' => $severity !== 'severe' && fake()->boolean(72),
            'has_keys' => fake()->boolean(80),
            'location_city' => $city,
            'location_state' => $state,
            'sale_name' => strtoupper("{$state} - {$city}"),
            'sale_date' => $saleDate,
            'auto_grade' => fake()->randomElement(['0', '0', '2.5', '3.0', '4.5', '6.0']),
            'sale_color' => fake()->randomElement(['N/A', 'Green', 'Yellow', 'Red']),
            'announcements' => fake()->boolean(20)
                ? fake()->randomElement(['Run and Drive', 'Engine Start Program', 'Enhanced Vehicles'])
                : null,
            'current_bid' => $currentBid,
            'estimated_fees' => $fees,
            'estimated_repair' => $repair,
            'retail_value' => round($currentBid * fake()->randomFloat(2, 1.8, 3.2), 2),
            'buy_now_price' => fake()->boolean(30) ? round($currentBid * 1.4, 2) : null,
            'photo_urls' => [
                "https://picsum.photos/seed/{$make}{$model}{$year}a/640/480",
                "https://picsum.photos/seed/{$make}{$model}{$year}b/640/480",
            ],
            'auction_ends_at' => $saleDate,
        ];
    }
}

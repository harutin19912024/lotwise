<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Best-effort body-type inference from a model name.
 *
 * The Copart member CSV export carries no body-style column, so when importing
 * we derive it from the model (an authorized feed would provide it directly).
 * Unknown models fall back to "other".
 */
class BodyType
{
    /**
     * Ordered keyword → body_type. First keyword CONTAINED in the model wins,
     * so multi-word/specific entries are listed before generic ones.
     *
     * @var array<string, string>
     */
    private const MAP = [
        // Trucks
        'F-150' => 'truck', 'F-250' => 'truck', 'F-350' => 'truck', 'F150' => 'truck',
        'SILVERADO' => 'truck', 'SIERRA' => 'truck', 'TACOMA' => 'truck', 'TUNDRA' => 'truck',
        'FRONTIER' => 'truck', 'COLORADO' => 'truck', 'CANYON' => 'truck', 'RANGER' => 'truck',
        'TITAN' => 'truck', 'RIDGELINE' => 'truck', 'GLADIATOR' => 'truck', 'MAVERICK' => 'truck',
        'AVALANCHE' => 'truck', 'DAKOTA' => 'truck', 'RAM' => 'truck', '1500' => 'truck',
        '2500' => 'truck', '3500' => 'truck',
        // Minivans
        'GRAND CARAVAN' => 'minivan', 'CARAVAN' => 'minivan', 'ODYSSEY' => 'minivan',
        'SIENNA' => 'minivan', 'PACIFICA' => 'minivan', 'SEDONA' => 'minivan',
        'CARNIVAL' => 'minivan', 'QUEST' => 'minivan', 'TOWN & COUNTRY' => 'minivan',
        // Coupes / sports
        'CORVETTE' => 'coupe', 'MUSTANG' => 'coupe', 'CAMARO' => 'coupe', 'CHALLENGER' => 'coupe',
        'SUPRA' => 'coupe', 'GT-R' => 'coupe', 'BRZ' => 'coupe', '86' => 'coupe',
        // Crossovers / SUVs
        'RAV4' => 'crossover', 'CR-V' => 'crossover', 'CRV' => 'crossover', 'HR-V' => 'crossover',
        'ESCAPE' => 'crossover', 'ROGUE' => 'crossover', 'TUCSON' => 'crossover',
        'EQUINOX' => 'crossover', 'CX-5' => 'crossover', 'CX-9' => 'crossover',
        'FORESTER' => 'crossover', 'OUTBACK' => 'crossover', 'EDGE' => 'crossover',
        'ENCORE' => 'crossover', 'COMPASS' => 'crossover', 'RENEGADE' => 'crossover',
        'KONA' => 'crossover', 'SELTOS' => 'crossover', 'SOUL' => 'crossover',
        'TRAX' => 'crossover', 'KICKS' => 'crossover', 'ECOSPORT' => 'crossover',
        'VENZA' => 'crossover', 'MURANO' => 'crossover', 'SANTA FE' => 'crossover',
        'SORENTO' => 'crossover', 'SPORTAGE' => 'crossover', 'TIGUAN' => 'crossover',
        'CHEROKEE' => 'suv', 'GRAND CHEROKEE' => 'suv', 'WRANGLER' => 'suv',
        'HIGHLANDER' => 'suv', 'PILOT' => 'suv', 'EXPLORER' => 'suv', 'TAHOE' => 'suv',
        'SUBURBAN' => 'suv', 'PATHFINDER' => 'suv', '4RUNNER' => 'suv', 'SEQUOIA' => 'suv',
        'EXPEDITION' => 'suv', 'ARMADA' => 'suv', 'TELLURIDE' => 'suv', 'PALISADE' => 'suv',
        'ATLAS' => 'suv', 'TRAVERSE' => 'suv', 'ENCLAVE' => 'suv', 'DURANGO' => 'suv',
        'BRONCO' => 'suv', 'BLAZER' => 'suv',
        // Hatchbacks
        'GOLF' => 'hatchback', 'FIT' => 'hatchback', 'YARIS' => 'hatchback',
        'VELOSTER' => 'hatchback', 'IMPREZA' => 'hatchback',
        // Sedans
        'COROLLA' => 'sedan', 'CAMRY' => 'sedan', 'AVALON' => 'sedan', 'CIVIC' => 'sedan',
        'ACCORD' => 'sedan', 'ALTIMA' => 'sedan', 'SENTRA' => 'sedan', 'MAXIMA' => 'sedan',
        'VERSA' => 'sedan', 'SONATA' => 'sedan', 'ELANTRA' => 'sedan', 'ACCENT' => 'sedan',
        'MALIBU' => 'sedan', 'IMPALA' => 'sedan', 'CRUZE' => 'sedan', 'FUSION' => 'sedan',
        'FOCUS' => 'sedan', 'JETTA' => 'sedan', 'PASSAT' => 'sedan', 'OPTIMA' => 'sedan',
        'FORTE' => 'sedan', 'K5' => 'sedan', 'LEGACY' => 'sedan', 'CHARGER' => 'sedan',
        'DART' => 'sedan', '200' => 'sedan', '300' => 'sedan', 'MODEL 3' => 'sedan',
        'MODEL S' => 'sedan', 'C-CLASS' => 'sedan', 'E-CLASS' => 'sedan',
        // Tesla / EV crossovers
        'MODEL Y' => 'crossover', 'MODEL X' => 'suv',
        // Luxury — SUVs / crossovers (listed before short sedan codes)
        'MDX' => 'suv', 'RDX' => 'crossover', 'MKX' => 'crossover', 'MKC' => 'crossover',
        'NAVIGATOR' => 'suv', 'AVIATOR' => 'suv', 'CORSAIR' => 'crossover',
        'ESCALADE' => 'suv', 'XT4' => 'crossover', 'XT5' => 'crossover', 'XT6' => 'suv', 'SRX' => 'crossover',
        'STELVIO' => 'crossover', 'MACAN' => 'crossover', 'CAYENNE' => 'suv',
        'GLA' => 'crossover', 'GLB' => 'crossover', 'GLC' => 'crossover', 'GLE' => 'suv', 'GLS' => 'suv', 'GL' => 'suv',
        'X1' => 'crossover', 'X2' => 'crossover', 'X3' => 'crossover', 'X4' => 'crossover',
        'X5' => 'suv', 'X6' => 'suv', 'X7' => 'suv',
        'Q3' => 'crossover', 'Q5' => 'crossover', 'Q7' => 'suv', 'Q8' => 'suv', 'E-TRON' => 'crossover',
        'RX' => 'crossover', 'NX' => 'crossover', 'UX' => 'crossover', 'GX' => 'suv', 'LX' => 'suv',
        'QX' => 'suv', 'YUKON' => 'suv', 'ACADIA' => 'suv', 'TERRAIN' => 'crossover', 'ENVISION' => 'crossover',
        'CX-30' => 'crossover', 'CX-50' => 'crossover', 'CX-90' => 'suv',
        // Luxury — coupes
        'M3' => 'coupe', 'M4' => 'coupe', 'M8' => 'coupe', 'GT-R' => 'coupe', '370Z' => 'coupe', '350Z' => 'coupe',
        // Luxury — sedans
        'TLX' => 'sedan', 'ILX' => 'sedan', 'RLX' => 'sedan', 'TSX' => 'sedan', 'TL' => 'sedan', '3.5RL' => 'sedan',
        'INTEGRA' => 'sedan', 'GIULIA' => 'sedan', 'A3' => 'sedan', 'A4' => 'sedan', 'A5' => 'coupe',
        'A6' => 'sedan', 'A7' => 'sedan', 'A8' => 'sedan', 'S4' => 'sedan', 'S5' => 'coupe',
        '3 SERIES' => 'sedan', '5 SERIES' => 'sedan', '7 SERIES' => 'sedan', '328I' => 'sedan',
        '335I' => 'sedan', '528I' => 'sedan', '530I' => 'sedan',
        'C-CLASS' => 'sedan', 'C300' => 'sedan', 'E350' => 'sedan', 'S-CLASS' => 'sedan', 'CLA' => 'sedan', 'CLS' => 'sedan',
        'ES' => 'sedan', 'IS' => 'sedan', 'GS' => 'sedan', 'LS' => 'sedan',
        'Q50' => 'sedan', 'Q60' => 'coupe', 'G35' => 'sedan', 'G37' => 'coupe',
        'CTS' => 'sedan', 'ATS' => 'sedan', 'CT' => 'sedan', 'XTS' => 'sedan', 'STS' => 'sedan',
        'MAZDA3' => 'sedan', 'MAZDA6' => 'sedan', 'MAZDA 3' => 'sedan', 'MAZDA 6' => 'sedan',
        'ELANTRA GT' => 'hatchback', 'GENESIS' => 'sedan', 'STINGER' => 'sedan',
        '200' => 'sedan', 'PT CRUISER' => 'hatchback',
        // More makes — SUVs / crossovers
        'OUTLANDER' => 'crossover', 'ECLIPSE CROSS' => 'crossover', 'XC40' => 'crossover',
        'XC60' => 'crossover', 'XC90' => 'suv', 'F-PACE' => 'crossover', 'E-PACE' => 'crossover',
        'I-PACE' => 'crossover', 'DISCOVERY' => 'suv', 'DEFENDER' => 'suv', 'EVOQUE' => 'crossover',
        'VELAR' => 'crossover', 'RANGE ROVER' => 'suv', 'LR4' => 'suv', 'LR2' => 'crossover',
        'LEVANTE' => 'suv', 'GV70' => 'crossover', 'GV80' => 'suv', 'NAUTILUS' => 'crossover',
        'CONTINENTAL GT' => 'coupe', 'BENTAYGA' => 'suv', 'URUS' => 'suv', 'CULLINAN' => 'suv',
        'JOURNEY' => 'crossover', 'PATRIOT' => 'crossover', 'LIBERTY' => 'suv', 'COMMANDER' => 'suv',
        'PASSPORT' => 'suv', 'ELEMENT' => 'crossover', 'XTERRA' => 'suv', 'JUKE' => 'crossover',
        'C-HR' => 'crossover', 'LAND CRUISER' => 'suv', 'VENUE' => 'crossover', 'NIRO' => 'crossover',
        'TRAILBLAZER' => 'crossover', 'ID.4' => 'crossover', 'EOS' => 'coupe', 'TAOS' => 'crossover',
        'GLK' => 'crossover', 'ML' => 'suv', 'EX' => 'crossover', 'FX' => 'crossover',
        'SAVANA' => 'van', 'EXPRESS' => 'van', 'TRANSIT' => 'van', 'PROMASTER' => 'van', 'METRIS' => 'van',
        'SPRINTER' => 'van', 'NV200' => 'van',
        // More makes — sedans
        'LANCER' => 'sedan', 'LACROSSE' => 'sedan', 'REGAL' => 'sedan', 'VERANO' => 'sedan',
        'MKZ' => 'sedan', 'MKS' => 'sedan', 'CONTINENTAL' => 'sedan', 'S60' => 'sedan', 'S90' => 'sedan',
        'XE' => 'sedan', 'XF' => 'sedan', 'XJ' => 'sedan', 'PANAMERA' => 'sedan', 'TAYCAN' => 'sedan',
        'GHIBLI' => 'sedan', 'QUATTROPORTE' => 'sedan', 'G70' => 'sedan', 'G80' => 'sedan', 'G90' => 'sedan',
        'ARTEON' => 'sedan', 'SONIC' => 'sedan', 'SPARK' => 'hatchback', 'BOLT' => 'hatchback',
        'IONIQ' => 'hatchback', 'PRIUS' => 'hatchback', 'INSIGHT' => 'sedan', 'LEAF' => 'hatchback',
        'COOPER' => 'hatchback', '500' => 'hatchback', 'BEETLE' => 'hatchback', 'MIRAGE' => 'hatchback',
        // More makes — coupes / sports
        '911' => 'coupe', '718' => 'coupe', 'CAYMAN' => 'coupe', 'BOXSTER' => 'coupe',
        'S2000' => 'coupe', 'GT' => 'coupe', 'VIPER' => 'coupe', 'F-TYPE' => 'coupe',
        // More makes — trucks
        'DURANGO' => 'suv', 'PROMASTER CITY' => 'van',
    ];

    public static function guess(?string $model): string
    {
        $m = Str::upper(trim((string) $model));
        if ($m === '') {
            return 'other';
        }
        foreach (self::MAP as $needle => $type) {
            if (str_contains($m, $needle)) {
                return $type;
            }
        }
        return 'other';
    }
}

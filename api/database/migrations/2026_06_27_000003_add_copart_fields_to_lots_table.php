<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Align `lots` with the fields an authorized Copart/IAAI feed (and the member
 * CSV export) actually provides, so the real feed integration is a near drop-in.
 * Column ↔ CSV mapping is documented on the admin "Feed fields" page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lots', function (Blueprint $table) {
            // Provenance / links
            $table->string('lot_url')->nullable()->after('lot_number');
            $table->string('item_number')->nullable()->after('lot_url'); // sale grid position

            // Powertrain (CSV: "Engine type" e.g. "2.0L 4", "Cylinders")
            $table->string('engine')->nullable()->after('trim');
            $table->unsignedTinyInteger('cylinders')->nullable()->after('engine');
            $table->string('fuel_type')->nullable()->after('cylinders');   // Gas/Hybrid/Diesel/EV
            $table->string('drive')->nullable()->after('fuel_type');       // FWD/AWD/RWD/4WD
            $table->string('color')->nullable()->after('drive');           // exterior color

            // Condition (CSV: "Damage description", "Odometer description")
            $table->string('secondary_damage')->nullable()->after('damage_primary');
            $table->string('odometer_brand')->nullable()->after('odometer'); // ACTUAL/NOT ACTUAL/EXEMPT
            $table->boolean('has_keys')->nullable()->after('runs_and_drives');

            // Title (CSV: "Certificate of title code")
            $table->string('title_code')->nullable()->after('title_status'); // raw Copart code
            $table->char('title_state', 2)->nullable()->after('title_code');

            // Sale (CSV: "Sale name", "Sale date", "AutoGrade", "Sale color", "Announcements")
            $table->string('sale_name')->nullable()->after('location_state'); // yard e.g. "FL - CLEWISTON"
            $table->timestamp('sale_date')->nullable()->after('sale_name');
            $table->string('auto_grade')->nullable()->after('sale_date');     // Copart AutoGrade
            $table->string('sale_color')->nullable()->after('auto_grade');    // lane/run color
            $table->text('announcements')->nullable()->after('sale_color');
        });
    }

    public function down(): void
    {
        Schema::table('lots', function (Blueprint $table) {
            $table->dropColumn([
                'lot_url', 'item_number', 'engine', 'cylinders', 'fuel_type', 'drive',
                'color', 'secondary_damage', 'odometer_brand', 'has_keys', 'title_code',
                'title_state', 'sale_name', 'sale_date', 'auto_grade', 'sale_color', 'announcements',
            ]);
        });
    }
};

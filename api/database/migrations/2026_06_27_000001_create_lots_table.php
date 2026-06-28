<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The `lots` table — a thin, rolling index of *active* auction lots (D-004).
 *
 * One row per active lot from an authorized Copart/IAAI feed (or, for now, mock
 * data). Closed auctions are pruned; we do not archive everything ever sold.
 * The AI service hard-filters this table (Stage 2) before ranking (Stage 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lots', function (Blueprint $table) {
            $table->id();

            // Provenance
            $table->string('source')->default('mock');   // copart | iaai | mock
            $table->string('lot_number');
            $table->string('vin')->nullable();

            // Vehicle identity
            $table->string('title');                      // "2018 Toyota RAV4 LE"
            $table->string('make');
            $table->string('model');
            $table->unsignedSmallInteger('year');
            $table->string('body_type');                  // sedan|crossover|suv|truck|...
            $table->string('trim')->nullable();

            // Condition
            $table->string('damage_primary')->nullable(); // "front end", "hail", "none"
            $table->string('damage_severity')->default('moderate'); // none|minor|moderate|severe
            $table->unsignedInteger('odometer')->nullable();        // miles
            $table->string('title_status')->default('clean');       // clean|salvage|rebuilt|parts only
            $table->boolean('runs_and_drives')->default(false);

            // Location
            $table->string('location_city')->nullable();
            $table->string('location_state', 2)->nullable();        // TX, CA, ...

            // Money (budget math: bid + fees + repair [+ transport, TODO])
            $table->decimal('current_bid', 10, 2)->default(0);
            $table->decimal('estimated_fees', 10, 2)->default(0);
            $table->decimal('estimated_repair', 10, 2)->nullable();
            $table->decimal('retail_value', 10, 2)->nullable();     // est. clean retail
            $table->decimal('buy_now_price', 10, 2)->nullable();

            // Media + lifecycle
            $table->jsonb('photo_urls')->nullable();
            $table->timestamp('auction_ends_at')->nullable();

            $table->timestamps();

            $table->unique(['source', 'lot_number']);
            $table->index(['body_type', 'year']);
            $table->index('location_state');
            $table->index('auction_ends_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};

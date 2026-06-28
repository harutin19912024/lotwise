<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An active auction lot (see the create_lots_table migration).
 *
 * `estimated_total` is the budget-math figure the product cares about:
 * current bid + buyer fees + estimated repair. (Transport is a TODO — Phase 2.)
 */
class Lot extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'year' => 'integer',
        'odometer' => 'integer',
        'cylinders' => 'integer',
        'runs_and_drives' => 'boolean',
        'has_keys' => 'boolean',
        'current_bid' => 'decimal:2',
        'estimated_fees' => 'decimal:2',
        'estimated_repair' => 'decimal:2',
        'retail_value' => 'decimal:2',
        'buy_now_price' => 'decimal:2',
        'photo_urls' => 'array',
        'auction_ends_at' => 'datetime',
        'sale_date' => 'datetime',
    ];

    protected $appends = ['estimated_total'];

    /** All-in cost estimate used for budget feasibility + ranking. */
    public function getEstimatedTotalAttribute(): float
    {
        return (float) $this->current_bid
            + (float) $this->estimated_fees
            + (float) ($this->estimated_repair ?? 0);
    }

    /** Scope: only lots whose auction hasn't ended (the rolling active set).
     *  Relaxed in eval (historical API data) via config('lotwise.active_only'). */
    public function scopeActive($query)
    {
        if (! config('lotwise.active_only', true)) {
            return $query;
        }

        return $query->where('auction_ends_at', '>', now());
    }
}

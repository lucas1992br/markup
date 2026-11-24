<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Records an activity for every create/update/delete, logging only the fillable attributes that changed.
 */
trait AuditsChanges
{
    use LogsActivity;

    /**
     * Log fillable attributes, only the dirty ones, and skip saves that change nothing.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}

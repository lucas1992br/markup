<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $marketplace_account_id
 * @property int $import_type_id
 * @property int $import_status_id
 * @property string $file_path
 * @property string $original_filename
 * @property int $total_rows
 * @property int $ok_rows
 * @property int $error_rows
 * @property string|null $failure_message
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read MarketplaceAccount $marketplaceAccount
 * @property-read ImportType $importType
 * @property-read ImportStatus $importStatus
 * @property-read Collection<int, ImportError> $errors
 * @property-read Collection<int, Order> $orders
 */
#[Fillable([
    'user_id',
    'marketplace_account_id',
    'import_type_id',
    'import_status_id',
    'file_path',
    'original_filename',
    'total_rows',
    'ok_rows',
    'error_rows',
    'failure_message',
    'started_at',
    'finished_at',
])]
class Import extends Model
{
    /** @use HasFactory<ImportFactory> */
    use HasFactory;

    /**
     * Defaults mirroring the database, so unsaved and freshly created models expose them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'total_rows' => 0,
        'ok_rows' => 0,
        'error_rows' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'ok_rows' => 'integer',
            'error_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Scope the query to imports still waiting or being processed (status not final).
     *
     * @param  Builder<Import>  $query
     */
    #[Scope]
    protected function running(Builder $query): void
    {
        $query->whereRelation('importStatus', 'is_final', false);
    }

    /**
     * Get the user who uploaded the spreadsheet.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the store account the spreadsheet belongs to.
     *
     * @return BelongsTo<MarketplaceAccount, $this>
     */
    public function marketplaceAccount(): BelongsTo
    {
        return $this->belongsTo(MarketplaceAccount::class);
    }

    /**
     * Get the kind of spreadsheet imported.
     *
     * @return BelongsTo<ImportType, $this>
     */
    public function importType(): BelongsTo
    {
        return $this->belongsTo(ImportType::class);
    }

    /**
     * Get the processing status of the import.
     *
     * @return BelongsTo<ImportStatus, $this>
     */
    public function importStatus(): BelongsTo
    {
        return $this->belongsTo(ImportStatus::class);
    }

    /**
     * Get the rows rejected while processing the spreadsheet.
     *
     * @return HasMany<ImportError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    /**
     * Get the orders created or updated by this import.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Determine whether the import reached a status that will not change anymore.
     */
    public function isFinal(): bool
    {
        return $this->importStatus->is_final;
    }

    /**
     * Move the import to the given status and persist it, stamping when processing started and finished.
     */
    public function markAs(string $statusSlug): static
    {
        $status = ImportStatus::fromSlug($statusSlug);

        $this->importStatus()->associate($status);

        if ($statusSlug === ImportStatus::PROCESSING) {
            $this->started_at ??= now();
        }

        if ($status->is_final) {
            $this->finished_at = now();
        }

        $this->save();

        return $this;
    }
}

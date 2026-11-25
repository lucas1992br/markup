<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_final
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Import> $imports
 */
#[Fillable(['name', 'slug', 'is_final'])]
class ImportStatus extends LookupModel
{
    public const string PENDING = 'pendente';

    public const string PROCESSING = 'processando';

    public const string COMPLETED = 'concluida';

    public const string COMPLETED_WITH_ERRORS = 'concluida_com_erros';

    public const string FAILED = 'falhou';

    /**
     * Badge color of each status on the import screens.
     *
     * @var array<string, string>
     */
    public const array BADGE_COLORS = [
        self::PENDING => 'slate',
        self::PROCESSING => 'blue',
        self::COMPLETED => 'green',
        self::COMPLETED_WITH_ERRORS => 'amber',
        self::FAILED => 'red',
    ];

    /**
     * Color of the badge that represents this status.
     */
    public function badgeColor(): string
    {
        return self::BADGE_COLORS[$this->slug] ?? 'gray';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_final' => 'boolean',
        ];
    }

    /**
     * Get the imports in this status.
     *
     * @return HasMany<Import, $this>
     */
    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }
}

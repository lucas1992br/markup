<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\ImportStatus;
use App\Models\ImportType;
use App\Models\MarketplaceAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Import>
 */
class ImportFactory extends Factory
{
    /**
     * Define the model's default state (a pending orders spreadsheet).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'marketplace_account_id' => MarketplaceAccount::factory(),
            'import_type_id' => fn (): int => ImportType::fromSlug(ImportType::ORDERS)->id,
            'import_status_id' => fn (): int => ImportStatus::fromSlug(ImportStatus::PENDING)->id,
            'file_path' => 'imports/'.Str::uuid().'.xlsx',
            'original_filename' => 'pedidos-'.fake()->date('Y-m').'.xlsx',
            'total_rows' => 0,
            'ok_rows' => 0,
            'error_rows' => 0,
        ];
    }

    /**
     * Indicate that the spreadsheet is waiting in the queue.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'import_status_id' => ImportStatus::fromSlug(ImportStatus::PENDING)->id,
        ]);
    }

    /**
     * Indicate that the spreadsheet is being processed.
     */
    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'import_status_id' => ImportStatus::fromSlug(ImportStatus::PROCESSING)->id,
            'started_at' => now(),
        ]);
    }

    /**
     * Indicate that every row of the spreadsheet was imported.
     */
    public function completed(): static
    {
        return $this->state(function (array $attributes): array {
            $rows = fake()->numberBetween(1, 200);

            return [
                'import_status_id' => ImportStatus::fromSlug(ImportStatus::COMPLETED)->id,
                'total_rows' => $rows,
                'ok_rows' => $rows,
                'error_rows' => 0,
                'started_at' => now()->subMinute(),
                'finished_at' => now(),
            ];
        });
    }

    /**
     * Indicate that processing aborted with a failure message.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'import_status_id' => ImportStatus::fromSlug(ImportStatus::FAILED)->id,
            'failure_message' => 'Planilha em formato não reconhecido.',
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
    }
}

<?php

namespace App\Services\Profitability;

/**
 * Quadrant of the volume × margin matrix (US-5.5) and the action it recommends.
 */
enum MatrixQuadrant: string
{
    /** High volume and high margin. */
    case Protect = 'protect';

    /** High volume and low margin. */
    case ReviewPrice = 'review_price';

    /** Low volume and high margin. */
    case Invest = 'invest';

    /** Low volume and low margin. */
    case Evaluate = 'evaluate';

    /**
     * Quadrant of a SKU from whether it is at/above each cut.
     */
    public static function for(bool $isHighVolume, bool $isHighMargin): self
    {
        return match (true) {
            $isHighVolume && $isHighMargin => self::Protect,
            $isHighVolume => self::ReviewPrice,
            $isHighMargin => self::Invest,
            default => self::Evaluate,
        };
    }

    /**
     * Action shown on screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Protect => 'Proteger',
            self::ReviewPrice => 'Revisar preço',
            self::Invest => 'Investir',
            self::Evaluate => 'Avaliar',
        };
    }

    /**
     * Description of the quadrant shown on screen.
     */
    public function description(): string
    {
        return match ($this) {
            self::Protect => 'Alto volume e alta margem',
            self::ReviewPrice => 'Alto volume e baixa margem',
            self::Invest => 'Baixo volume e alta margem',
            self::Evaluate => 'Baixo volume e baixa margem',
        };
    }
}

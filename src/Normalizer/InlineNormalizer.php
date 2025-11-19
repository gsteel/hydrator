<?php

declare(strict_types=1);

namespace Patchlevel\Hydrator\Normalizer;

use Attribute;
use Closure;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_CLASS)]
final class InlineNormalizer implements Normalizer
{
    /**
     * @param Closure(mixed): mixed $normalize
     * @param Closure(mixed): mixed $denormalize
     */
    public function __construct(
        private readonly Closure $normalize,
        private readonly Closure $denormalize,
        private readonly bool $passNull = false,
    ) {
    }

    public function normalize(mixed $value): mixed
    {
        if (!$this->passNull && $value === null) {
            return null;
        }

        return ($this->normalize)($value);
    }

    public function denormalize(mixed $value): mixed
    {
        if (!$this->passNull && $value === null) {
            return null;
        }

        return ($this->denormalize)($value);
    }
}

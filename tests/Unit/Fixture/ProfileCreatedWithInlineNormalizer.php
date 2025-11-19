<?php

declare(strict_types=1);

namespace Patchlevel\Hydrator\Tests\Unit\Fixture;

use Patchlevel\Hydrator\Normalizer\InlineNormalizer;

final class ProfileCreatedWithInlineNormalizer
{
    public function __construct(
        #[IdNormalizer]
        public ProfileId $profileId,
        #[InlineNormalizer(
            normalize: static function (Email $email): string {
                return $email->toString();
            },
            denormalize: static function (string $value): Email {
                return Email::fromString($value);
            },
        )]
        public Email $email,
    ) {
    }
}

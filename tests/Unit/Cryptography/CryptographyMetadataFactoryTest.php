<?php

declare(strict_types=1);

namespace Patchlevel\Hydrator\Tests\Unit\Cryptography;

use Patchlevel\Hydrator\Attribute\DataSubjectId;
use Patchlevel\Hydrator\Attribute\NormalizedName;
use Patchlevel\Hydrator\Attribute\SensitiveData;
use Patchlevel\Hydrator\Cryptography\Cryptographer;
use Patchlevel\Hydrator\Cryptography\CryptographyMetadataFactory;
use Patchlevel\Hydrator\Cryptography\CryptoNormalizer;
use Patchlevel\Hydrator\Cryptography\DuplicateSubjectIdIdentifier;
use Patchlevel\Hydrator\Cryptography\SubjectIdAndSensitiveDataConflict;
use Patchlevel\Hydrator\Cryptography\SubjectIdFieldMapping;
use Patchlevel\Hydrator\Metadata\AttributeMetadataFactory;
use Patchlevel\Hydrator\Tests\Unit\Fixture\EmailNormalizer;
use Patchlevel\Hydrator\Tests\Unit\Fixture\ParentWithSensitiveDataDto;
use Patchlevel\Hydrator\Tests\Unit\Fixture\ParentWithSensitiveDataWithIdentifierDto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CryptographyMetadataFactory::class)]
final class CryptographyMetadataFactoryTest extends TestCase
{
    public function testSensitiveData(): void
    {
        $event = new class ('id', 'name') {
            public function __construct(
                #[DataSubjectId]
                #[NormalizedName('_id')]
                public string $id,
                #[SensitiveData('fallback')]
                #[NormalizedName('_name')]
                public string $name,
            ) {
            }
        };

        $cryptographer = $this->createMock(Cryptographer::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $cryptographer,
            new AttributeMetadataFactory(),
        );

        $metadata = $metadataFactory->metadata($event::class);

        self::assertArrayHasKey(SubjectIdFieldMapping::class, $metadata->extras);
        $subjectIdFieldMapping = $metadata->extras[SubjectIdFieldMapping::class];
        self::assertInstanceOf(SubjectIdFieldMapping::class, $subjectIdFieldMapping);
        self::assertEquals(['default' => '_id'], $subjectIdFieldMapping->nameToField);

        $property = $metadata->propertyForField('_name');

        self::assertInstanceOf(CryptoNormalizer::class, $property->normalizer);
        self::assertEquals(
            new CryptoNormalizer(
                $cryptographer,
                'default',
                'fallback',
            ),
            $property->normalizer,
        );
    }

    public function testSubjectIdAndSensitiveDataConflict(): void
    {
        $event = new class ('name') {
            public function __construct(
                #[DataSubjectId]
                #[SensitiveData]
                public string $name,
            ) {
            }
        };

        $this->expectException(SubjectIdAndSensitiveDataConflict::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $this->createMock(Cryptographer::class),
            new AttributeMetadataFactory(),
        );

        $metadataFactory->metadata($event::class);
    }

    public function testMultipleDataSubjectIdWithSameIdentifier(): void
    {
        $event = new class ('id', 'name') {
            public function __construct(
                #[DataSubjectId]
                public string $id,
                #[DataSubjectId]
                public string $name,
            ) {
            }
        };

        $this->expectException(DuplicateSubjectIdIdentifier::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $this->createMock(Cryptographer::class),
            new AttributeMetadataFactory(),
        );

        $metadataFactory->metadata($event::class);
    }

    public function testSensitiveDataWithMultipleDataSubjectIdWithDifferentNames(): void
    {
        $event = new class ('fooId', 'fooName', 'barId', 'barName') {
            public function __construct(
                #[DataSubjectId(name: 'foo')]
                #[NormalizedName('_fooId')]
                public string $fooId,
                #[SensitiveData('fallback', subjectIdName: 'foo')]
                #[NormalizedName('_fooName')]
                public string $fooName,
                #[DataSubjectId(name: 'bar')]
                #[NormalizedName('_barId')]
                public string $barId,
                #[SensitiveData('fallback', subjectIdName: 'bar')]
                #[NormalizedName('_barName')]
                public string $barName,
            ) {
            }
        };

        $cryptographer = $this->createMock(Cryptographer::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $cryptographer,
            new AttributeMetadataFactory(),
        );

        $metadata = $metadataFactory->metadata($event::class);

        self::assertArrayHasKey(SubjectIdFieldMapping::class, $metadata->extras);
        $subjectIdFieldMapping = $metadata->extras[SubjectIdFieldMapping::class];
        self::assertInstanceOf(SubjectIdFieldMapping::class, $subjectIdFieldMapping);
        self::assertEquals(['foo' => '_fooId', 'bar' => '_barId'], $subjectIdFieldMapping->nameToField);

        $property = $metadata->propertyForField('_fooName');

        self::assertInstanceOf(CryptoNormalizer::class, $property->normalizer);
        self::assertEquals(
            new CryptoNormalizer(
                $cryptographer,
                'foo',
                'fallback',
            ),
            $property->normalizer,
        );

        $property = $metadata->propertyForField('_barName');

        self::assertInstanceOf(CryptoNormalizer::class, $property->normalizer);
        self::assertEquals(
            new CryptoNormalizer(
                $cryptographer,
                'bar',
                'fallback',
            ),
            $property->normalizer,
        );
    }

    public function testDuplicateSubjectIdIdentifiers(): void
    {
        $event = new class ('fooId', 'fooName', 'barId', 'barName') {
            public function __construct(
                #[DataSubjectId(name: 'foo')]
                #[NormalizedName('_fooId')]
                public string $fooId,
                #[SensitiveData('fallback', subjectIdName: 'foo')]
                #[NormalizedName('_fooName')]
                public string $fooName,
                #[DataSubjectId(name: 'foo')]
                #[NormalizedName('_barId')]
                public string $barId,
                #[SensitiveData('fallback', subjectIdName: 'foo')]
                #[NormalizedName('_barName')]
                public string $barName,
            ) {
            }
        };

        $metadataFactory = new CryptographyMetadataFactory(
            $this->createMock(Cryptographer::class),
            new AttributeMetadataFactory(),
        );

        $this->expectException(DuplicateSubjectIdIdentifier::class);
        $this->expectExceptionMessageMatches('/Duplicate subject id identifier found\. Used foo for .*::fooId and .*::barId\./');
        $metadataFactory->metadata($event::class);
    }

    public function testExtendsWithSensitiveData(): void
    {
        $cryptographer = $this->createMock(Cryptographer::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $cryptographer,
            new AttributeMetadataFactory(),
        );

        $metadata = $metadataFactory->metadata(ParentWithSensitiveDataDto::class);

        self::assertCount(2, $metadata->properties);

        self::assertArrayHasKey(SubjectIdFieldMapping::class, $metadata->extras);
        $subjectIdFieldMapping = $metadata->extras[SubjectIdFieldMapping::class];
        self::assertInstanceOf(SubjectIdFieldMapping::class, $subjectIdFieldMapping);
        self::assertEquals(['default' => 'profileId'], $subjectIdFieldMapping->nameToField);

        $property = $metadata->propertyForField('email');

        self::assertInstanceOf(CryptoNormalizer::class, $property->normalizer);
        self::assertEquals(
            new CryptoNormalizer(
                $cryptographer,
                'default',
                null,
                new EmailNormalizer(),
            ),
            $property->normalizer,
        );
    }

    public function testExtendsWithSensitiveDataWithName(): void
    {
        $cryptographer = $this->createMock(Cryptographer::class);

        $metadataFactory = new CryptographyMetadataFactory(
            $cryptographer,
            new AttributeMetadataFactory(),
        );

        $metadata = $metadataFactory->metadata(ParentWithSensitiveDataWithIdentifierDto::class);

        self::assertCount(2, $metadata->properties);

        self::assertArrayHasKey(SubjectIdFieldMapping::class, $metadata->extras);
        $subjectIdFieldMapping = $metadata->extras[SubjectIdFieldMapping::class];
        self::assertInstanceOf(SubjectIdFieldMapping::class, $subjectIdFieldMapping);
        self::assertEquals(['profile' => 'profileId'], $subjectIdFieldMapping->nameToField);

        $property = $metadata->propertyForField('email');

        self::assertInstanceOf(CryptoNormalizer::class, $property->normalizer);
        self::assertEquals(
            new CryptoNormalizer(
                $cryptographer,
                'profile',
                null,
                new EmailNormalizer(),
            ),
            $property->normalizer,
        );
    }
}

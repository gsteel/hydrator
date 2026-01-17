<?php

declare(strict_types=1);

namespace Patchlevel\Hydrator\Tests\Unit\Cryptography;

use Patchlevel\Hydrator\Cryptography\Cipher\Cipher;
use Patchlevel\Hydrator\Cryptography\Cipher\CipherKey;
use Patchlevel\Hydrator\Cryptography\Cipher\CipherKeyFactory;
use Patchlevel\Hydrator\Cryptography\CryptographyMetadataFactory;
use Patchlevel\Hydrator\Cryptography\CryptographyMiddleware;
use Patchlevel\Hydrator\Cryptography\MissingSubjectId;
use Patchlevel\Hydrator\Cryptography\Store\CipherKeyNotExists;
use Patchlevel\Hydrator\Cryptography\Store\CipherKeyStore;
use Patchlevel\Hydrator\Cryptography\UnsupportedSubjectId;
use Patchlevel\Hydrator\Metadata\AttributeMetadataFactory;
use Patchlevel\Hydrator\Metadata\ClassMetadata;
use Patchlevel\Hydrator\Middleware\Stack;
use Patchlevel\Hydrator\Middleware\TransformMiddleware;
use Patchlevel\Hydrator\Tests\Unit\Fixture\SensitiveDataProfileCreated;
use Patchlevel\Hydrator\Tests\Unit\Fixture\SensitiveDataWithStringableSubjectId;
use Patchlevel\Hydrator\Tests\Unit\Fixture\StringableSubjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CryptographyMiddleware::class)]
final class CryptographyMiddlewareTest extends TestCase
{
    public function testUnsupportedSubjectId(): void
    {
        $this->expectException(UnsupportedSubjectId::class);

        $middleware = new CryptographyMiddleware();

        $middleware->hydrate(
            $this->metadata(SensitiveDataProfileCreated::class),
            ['id' => null, 'email' => 'encrypted'],
            [],
            new Stack([new TransformMiddleware()]),
        );
    }

    public function testMissingSubjectId(): void
    {
        $this->expectException(MissingSubjectId::class);

        $middleware = new CryptographyMiddleware();

        $middleware->hydrate(
            $this->metadata(SensitiveDataProfileCreated::class),
            ['email' => 'encrypted'],
            [],
            new Stack([new TransformMiddleware()]),
        );
    }

    public function testStringableSubjectId(): void
    {
        $cipherKey = new CipherKey(
            'user-123',
            'bar',
            'baz',
        );

        $cipherKeyStore = $this->createMock(CipherKeyStore::class);
        $cipherKeyStore->method('get')->willThrowException(new CipherKeyNotExists('user-123'));
        $cipherKeyStore->expects($this->once())->method('store')->with('user-123', $cipherKey);

        $cipherKeyFactory = $this->createMock(CipherKeyFactory::class);
        $cipherKeyFactory->expects($this->once())->method('__invoke')->willReturn($cipherKey);

        $cipher = $this->createMock(Cipher::class);
        $cipher->expects($this->once())->method('encrypt')->with($cipherKey, 'John Doe')
            ->willReturn('encrypted');

        $middleware = new CryptographyMiddleware();

        $subjectId = new StringableSubjectId('user-123');

        $result = $middleware->extract(
            $this->metadata(SensitiveDataWithStringableSubjectId::class),
            ['subjectId' => $subjectId, 'name' => 'John Doe'],
            [],
            new Stack([new TransformMiddleware()]),
        );

        self::assertEquals(['subjectId' => $subjectId, 'name' => 'encrypted'], $result);
    }

    /** @param class-string $class */
    private function metadata(string $class): ClassMetadata
    {
        $factory = new CryptographyMetadataFactory(
            new AttributeMetadataFactory(),
        );

        return $factory->metadata($class);
    }
}

<?php

declare(strict_types=1);

namespace App\Objecting\Tests\Unit;

use App\Objecting\Embeddable\ObjectAuditEmbeddable;
use App\Objecting\Embeddable\ObjectIdentityEmbeddable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Exception\InvalidArgumentException;

final class ObjectSystemFieldInvariantTest extends TestCase
{
    public function testCanonicalUuidRoundTripsWithoutReplacingAnExplicitSlug(): void
    {
        $identity = new ObjectIdentityEmbeddable();
        $again = new ObjectIdentityEmbeddable($identity->getObjectUuid(), 'kept-slug');

        self::assertSame($identity->getObjectUuid(), $again->getObjectUuid());
        self::assertSame(26, strlen($again->getObjectUuid()));
        self::assertSame('kept-slug', $again->getObjectSlug());
        $again->setObjectSlug('renamed-slug');
        self::assertSame($identity->getObjectUuid(), $again->getObjectUuid());
        self::assertSame('renamed-slug', $again->getObjectSlug());
    }

    public function testInvalidUuidIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid UUID.');

        new ObjectIdentityEmbeddable('not-a-uuid');
    }

    public function testAuditComparisonUsesInstantsRatherThanWallClockNumbers(): void
    {
        $chicago = new \DateTimeZone('America/Chicago');
        $utc = new \DateTimeZone('UTC');
        $created = new \DateTimeImmutable('2026-07-16 10:00:00', $chicago);
        $audit = new ObjectAuditEmbeddable($created, 'vendor-1');
        $earlierInstant = new \DateTimeImmutable('2026-07-16 14:00:00', $utc);

        try {
            $audit->touchModified($earlierInstant, 'vendor-2');
            self::fail('An earlier instant must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame(
                'Object modification timestamp cannot precede creation timestamp.',
                $exception->getMessage(),
            );
        }

        self::assertNull($audit->getModifiedAt());
        self::assertNull($audit->getModifiedBy());
        self::assertSame($created, $audit->getCreatedAt());
        self::assertSame('vendor-1', $audit->getCreatedBy());

        $laterInstant = new \DateTimeImmutable('2026-07-16 11:00:00', $chicago);
        $utcAudit = new ObjectAuditEmbeddable(new \DateTimeImmutable('2026-07-16 15:00:00', $utc), 'vendor-1');
        $utcAudit->touchModified($laterInstant, 'vendor-2');

        self::assertSame($laterInstant, $utcAudit->getModifiedAt());
        self::assertSame('vendor-2', $utcAudit->getModifiedBy());
        self::assertSame('vendor-1', $utcAudit->getCreatedBy());
    }
}

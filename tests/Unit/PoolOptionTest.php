<?php

declare(strict_types=1);

namespace SuperKernel\Pool\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SuperKernel\Pool\Capacity\CoroutineCapacity;
use SuperKernel\Pool\Config\PoolOption;
use SuperKernel\Pool\Contract\CapacityInterface;
use SuperKernel\Pool\Exception\InvalidPoolConfigurationException;
use SuperKernel\Pool\Exception\PoolException;
use SuperKernel\Pool\Pool;
use SuperKernel\Pool\Tests\Fixture\ConnectionFactory;
use SuperKernel\Pool\Tests\Support\PoolFactory;
use Throwable;

use function sprintf;

use const INF;
use const NAN;

final class PoolOptionTest extends TestCase
{
    /** @return iterable<string, array{float, string}> */
    public static function invalidTimeouts(): iterable
    {
        yield 'negative timeout' => [
            -1.0,
            'The pool wait timeout must be finite and non-negative; -1.0 given.',
        ];
        yield 'infinite timeout' => [
            INF,
            'The pool wait timeout must be finite and non-negative; INF given.',
        ];
        yield 'negative infinite timeout' => [
            -INF,
            'The pool wait timeout must be finite and non-negative; -INF given.',
        ];
        yield 'not a number' => [
            NAN,
            'The pool wait timeout must be finite and non-negative; NAN given.',
        ];
    }

    /** @throws Throwable When an invalid wait timeout is rejected */
    #[DataProvider('invalidTimeouts')]
    public function testRejectsAnInvalidWaitTimeoutBeforeAnyConnection(float $timeout, string $message): void
    {
        $factory = new ConnectionFactory();
        $capacity = new CoroutineCapacity(1);
        $option = new PoolOption($factory, $capacity, $timeout);
        try {
            new Pool($option);
            self::fail('An invalid wait timeout must be rejected before any connection is created.');
        } catch (InvalidPoolConfigurationException $exception) {
            self::assertSame($message, $exception->getMessage());
            self::assertSame([], $factory->created);
            self::assertFalse($capacity->isClosed());
        }
    }

    /** @throws Throwable When a capacity without a positive limit is rejected */
    public function testRejectsACapacityWithoutAPositiveLimit(): void
    {
        $capacity = self::createStub(CapacityInterface::class);
        $capacity->method('capacity')->willReturn(0);
        $this->expectException(InvalidPoolConfigurationException::class);
        $this->expectExceptionMessageIs(sprintf('The pool capacity must be positive; %s reports 0.', $capacity::class));
        new Pool(new PoolOption(new ConnectionFactory(), $capacity));
    }

    public function testTakesItsSizeFromTheCapacity(): void
    {
        $capacity = new CoroutineCapacity(3);
        $option = new PoolOption(new ConnectionFactory(), $capacity);
        self::assertSame($capacity, $option->capacity());
        self::assertSame(3, $option->capacity()->capacity());
    }

    /** @throws Throwable When an unexpected pool operation fails */
    public function testConstructionAndUnusedShutdownDoNotRequireACoroutine(): void
    {
        $factory = new ConnectionFactory();
        $pool = PoolFactory::create($factory);
        self::assertFalse($pool->isClosed());
        self::assertSame([], $factory->created);
        $pool->close();
        $pool->close();
        self::assertTrue($pool->isClosed());
        self::assertSame([], $factory->closed);
    }

    /** @throws Throwable When acquisition fails */
    public function testAcquisitionRequiresACoroutine(): void
    {
        $pool = PoolFactory::create(new ConnectionFactory());
        $this->expectException(PoolException::class);
        $this->expectExceptionMessageIs('Connection pool operations require an active Swoole coroutine.');
        $pool->acquire();
    }
}

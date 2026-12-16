<?php

declare(strict_types=1);

/*
 * Coretsia Framework (Monorepo)
 *
 * Project: Coretsia Framework (Monorepo)
 * Authors: Vladyslav Mudrichenko and contributors
 * Copyright (c) 2026 Vladyslav Mudrichenko
 *
 * SPDX-FileCopyrightText: 2026 Vladyslav Mudrichenko
 * SPDX-License-Identifier: Apache-2.0
 *
 * For contributors list, see git history.
 * See LICENSE and NOTICE in the project root for full license information.
 */

namespace Coretsia\Platform\Http\Tests\Unit;

use Coretsia\Platform\Http\Body\BoundedRequestBodyReader;
use Coretsia\Platform\Http\Exception\BodyTooLargeException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final class BoundedRequestBodyReaderTest extends TestCase
{
    #[DataProvider('readerApis')]
    public function testCompleteSeekableBodyAtLimitRetainsRequestAndStreamIdentity(bool $preserve): void
    {
        $payload = \str_repeat("a\0b\xff", 4096) . 'end';
        $position = 37;
        $reads = [];
        $body = $this->stream($payload, true, $position, $reads);

        self::assertSame($payload, $this->readUsingApi($body, \strlen($payload), $preserve));
        self::assertSame([8192, 8192, 4], $reads);
        self::assertSame(37, $position);
    }

    #[DataProvider('readerApis')]
    public function testEmptyBodyAndMaximumBudgetAreAccepted(bool $preserve): void
    {
        $position = 0;
        $reads = [];
        $body = $this->stream('', true, $position, $reads);

        self::assertSame('', $this->readUsingApi($body, 16_777_216, $preserve));
        self::assertSame([], $reads);
        self::assertSame(0, $position);
    }

    public function testReadConsumesCompleteUnreadNonSeekableStreamWithoutReconstruction(): void
    {
        $payload = \str_repeat('abc', 3000);
        $position = 0;
        $reads = [];
        $body = $this->stream($payload, false, $position, $reads);

        self::assertSame($payload, BoundedRequestBodyReader::read($body, 9000));
        self::assertSame([8192, 809], $reads);
        self::assertSame(9000, $position);
    }

    public function testReadPreservingReconstructsCompleteUnreadNonSeekableBodyOnImmutableRequest(): void
    {
        $payload = \str_repeat("a\0b\xff", 3000);
        $position = 0;
        $reads = [];
        $body = $this->stream($payload, false, $position, $reads);
        $replacement = $this->createStub(StreamInterface::class);
        $replacement->method('tell')->willReturn(0);
        $replacement->method('getContents')->willReturn($payload);
        $accepted = $this->createStub(ServerRequestInterface::class);
        $accepted->method('getBody')->willReturn($replacement);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::exactly(2))->method('getBody')->willReturn($body);
        $request->expects(self::once())->method('withBody')->with(self::identicalTo($replacement))
            ->willReturn($accepted);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::once())->method('createStream')->with($payload)->willReturn($replacement);

        $result = BoundedRequestBodyReader::readPreserving($request, $streams, 12000);

        self::assertSame(['request' => $accepted, 'body' => $payload], $result);
        self::assertNotSame($request, $result['request']);
        self::assertSame($body, $request->getBody());
        self::assertNotSame($body, $result['request']->getBody());
        self::assertSame(0, $result['request']->getBody()->tell());
        self::assertSame($payload, $result['request']->getBody()->getContents());
        self::assertSame([8192, 3809], $reads);
        self::assertSame(12000, $position);
    }

    #[DataProvider('overflowModes')]
    public function testOverflowReadsOnlyLimitPlusOneByteAndRestoresSeekableCursor(
        bool $seekable,
        bool $preserve,
    ): void {
        $payload = \str_repeat('x', 32_768);
        $position = $seekable ? 19 : 0;
        $reads = [];
        $body = $this->stream($payload, $seekable, $position, $reads);

        self::assertTooLarge(fn () => $this->readUsingApi($body, 8195, $preserve));
        self::assertSame([8192, 4], $reads);
        self::assertSame(8196, \array_sum($reads));
        self::assertSame($seekable ? 19 : 8196, $position);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function overflowModes(): iterable
    {
        yield 'seekable-read' => [true, false];
        yield 'seekable-preserving' => [true, true];
        yield 'non-seekable-read' => [false, false];
        yield 'non-seekable-preserving' => [false, true];
    }

    #[DataProvider('readerApis')]
    public function testConsumedNonSeekableBodyFailsBeforeReadingOrReconstruction(bool $preserve): void
    {
        $body = $this->nonSeekableWithoutReads();
        $body->expects(self::once())->method('tell')->willReturn(1);

        self::assertTooLarge(fn () => $this->readUsingApi($body, 5, $preserve));
    }

    #[DataProvider('readerApis')]
    public function testNonSeekableTellFailureIsFixedAndPrecedesReadingOrReconstruction(bool $preserve): void
    {
        $body = $this->nonSeekableWithoutReads();
        $original = new \RuntimeException('private-cursor-failure');
        $body->expects(self::once())->method('tell')->willThrowException($original);

        $failure = self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 5, $preserve));
        self::assertNotSame($original, $failure);
    }

    /** @return iterable<string, array{bool}> */
    public static function readerApis(): iterable
    {
        yield 'read' => [false];
        yield 'read-preserving' => [true];
    }

    #[DataProvider('invalidBudgets')]
    public function testInvalidByteBudgetFailsBeforeStreamOrRequestAccess(int $budget, bool $preserve): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::never())->method('isSeekable');
        $body->expects(self::never())->method('read');
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::never())->method('getBody');
        $request->expects(self::never())->method('withBody');
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('http-request-body-limit-invalid');

        if ($preserve) {
            BoundedRequestBodyReader::readPreserving($request, $streams, $budget);
        } else {
            BoundedRequestBodyReader::read($body, $budget);
        }
    }

    /** @return iterable<string, array{int, bool}> */
    public static function invalidBudgets(): iterable
    {
        foreach ([-1, 0, 16_777_217] as $budget) {
            yield 'read-' . $budget => [$budget, false];
            yield 'preserving-' . $budget => [$budget, true];
        }
    }

    public function testShortReadsAndOneTransientEmptyReadDoNotTruncateBody(): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::once())->method('isSeekable')->willReturn(false);
        $body->expects(self::once())->method('tell')->willReturn(0);
        $body->expects(self::once())->method('isReadable')->willReturn(true);
        $body->expects(self::exactly(5))->method('eof')
            ->willReturnOnConsecutiveCalls(false, false, false, false, true);
        $body->expects(self::exactly(4))->method('read')->willReturnOnConsecutiveCalls('', 'a', '', 'b');
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');
        $body->expects(self::never())->method('seek');
        $body->expects(self::never())->method('rewind');

        self::assertSame('ab', BoundedRequestBodyReader::read($body, 2));
    }

    /** @param list<string> $chunks */
    #[DataProvider('incompatibleReads')]
    public function testIncompatibleReadsFailDeterministically(array $chunks): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::once())->method('isSeekable')->willReturn(false);
        $body->expects(self::once())->method('tell')->willReturn(0);
        $body->expects(self::once())->method('isReadable')->willReturn(true);
        $body->expects(self::exactly(\count($chunks)))->method('eof')->willReturn(false);
        $body->expects(self::exactly(\count($chunks)))->method('read')->with(2)
            ->willReturnOnConsecutiveCalls(...$chunks);
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');

        self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 1, true));
    }

    /** @return iterable<string, array{list<string>}> */
    public static function incompatibleReads(): iterable
    {
        yield 'repeated-empty-without-eof' => [['', '']];
        yield 'more-bytes-than-requested' => [['abc']];
    }

    public function testUnreadableBodyFailsBeforeEofOrRead(): void
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::once())->method('isSeekable')->willReturn(false);
        $body->expects(self::once())->method('tell')->willReturn(0);
        $body->expects(self::once())->method('isReadable')->willReturn(false);
        $body->expects(self::never())->method('eof');
        $body->expects(self::never())->method('read');
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');

        self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 5, true));
    }

    #[DataProvider('throwingOperations')]
    public function testThrowingSeekableOperationsUseFixedFailureAndRestoreWhenPossible(string $operation): void
    {
        $body = $this->createMock(StreamInterface::class);
        $original = new \Error('private-' . $operation . '-failure');
        $operations = ['isSeekable', 'tell', 'rewind', 'isReadable', 'eof', 'read'];
        $failureIndex = \array_search($operation, $operations, true);
        $positionKnown = $failureIndex === false || $failureIndex >= 2;
        $expected = $failureIndex === false
            ? ['isSeekable', 'tell', 'rewind', 'isReadable', 'eof', 'seek']
            : \array_slice($operations, 0, $failureIndex + 1);
        if ($positionKnown && $operation !== 'seek') {
            $expected[] = 'seek';
        }
        $calls = [];
        foreach ([...$operations, 'seek'] as $method) {
            if (!\in_array($method, $expected, true)) {
                $body->expects(self::never())->method($method);

                continue;
            }
            $expectation = $body->expects(self::once())->method($method);
            if ($method === 'seek') {
                $expectation->with(3);
            } elseif ($method === 'read') {
                $expectation->with(6);
            }
            $expectation->willReturnCallback(static function () use ($method, $operation, $original, &$calls): mixed {
                $calls[] = $method;
                if ($method === $operation) {
                    throw $original;
                }

                return match ($method) {
                    'isSeekable', 'isReadable' => true,
                    'tell' => 3,
                    'eof' => $operation === 'seek',
                    default => null,
                };
            });
        }
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');

        $failure = self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 5, true));
        self::assertNotSame($original, $failure);
        self::assertSame($expected, $calls);
    }

    /** @return iterable<string, array{string}> */
    public static function throwingOperations(): iterable
    {
        foreach (['isSeekable', 'tell', 'rewind', 'isReadable', 'eof', 'read', 'seek'] as $operation) {
            yield $operation => [$operation];
        }
    }

    public function testRequestBodyLookupFailureDoesNotReconstructBody(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getBody')->willThrowException(new \Error('private-get-body'));
        $request->expects(self::never())->method('withBody');
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');

        self::assertInfrastructureFailure(
            static fn () => BoundedRequestBodyReader::readPreserving($request, $streams, 5),
        );
    }

    public function testIncompatibleImmutableRequestMutationUsesFixedInfrastructureFailure(): void
    {
        $position = 0;
        $reads = [];
        $body = $this->stream('abc', false, $position, $reads);
        $replacement = $this->createStub(StreamInterface::class);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getBody')->willReturn($body);
        $request->expects(self::once())->method('withBody')->with(self::identicalTo($replacement))
            ->willReturn($this->createStub(MessageInterface::class));
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::once())->method('createStream')->with('abc')->willReturn($replacement);

        self::assertInfrastructureFailure(
            static fn () => BoundedRequestBodyReader::readPreserving($request, $streams, 3),
        );
        self::assertSame([4], $reads);
        self::assertSame(3, $position);
    }

    #[DataProvider('reconstructionFailures')]
    public function testFactoryAndImmutableRequestMutationFailuresUseFixedInfrastructureFailure(
        bool $factoryFails,
    ): void {
        $position = 0;
        $reads = [];
        $body = $this->stream('abc', false, $position, $reads);
        $replacement = $this->createStub(StreamInterface::class);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->expects(self::once())->method('getBody')->willReturn($body);
        $streams = $this->createMock(StreamFactoryInterface::class);
        $factory = $streams->expects(self::once())->method('createStream')->with('abc');
        $original = new \Error('private-reconstruction-failure');
        if ($factoryFails) {
            $factory->willThrowException($original);
            $request->expects(self::never())->method('withBody');
        } else {
            $factory->willReturn($replacement);
            $request->expects(self::once())->method('withBody')->with(self::identicalTo($replacement))
                ->willThrowException($original);
        }

        $failure = self::assertInfrastructureFailure(
            static fn () => BoundedRequestBodyReader::readPreserving($request, $streams, 3),
        );
        self::assertNotSame($original, $failure);
        self::assertSame([4], $reads);
        self::assertSame(3, $position);
    }

    /** @return iterable<string, array{bool}> */
    public static function reconstructionFailures(): iterable
    {
        yield 'factory' => [true];
        yield 'with-body' => [false];
    }

    #[DataProvider('readerApis')]
    public function testPrimaryOverflowSurvivesCursorRestorationFailure(bool $preserve): void
    {
        $body = $this->seekableWithReadAndRestorationFailure(true, true);

        self::assertTooLarge(fn () => $this->readUsingApi($body, 5, $preserve));
    }

    #[DataProvider('readerApis')]
    public function testPrimaryReadFailureOriginSurvivesCursorRestorationFailure(bool $preserve): void
    {
        $body = $this->seekableWithReadAndRestorationFailure(false, false);
        $primary = self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 5, $preserve));
        $body = $this->seekableWithReadAndRestorationFailure(false, true);
        $combined = self::assertInfrastructureFailure(fn () => $this->readUsingApi($body, 5, $preserve));

        // Both failures have the same public message; the throw site must still be the primary one.
        self::assertSame($primary->getFile(), $combined->getFile());
        self::assertSame($primary->getLine(), $combined->getLine());
    }

    public function testRepeatedInvocationsRetainNoRequestStreamOrBodyState(): void
    {
        $position = 0;
        $reads = [];
        $first = $this->stream('first', true, $position, $reads);
        self::assertSame('first', $this->readUsingApi($first, 5, true));
        $failed = $this->nonSeekableWithoutReads();
        $failed->expects(self::once())->method('tell')->willThrowException(new \Error('private-cursor'));
        self::assertInfrastructureFailure(fn () => $this->readUsingApi($failed, 5, true));
        $secondPosition = 0;
        $secondReads = [];
        $second = $this->stream('z', false, $secondPosition, $secondReads);
        self::assertSame('z', BoundedRequestBodyReader::read($second, 1));
        self::assertSame([2], $secondReads);
        self::assertSame(1, $secondPosition);

        $reflection = new \ReflectionClass(BoundedRequestBodyReader::class);
        self::assertSame([], $reflection->getProperties());
        foreach ($reflection->getMethods() as $method) {
            self::assertSame([], $method->getStaticVariables());
        }
    }

    private function readUsingApi(StreamInterface $body, int $limit, bool $preserve): string
    {
        if (!$preserve) {
            return BoundedRequestBodyReader::read($body, $limit);
        }

        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getBody')->willReturn($body);
        $request->expects(self::never())->method('withBody');
        $streams = $this->createMock(StreamFactoryInterface::class);
        $streams->expects(self::never())->method('createStream');
        $result = BoundedRequestBodyReader::readPreserving($request, $streams, $limit);
        self::assertSame(['request', 'body'], \array_keys($result));
        self::assertSame($request, $result['request']);
        self::assertSame($body, $result['request']->getBody());

        return $result['body'];
    }

    /** @param list<int> $reads */
    private function stream(string $bytes, bool $seekable, int &$position, array &$reads): StreamInterface
    {
        $body = $this->createMock(StreamInterface::class);
        $initialPosition = $position;
        $body->expects(self::once())->method('isSeekable')->willReturn($seekable);
        $body->expects(self::once())->method('tell')->willReturnCallback(static function () use (&$position): int {
            return $position;
        });
        $body->expects(self::once())->method('isReadable')->willReturn(true);
        $body->expects($seekable ? self::once() : self::never())->method('rewind')
            ->willReturnCallback(static function () use (&$position): void {
                $position = 0;
            });
        $body->expects($seekable ? self::once() : self::never())->method('seek')->with($initialPosition)
            ->willReturnCallback(static function (int $offset) use (&$position): void {
                $position = $offset;
            });
        $body->method('eof')->willReturnCallback(static function () use ($bytes, &$position): bool {
            return $position >= \strlen($bytes);
        });
        $body->method('read')->willReturnCallback(
            static function (int $length) use ($bytes, &$position, &$reads): string {
                $reads[] = $length;
                $chunk = \substr($bytes, $position, $length);
                $position += \strlen($chunk);

                return $chunk;
            },
        );
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');

        return $body;
    }

    private function nonSeekableWithoutReads(): StreamInterface&MockObject
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::once())->method('isSeekable')->willReturn(false);
        foreach (['isReadable', 'rewind', 'seek', 'eof', 'read', 'getContents', '__toString'] as $method) {
            $body->expects(self::never())->method($method);
        }

        return $body;
    }

    private function seekableWithReadAndRestorationFailure(bool $overflow, bool $restoreFails): StreamInterface
    {
        $body = $this->createMock(StreamInterface::class);
        $body->expects(self::once())->method('isSeekable')->willReturn(true);
        $body->expects(self::once())->method('tell')->willReturn(3);
        $body->expects(self::once())->method('rewind');
        $body->expects(self::once())->method('isReadable')->willReturn(true);
        $body->expects(self::once())->method('eof')->willReturn(false);
        $read = $body->expects(self::once())->method('read')->with(6);
        if ($overflow) {
            $read->willReturn('abcdef');
        } else {
            $read->willThrowException(new \Error('private-read-failure'));
        }
        $restore = $body->expects(self::once())->method('seek')->with(3);
        if ($restoreFails) {
            $restore->willThrowException(new \Error('private-restoration-failure'));
        }
        $body->expects(self::never())->method('getContents');
        $body->expects(self::never())->method('__toString');

        return $body;
    }

    private static function assertTooLarge(callable $operation): void
    {
        try {
            $operation();
        } catch (BodyTooLargeException $failure) {
            self::assertSame(BodyTooLargeException::class, $failure::class);
            self::assertSame('CORETSIA_HTTP_PAYLOAD_TOO_LARGE: http-payload-too-large', $failure->getMessage());
            self::assertSame('CORETSIA_HTTP_PAYLOAD_TOO_LARGE', $failure->errorCode());
            self::assertSame('http-payload-too-large', $failure->reason());
            self::assertSame(0, $failure->getCode());
            self::assertNull($failure->getPrevious());

            return;
        }

        self::fail('Expected canonical body-size failure.');
    }

    private static function assertInfrastructureFailure(callable $operation): \RuntimeException
    {
        try {
            $operation();
        } catch (\RuntimeException $failure) {
            self::assertSame(\RuntimeException::class, $failure::class);
            self::assertSame('http-request-body-stream-invalid', $failure->getMessage());
            self::assertSame(0, $failure->getCode());
            self::assertNull($failure->getPrevious());

            return $failure;
        }

        self::fail('Expected fixed request-body infrastructure failure.');
    }
}

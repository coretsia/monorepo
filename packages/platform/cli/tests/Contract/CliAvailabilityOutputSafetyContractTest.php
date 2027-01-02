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

namespace Coretsia\Platform\Cli\Tests\Contract;

use Coretsia\Contracts\Observability\Errors\ErrorHandlerInterface;
use Coretsia\Contracts\Security\SensitiveDataRedactorInterface;
use Coretsia\Foundation\Tag\ReservedTags;
use Coretsia\Foundation\Tag\TagRegistry;
use Coretsia\Kernel\Container\Provider\ConsoleCommandAvailabilityContext;
use Coretsia\Platform\Cli\Application\CliApplication;
use Coretsia\Platform\Cli\Bootstrap\CliHostBootstrap;
use Coretsia\Platform\Cli\Catalog\CommandAvailabilityResolver;
use Coretsia\Platform\Cli\Catalog\CommandCatalog;
use Coretsia\Platform\Cli\Catalog\CommandOverrides;
use Coretsia\Platform\Cli\Catalog\CommandTagSchema;
use Coretsia\Platform\Cli\Command\HelpCommand;
use Coretsia\Platform\Cli\Command\ListCommand;
use Coretsia\Platform\Cli\Diagnostics\ExceptionRenderer;
use Coretsia\Platform\Cli\Exception\InvalidCommandTagMetaException;
use Coretsia\Platform\Cli\Mapper\CliExceptionMapper;
use Coretsia\Platform\Cli\Output\Ansi\AnsiDecorator;
use Coretsia\Platform\Cli\Output\CliOutputPolicy;
use Coretsia\Platform\Cli\Output\CommandOutputBuffer;
use Coretsia\Platform\Cli\Output\ConsoleOutputWriter;
use Coretsia\Platform\Cli\Output\Formatter\JsonFormatter;
use Coretsia\Platform\Cli\Output\Formatter\PlainFormatter;
use Coretsia\Platform\Cli\Output\Formatter\TableFormatter;
use Coretsia\Platform\Cli\Output\OutputFormatter;
use Coretsia\Platform\Cli\Provider\CliServiceProvider;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliApplicationFixtureHarness;
use Coretsia\Platform\Cli\Tests\Integration\Support\CliIntegrationTestCase;
use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerCommand;
use Coretsia\Platform\Cli\Tests\Integration\Support\RecordingCliRuntime;
use Coretsia\Platform\Http\Console\MaintenanceStatusCommand;
use Coretsia\Platform\Http\Provider\HttpConsoleServiceProvider;
use Coretsia\Platform\Redaction\Redaction\DefaultSensitiveDataRedactor;
use Coretsia\Platform\Redaction\Redaction\SensitiveKeyClassifier;
use Coretsia\Platform\Redaction\Redaction\SensitiveValueClassifier;
use Coretsia\Platform\Redaction\Redaction\StableRedactionHasher;
use Coretsia\Platform\Routing\Console\RoutesCompileCommand;
use Coretsia\Platform\Routing\Provider\RoutingConsoleServiceProvider;
use Coretsia\Platform\Worker\Console\WorkerStartCommand;
use Coretsia\Platform\Worker\Console\WorkerStatusCommand;
use Coretsia\Platform\Worker\Provider\WorkerConsoleServiceProvider;
use Coretsia\Platform\Worker\Provider\WorkerLifecycleConsoleServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;

final class CliAvailabilityOutputSafetyContractTest extends CliIntegrationTestCase
{
    private const string PRIVATE_PATH = 'C:/private/scope-safety-probe.php';
    private const string PRIVATE_TOKEN = 'tok_scopefixture123456-REDACTED';
    private const string PRIVATE_COOKIE = 'Cookie: sid=fixture-cookie-value';
    private const string PRIVATE_AUTHORIZATION = 'Authorization: Bearer fixture-auth-value';
    private const string RENDER_FAILURE = "CORETSIA_CLI_RENDER_FAILURE: render-failure\n";

    #[DataProvider('formats')]
    public function testListAndHelpExposeOnlySafeEffectiveApplicability(string $format): void
    {
        $this->expectOutputString('');
        [$cli, $runtime, $container] = $this->fixture();
        $list = $cli->run(['list', '--format=' . $format]);
        $help = $cli->run(['help', '--format=' . $format]);
        $routing = $cli->run(['help', RoutesCompileCommand::NAME, '--format=' . $format]);
        $project = $cli->run(['help', MaintenanceStatusCommand::NAME, '--format=' . $format]);
        $application = $cli->run(['help', ExternalOwnerCommand::NAME, '--format=' . $format]);
        $filtered = $cli->run(['list', '--target=web', '--format=' . $format]);

        foreach ([$list, $help, $routing, $project, $application, $filtered] as $result) {
            self::assertSame(0, $result['exit'], $result['stderr']);
            self::assertSame('', $result['stderr']);
            self::assertNotSame('', $result['stdout']);
            self::assertSafeBytes($result);
        }

        foreach ([$list, $help, $filtered] as $result) {
            self::assertStringNotContainsString(WorkerStartCommand::NAME, $result['stdout']);
            self::assertStringNotContainsString(WorkerStatusCommand::NAME, $result['stdout']);
        }

        self::assertStringContainsString(RoutesCompileCommand::NAME, $filtered['stdout']);
        self::assertStringNotContainsString(MaintenanceStatusCommand::NAME, $filtered['stdout']);
        self::assertStringNotContainsString(ExternalOwnerCommand::NAME, $filtered['stdout']);

        if ($format === 'table') {
            foreach ([$list, $help] as $result) {
                self::assertMatchesRegularExpression(
                    '~\|\s*routes:compile\s*\|[^\n]*\|\s*target\s*\|\s*web\s*\|\s*--app \(required\)\s*\|\s*platform\.routing\s*\|~',
                    $result['stdout'],
                );
                self::assertMatchesRegularExpression(
                    '~\|\s*maintenance:status\s*\|[^\n]*\|\s*project\s*\|\s*\[]\s*\|\s*none\s*\|\s*platform\.http\s*\|~',
                    $result['stdout'],
                );
                self::assertMatchesRegularExpression(
                    '~\|\s*external:service\s*\|[^\n]*\|\s*console\s*\|\s*console\s*\|\s*none\s*\|\s*application\s*\|~',
                    $result['stdout'],
                );
            }
            self::assertTableApplicability($routing['stdout'], 'target', 'web', '--app (required)', 'platform.routing');
            self::assertTableApplicability($project['stdout'], 'project', '[]', 'none', 'platform.http');
            self::assertTableApplicability($application['stdout'], 'console', 'console', 'none', 'application');
        } else {
            $groups = self::payload($list, $format)['groups'];
            $listed = [];
            foreach ($groups as $rows) {
                foreach ($rows as $row) {
                    $listed[$row['name']] = $row;
                }
            }
            $helpRows = \array_column(self::payload($help, $format)['commands'], null, 'name');
            $expected = [
                RoutesCompileCommand::NAME => ['target', ['web'], 'app', 'platform.routing', $routing],
                MaintenanceStatusCommand::NAME => ['project', [], null, 'platform.http', $project],
                ExternalOwnerCommand::NAME => ['console', ['console'], null, 'application', $application],
            ];

            self::assertCount(5, $listed);
            self::assertEqualsCanonicalizing(\array_keys($listed), \array_keys($helpRows));
            foreach ($expected as $name => [$scope, $targets, $selector, $owner, $specific]) {
                $row = $listed[$name];
                self::assertSame(['name', 'owner', 'scope', 'selector', 'summary', 'targets'], \array_keys($row));
                self::assertSame(
                    [$scope, $targets, $selector, $owner],
                    [$row['scope'], $row['targets'], $row['selector'], $row['owner']]
                );
                $general = $helpRows[$name];
                self::assertSame(
                    ['group', 'name', 'owner', 'scope', 'selector', 'summary', 'targets'],
                    \array_keys($general)
                );
                unset($general['group']);
                self::assertSame($row, $general);

                $detail = self::payload($specific, $format);
                self::assertSame(
                    ['arguments', 'group', 'name', 'options', 'owner', 'scope', 'selector', 'summary', 'targets'],
                    \array_keys($detail),
                );
                self::assertSame($row, \array_intersect_key($detail, $row));
            }

            $filteredGroups = self::payload($filtered, $format)['groups'];
            self::assertSame(['routes' => [$listed[RoutesCompileCommand::NAME]]], $filteredGroups);
        }

        self::assertSame([
            ListCommand::class,
            HelpCommand::class,
            HelpCommand::class,
            HelpCommand::class,
            HelpCommand::class,
            ListCommand::class,
        ], $container->resolved);
        self::assertSame(6, $runtime->calls);
    }

    #[DataProvider('formats')]
    public function testFixedWorkerScopeUsesOnlyItsAdmittedTarget(string $format): void
    {
        $this->expectOutputString('');
        [$cli, $runtime, $container] = $this->fixture(workerEnabled: true);
        $list = $cli->run(['list', '--target=worker', '--format=' . $format]);
        $help = $cli->run(['help', WorkerStartCommand::NAME, '--format=' . $format]);

        foreach ([$list, $help] as $result) {
            self::assertSame(0, $result['exit'], $result['stderr']);
            self::assertSame('', $result['stderr']);
            self::assertSafeBytes($result);
            self::assertStringContainsString(WorkerStartCommand::NAME, $result['stdout']);
            self::assertStringNotContainsString(WorkerStatusCommand::NAME, $result['stdout']);
        }

        if ($format === 'table') {
            self::assertMatchesRegularExpression(
                '~\|\s*worker:start\s*\|[^\n]*\|\s*target\s*\|\s*worker\s*\|\s*fixed\s*\|\s*platform\.worker\s*\|~',
                $list['stdout'],
            );
            self::assertTableApplicability($help['stdout'], 'target', 'worker', 'fixed', 'platform.worker');
        } else {
            $row = self::payload($list, $format)['groups']['worker'][0];
            self::assertSame([
                'name' => WorkerStartCommand::NAME,
                'owner' => 'platform.worker',
                'scope' => 'target',
                'selector' => null,
                'summary' => WorkerStartCommand::SUMMARY,
                'targets' => ['worker'],
            ], $row);
            self::assertSame($row, \array_intersect_key(self::payload($help, $format), $row));
        }

        self::assertSame([ListCommand::class, HelpCommand::class], $container->resolved);
        self::assertSame(2, $runtime->calls);
    }

    #[DataProvider('formats')]
    public function testInvalidSelectorsAndHelpArgumentsDoNotDiscloseRawValues(string $format): void
    {
        $this->expectOutputString('');
        [$cli, $runtime, $container] = $this->fixture();

        foreach (self::privateValues() as $value) {
            foreach (
                [
                    ['list', '--target=' . $value],
                    [RoutesCompileCommand::NAME, '--app=' . $value],
                ] as $tokens
            ) {
                $result = $cli->run([...$tokens, '--format=' . $format]);
                self::assertFailure($result, $format, 'CORETSIA_CLI_INPUT_INVALID', 'cli-target-invalid');
                self::assertSame([], $container->resolved);
                self::assertSame(0, $runtime->calls);
            }
        }

        self::assertFailure(
            $cli->run([RoutesCompileCommand::NAME, '--app=api', '--format=' . $format]),
            $format,
            'CORETSIA_CLI_INPUT_INVALID',
            'cli-target-invalid',
        );
        self::assertSame([], $container->resolved);
        self::assertSame(0, $runtime->calls);

        foreach (self::privateValues() as $value) {
            self::assertFailure(
                $cli->run(['help', $value, '--format=' . $format]),
                $format,
                'CORETSIA_CLI_INPUT_INVALID',
                'cli-command-unknown',
            );
        }
        self::assertSame(\array_fill(0, \count(self::privateValues()), HelpCommand::class), $container->resolved);
        self::assertSame(\count(self::privateValues()), $runtime->calls);
    }

    #[DataProvider('formats')]
    public function testStaticSafePresentationStillPassesThroughSharedRedaction(string $format): void
    {
        $this->expectOutputString('');
        self::assertTrue(CommandTagSchema::isSafeSummary(self::PRIVATE_TOKEN));
        [$cli] = $this->fixture(overrides: [
            RoutesCompileCommand::NAME => ['summary' => self::PRIVATE_TOKEN],
        ]);

        foreach (
            [
                ['list'],
                ['help', RoutesCompileCommand::NAME],
            ] as $tokens
        ) {
            $result = $cli->run([...$tokens, '--format=' . $format]);
            self::assertSame(0, $result['exit'], $result['stderr']);
            self::assertSame('', $result['stderr']);
            self::assertSafeBytes($result);
            self::assertStringContainsString('redacted', $result['stdout']);

            if ($format !== 'table') {
                $payload = self::payload($result, $format);
                $row = $tokens[0] === 'list' ? $payload['groups']['routes'][0] : $payload;
                self::assertTrue($row['summary']['redacted']);
                self::assertSame('token', $row['summary']['kind']);
                self::assertSame('placeholder', $row['summary']['mode']);
                self::assertNull($row['summary']['hash']);
                self::assertNull($row['summary']['length']);
                self::assertSame(['web'], $row['targets']);
                self::assertSame('platform.routing', $row['owner']);
            }
        }
    }

    #[DataProvider('formats')]
    public function testMalformedMetadataIsRejectedBeforeAnyUnsafeDescriptorCanBeRendered(string $format): void
    {
        $this->expectOutputString('');
        $context = self::context();
        foreach (self::privateValues() as $value) {
            $metadata = self::metadata(RoutesCompileCommand::class);
            foreach (
                [
                    [
                        \array_replace(
                            $metadata,
                            ['scope' => \array_replace($metadata['scope'], ['selector' => $value])],
                        ),
                        'command-meta-schema-invalid',
                    ],
                    [
                        \array_replace($metadata, ['summary' => $value]),
                        $value === self::PRIVATE_TOKEN ? 'command-identity-mismatch' : 'command-meta-schema-invalid',
                    ],
                    [$metadata + ['owner' => $value], 'command-meta-schema-invalid'],
                ] as [$malformed, $reason]
            ) {
                $registry = new TagRegistry();
                $registry->add(ReservedTags::CLI_COMMAND, RoutesCompileCommand::class, meta: $malformed);

                try {
                    self::catalog($registry, $context, []);
                    self::fail('Malformed command metadata was admitted.');
                } catch (InvalidCommandTagMetaException $exception) {
                    self::assertSame('CORETSIA_CLI_INVALID_COMMAND_META', $exception->errorCode());
                    self::assertSame($reason, $exception->reason());

                    // Catalog construction precedes application dispatch. Exercise its
                    // canonical public error mapping and the same formatter and sink.
                    $descriptor = new CliExceptionMapper()->map($exception);
                    self::assertNotNull($descriptor);
                    $buffer = new CommandOutputBuffer();
                    new ExceptionRenderer()->render($descriptor, $buffer);
                    $ansi = new AnsiDecorator();
                    $output = new OutputFormatter(
                        self::redactor(),
                        new JsonFormatter(),
                        new TableFormatter(240, $ansi),
                        new PlainFormatter($ansi),
                    )->format($buffer->finalize(), null, 1, $format, false);

                    $stdout = \fopen('php://temp', 'w+');
                    $stderr = \fopen('php://temp', 'w+');
                    self::assertIsResource($stdout);
                    self::assertIsResource($stderr);
                    try {
                        new ConsoleOutputWriter($stdout, $stderr)->write($output);
                        \rewind($stdout);
                        \rewind($stderr);
                        $result = [
                            'exit' => 1,
                            'stdout' => (string) \stream_get_contents($stdout),
                            'stderr' => (string) \stream_get_contents($stderr),
                        ];
                        self::assertFailure($result, $format, $exception->errorCode(), $exception->reason());
                    } finally {
                        \fclose($stdout);
                        \fclose($stderr);
                    }
                }
            }
        }
    }

    public function testRealConsoleHostRejectsMalformedApplicationMetadataWithoutLeakingIt(): void
    {
        $root = self::consumer();

        try {
            foreach (
                [
                    'ExternalOwnerService.php',
                    'ExternalOwnerCommand.php',
                    'ExternalOwnerServiceProvider.php',
                ] as $file
            ) {
                $source = \file_get_contents(\dirname(__DIR__) . '/Integration/Support/' . $file);
                self::assertIsString($source);
                self::write($root . '/apps/' . $file, $source);
            }

            self::write(
                $root . '/apps/providers.php',
                <<<'PHP'
<?php

use Coretsia\Platform\Cli\Tests\Integration\Support\ExternalOwnerServiceProvider;

require_once __DIR__ . '/ExternalOwnerService.php';
require_once __DIR__ . '/ExternalOwnerCommand.php';
require_once __DIR__ . '/ExternalOwnerServiceProvider.php';

return ['console' => [ExternalOwnerServiceProvider::class]];
PHP,
            );

            $valid = self::execute($root . '/vendor/bin/coretsia', ['list', '--format=json']);
            self::assertSame(0, $valid['exit'], $valid['stderr']);
            self::assertStringContainsString(ExternalOwnerCommand::NAME, $valid['stdout']);

            $provider = $root . '/apps/ExternalOwnerServiceProvider.php';
            $source = \file_get_contents($provider);
            self::assertIsString($source);
            $source = \str_replace(
                "'scope' => ExternalOwnerCommand::SCOPE,",
                "'scope' => \\array_replace(ExternalOwnerCommand::SCOPE, ['selector' => " . \var_export(
                    self::PRIVATE_TOKEN,
                    true,
                ) . "]),",
                $source,
                $replacements,
            );
            self::assertSame(1, $replacements);
            self::write($provider, $source);

            foreach (['list', 'help'] as $command) {
                $result = self::execute($root . '/vendor/bin/coretsia', [$command, '--format=json']);
                self::assertSafeFailure($result, 'CORETSIA_CLI_HOST_BOOT_FAILED: host-boot-failed');
                self::assertSafeBytes($result);
            }
        } finally {
            self::removeTree($root);
        }
    }

    public function testRedactionFailureWritesOnlyFixedRenderFailureThroughExistingSink(): void
    {
        $this->expectOutputString('');
        $redactor = $this->createMock(SensitiveDataRedactorInterface::class);
        $redactor->expects(self::once())->method('redactJsonLike')->willThrowException(
            new \RuntimeException(self::PRIVATE_PATH . ' ' . self::PRIVATE_TOKEN),
        );
        [$cli, $runtime, $container] = $this->fixture(redactor: $redactor);

        self::assertRenderFailure($cli->run(['list', '--format=json']));
        self::assertSame([ListCommand::class], $container->resolved);
        self::assertSame(1, $runtime->calls);
    }

    public function testActualFormatterFailureDoesNotPublishPartialOrUnredactedOutput(): void
    {
        $this->expectOutputString('');
        // This valid redacted JSON-like payload fits the batch limits. A
        // nine-column table at width 40 has only three spare cells; a wide
        // grapheme in the last column cannot fit its one-cell allocation.
        $payload = [
            'probe' => [
                [
                    'a' => 'aa',
                    'b' => 'bb',
                    'c' => 'cc',
                    'd' => 'd',
                    'e' => 'e',
                    'f' => 'f',
                    'g' => 'g',
                    'h' => 'h',
                    'i' => '界',
                ],
            ],
        ];
        $redactor = $this->createMock(SensitiveDataRedactorInterface::class);
        $redactor->expects(self::exactly(2))->method('redactJsonLike')->willReturn($payload);
        [$cli, $runtime, $container] = $this->fixture(redactor: $redactor, width: 40);

        $json = $cli->run(['list', '--format=json']);
        self::assertSame(0, $json['exit'], $json['stderr']);
        self::assertSame($payload, self::payload($json, 'json'));

        self::assertRenderFailure($cli->run(['list', '--format=table']));
        self::assertSame([ListCommand::class, ListCommand::class], $container->resolved);
        self::assertSame(2, $runtime->calls);
    }

    public function testErrorHandlerFailureCannotFallBackToAnUnsafeOutputChannel(): void
    {
        $this->expectOutputString('');
        $handler = $this->createMock(ErrorHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willThrowException(
            new \RuntimeException(self::PRIVATE_COOKIE . ' ' . self::PRIVATE_AUTHORIZATION),
        );
        [$cli, $runtime, $container] = $this->fixture(errors: $handler);

        self::assertRenderFailure($cli->run(['list', '--target=' . self::PRIVATE_PATH, '--format=json']));
        self::assertSame([], $container->resolved);
        self::assertSame(0, $runtime->calls);
    }

    public function testAvailabilityPresentationAndFailureFallbackHaveNoAlternateOutputSink(): void
    {
        foreach (
            [
                ListCommand::class,
                HelpCommand::class,
                CommandCatalog::class,
                CommandAvailabilityResolver::class,
                CliApplication::class,
                CliHostBootstrap::class,
                ExceptionRenderer::class,
                OutputFormatter::class,
                JsonFormatter::class,
                TableFormatter::class,
                PlainFormatter::class,
            ] as $class
        ) {
            $path = new \ReflectionClass($class)->getFileName();
            self::assertIsString($path);
            $source = \file_get_contents($path);
            self::assertIsString($source);
            $code = '';

            foreach (\token_get_all($source) as $token) {
                if (\is_array($token)) {
                    self::assertNotContains($token[0], [\T_ECHO, \T_PRINT, \T_EXIT, \T_OPEN_TAG_WITH_ECHO], $class);
                    if (\in_array($token[0], [\T_COMMENT, \T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $code .= $token[1];
                } else {
                    $code .= $token;
                }
            }

            self::assertDoesNotMatchRegularExpression(
                '~(?<!->|::)(?<![A-Za-z0-9_])\\\\?(?:fwrite|fputs|fprintf|printf|vprintf|file_put_contents|readfile|error_log|print_r|var_dump|debug_zval_dump|var_export)\s*\(~',
                $code,
                $class,
            );
            self::assertDoesNotMatchRegularExpression(
                '~(?<![A-Za-z0-9_$])(?:STDOUT|STDERR)\b|(?i:php://(?:stdout|stderr))~',
                $code,
                $class,
            );
        }
    }

    /** @return iterable<string, array{string}> */
    public static function formats(): iterable
    {
        yield 'json' => ['json'];
        yield 'table' => ['table'];
        yield 'plain' => ['plain'];
    }

    /** @return list<string> */
    private static function privateValues(): array
    {
        return [self::PRIVATE_PATH, self::PRIVATE_TOKEN, self::PRIVATE_COOKIE, self::PRIVATE_AUTHORIZATION];
    }

    /** @param array{exit:int,stdout:string,stderr:string} $result */
    private static function assertSafeBytes(array $result): void
    {
        $bytes = $result['stdout'] . $result['stderr'];
        foreach (
            [
                ...self::privateValues(),
                'scope-safety-probe.php',
                'scopefixture123456',
                'fixture-cookie-value',
                'fixture-auth-value',
                'providerClass',
                'enabledTargets',
                'projectTargets',
                'moduleId',
                'serviceId',
                'Fixture\\Application\\Provider',
                RoutingConsoleServiceProvider::class,
                RoutesCompileCommand::class,
                'Stack trace',
            ] as $private
        ) {
            self::assertStringNotContainsString($private, $bytes);
            self::assertStringNotContainsString(\str_replace('\\', '\\\\', $private), $bytes);
        }
    }

    /** @param array{exit:int,stdout:string,stderr:string} $result */
    private static function assertFailure(array $result, string $format, string $code, string $reason): void
    {
        self::assertSame(1, $result['exit']);
        self::assertSafeBytes($result);
        if ($format === 'json') {
            self::assertSame('', $result['stderr']);
            $document = self::jsonRecord($result['stdout']);
            self::assertSame(1, $document['meta']['exit_code']);
            self::assertSame('failure', $document['meta']['outcome']);
            self::assertSame(
                [['code' => $code, 'message' => $reason, 'type' => 'error']],
                $document['data']['records'],
            );
        } else {
            self::assertSame('', $result['stdout']);
            self::assertSame($code . ': ' . $reason . "\n", $result['stderr']);
        }
    }

    /** @param array{exit:int,stdout:string,stderr:string} $result */
    private static function assertRenderFailure(array $result): void
    {
        self::assertSame(['exit' => 1, 'stdout' => '', 'stderr' => self::RENDER_FAILURE], $result);
        self::assertSafeBytes($result);
    }

    /** @param array{exit:int,stdout:string,stderr:string} $result */
    private static function payload(array $result, string $format): array
    {
        if ($format === 'json') {
            $document = self::jsonRecord($result['stdout']);
            self::assertSame(0, $document['meta']['exit_code']);
            self::assertSame('success', $document['meta']['outcome']);
            self::assertCount(1, $document['data']['records']);
            self::assertSame('json', $document['data']['records'][0]['type']);

            return $document['data']['records'][0]['payload'];
        }

        return \json_decode($result['stdout'], true, 512, \JSON_THROW_ON_ERROR);
    }

    private static function assertTableApplicability(
        string $table,
        string $scope,
        string $targets,
        string $selector,
        string $owner,
    ): void {
        foreach (
            [
                'scope' => $scope,
                'targets' => $targets,
                'selector' => $selector,
                'owner' => $owner,
            ] as $key => $value
        ) {
            self::assertMatchesRegularExpression(
                '~\|\s*' . \preg_quote($key, '~') . '\s*\|\s*' . \preg_quote($value, '~') . '\s*\|~',
                $table,
            );
        }
    }

    /**
     * @return array{CliApplicationFixtureHarness, RecordingCliRuntime, CliAvailabilityOutputSafetyContainer}
     */
    private function fixture(
        ?SensitiveDataRedactorInterface $redactor = null,
        array $overrides = [],
        ?ErrorHandlerInterface $errors = null,
        int $width = 240,
        bool $workerEnabled = false,
    ): array {
        $registry = new TagRegistry();
        foreach (
            [
                ListCommand::class,
                HelpCommand::class,
                RoutesCompileCommand::class,
                MaintenanceStatusCommand::class,
                ExternalOwnerCommand::class,
                WorkerStartCommand::class,
                WorkerStatusCommand::class,
            ] as $command
        ) {
            $registry->add(ReservedTags::CLI_COMMAND, $command, meta: self::metadata($command));
        }

        $context = self::context($workerEnabled);
        $overrides[WorkerStatusCommand::NAME] = ['hidden' => true];
        $catalog = self::catalog($registry, $context, $overrides);
        if ($workerEnabled) {
            self::assertSame(['worker'], $catalog->require(WorkerStartCommand::NAME)->effectiveTargets());
        } else {
            self::assertNull($catalog->find(WorkerStartCommand::NAME));
        }
        self::assertTrue($catalog->require(WorkerStatusCommand::NAME)->hidden());
        $runtime = new RecordingCliRuntime();
        $container = new CliAvailabilityOutputSafetyContainer($catalog);

        return [
            new CliApplicationFixtureHarness(
                $catalog,
                $runtime,
                $container,
                $redactor ?? self::redactor(),
                $context,
                new CliOutputPolicy('adaptive', 'table', 'plain', 'never', $width),
                errors: $errors,
            ),
            $runtime,
            $container,
        ];
    }

    private static function context(bool $workerEnabled = false): ConsoleCommandAvailabilityContext
    {
        $origins = [];
        $workerTargets = $workerEnabled ? ['worker'] : ['web'];
        foreach (
            [
                [ListCommand::class, 'native', 'platform.cli', CliServiceProvider::class, ['console']],
                [HelpCommand::class, 'native', 'platform.cli', CliServiceProvider::class, ['console']],
                [
                    RoutesCompileCommand::class,
                    'contribution',
                    'platform.routing',
                    RoutingConsoleServiceProvider::class,
                    ['web'],
                ],
                [
                    MaintenanceStatusCommand::class,
                    'project-contribution',
                    'platform.http',
                    HttpConsoleServiceProvider::class,
                    [],
                ],
                [ExternalOwnerCommand::class, 'application', null, 'Fixture\\Application\\Provider', ['console']],
                [
                    WorkerStartCommand::class,
                    'contribution',
                    'platform.worker',
                    WorkerConsoleServiceProvider::class,
                    $workerTargets,
                ],
                [
                    WorkerStatusCommand::class,
                    'project-contribution',
                    'platform.worker',
                    WorkerLifecycleConsoleServiceProvider::class,
                    $workerTargets,
                ],
            ] as [$command, $kind, $owner, $provider, $targets]
        ) {
            /** @var list<string> $targets */
            $origins[] = [
                'serviceId' => $command,
                'kind' => $kind,
                'moduleId' => $owner,
                'providerClass' => $provider,
                'enabledTargets' => \array_map(static fn (string $app): array => ['app' => $app], $targets),
            ];
        }

        return new ConsoleCommandAvailabilityContext(
            [['app' => 'api'], ['app' => 'console'], ['app' => 'web'], ['app' => 'worker']],
            $origins,
        );
    }

    private static function catalog(
        TagRegistry $registry,
        ConsoleCommandAvailabilityContext $context,
        array $overrides,
    ): CommandCatalog {
        return new CommandCatalog(
            $registry,
            new CommandTagSchema(),
            new CommandOverrides(),
            $overrides,
            CommandAvailabilityResolver::reservedBuiltInServiceIds(),
            new CommandAvailabilityResolver($context),
        );
    }

    /** @param class-string $command */
    private static function metadata(string $command): array
    {
        return [
            'name' => $command::NAME,
            'summary' => $command::SUMMARY,
            'group' => $command::GROUP,
            'hidden' => $command::HIDDEN,
            'arguments' => $command::ARGUMENTS,
            'options' => $command::OPTIONS,
            'scope' => $command::SCOPE,
        ];
    }

    private static function redactor(): DefaultSensitiveDataRedactor
    {
        return new DefaultSensitiveDataRedactor(
            new SensitiveKeyClassifier(),
            new SensitiveValueClassifier(),
            new StableRedactionHasher(),
        );
    }
}

/** Records every command service resolution and rejects eager owner service access. */
final class CliAvailabilityOutputSafetyContainer implements ContainerInterface
{
    /** @var list<string> */
    public array $resolved = [];

    public function __construct(private readonly CommandCatalog $catalog)
    {
    }

    public function get(string $id): mixed
    {
        $this->resolved[] = $id;

        return match ($id) {
            ListCommand::class => new ListCommand($this->catalog),
            HelpCommand::class => new HelpCommand($this->catalog),
            default => throw new \LogicException('cli-availability-unexpected-service-resolution'),
        };
    }

    public function has(string $id): bool
    {
        return \in_array($id, [ListCommand::class, HelpCommand::class], true);
    }
}

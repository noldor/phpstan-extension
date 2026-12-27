<?php

declare(strict_types = 1);

namespace Noldors\PHPStan\Tests\Rules;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class OperationConfigurationTest extends TestCase
{
    public function testOnlyStructuredInputAndBoundaryViolationsAreReported(): void
    {
        $process = $this->analyse('enabled.neon');
        $output = $process->getOutput();
        $this->assertSame(1, $process->getExitCode(), $output . $process->getErrorOutput());

        $this->assertStringContainsString('{"totals":', $output, $process->getErrorOutput());

        /** @var array{totals: array{errors: int}, files: array<string, array{messages: list<array{message: string, line: int, identifier: string}>}>} $report */
        $report = \json_decode(\mb_substr($output, \mb_strpos($output, '{"totals":') ?: 0), true, flags: \JSON_THROW_ON_ERROR);
        $this->assertSame(0, $report['totals']['errors'], $output);
        $this->assertCount(1, $report['files'], $output);
        $actual = [];

        foreach (\array_values($report['files'])[0]['messages'] as $message) {
            $actual[$message['identifier']][] = $message['line'];
        }
        $this->assertSame([
            'architecture.httpTransport' => [26, 34],
            'architecture.inputDto' => [62, 70, 142, 203],
            'lighthouse.structuredInput' => [97, 98, 99, 100, 101, 168, 169, 190, 191, 192, 232, 234, 259, 260, 262, 263, 264, 277],
            'lighthouse.resolverEffect' => [102, 103, 104, 194],
            'lighthouse.operationOwner' => [154, 176],
            'lighthouse.resolverService' => [236],
        ], $actual, $output);
    }

    public function testEmptyScopesPreserveExistingApplications(): void
    {
        $process = $this->analyse('base.neon');
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    public function testInvalidRoleConfigurationFailsBeforeAnalysis(): void
    {
        $process = $this->analyse('invalid.neon');
        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('operationResolvers', $process->getErrorOutput());
    }

    private function analyse(string $configuration): Process
    {
        $root = \dirname(__DIR__, 2);
        $process = new Process([\PHP_BINARY, $root . '/vendor/bin/phpstan', 'analyse', '--configuration=' . $configuration, '--error-format=json', '--no-progress', '--debug'], $root . '/tests/Fixtures/Operations');
        $process->setTimeout(60);
        $process->run();

        return $process;
    }
}

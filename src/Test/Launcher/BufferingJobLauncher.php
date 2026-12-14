<?php

declare(strict_types=1);

namespace Yokai\Batch\Test\Launcher;

use Psr\Clock\ClockInterface;
use Yokai\Batch\Clock\DefaultTimezone;
use Yokai\Batch\Factory\JobExecutionIdGeneratorInterface;
use Yokai\Batch\JobExecution;
use Yokai\Batch\JobParameters;
use Yokai\Batch\Launcher\JobLauncherInterface;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;

/**
 * This {@see JobLauncherInterface} should be used in test.
 * It will remember launched executions
 * and will allow you to fetch these for assertions.
 */
final class BufferingJobLauncher implements JobLauncherInterface
{
    /**
     * @var JobExecution[]
     */
    private array $executions = [];

    public function __construct(
        private readonly JobExecutionIdGeneratorInterface $idGenerator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function launch(string $name, array $configuration = []): JobExecution
    {
        /** @var string $id */
        $id = $configuration['_id'] ??= $this->idGenerator->generate();
        $execution = JobExecution::createRoot(
            id: $id,
            jobName: $name,
            logger: new InMemoryJobExecutionLogger($this->clock),
            parameters: new JobParameters($configuration),
        );
        $execution->setLaunchedAt(DefaultTimezone::now($this->clock));
        $this->executions[] = $execution;

        return $execution;
    }

    /**
     * @return JobExecution[]
     */
    public function getExecutions(): array
    {
        return $this->executions;
    }
}

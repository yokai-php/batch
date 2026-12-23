<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Writer;

use Closure;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Launcher\JobLauncherInterface;

/**
 * This {@see ItemWriterInterface} will trigger a job for each written item batches.
 */
final class LaunchJobForItemsBatchWriter implements ItemWriterInterface, JobExecutionAwareInterface
{
    use JobExecutionAwareTrait;

    public function __construct(
        private JobLauncherInterface $launcher,
        private string $jobName,
        /**
         * Either the parameter name receiving the list of the items,
         * or a closure building job parameters from the items, an iterable that may not be an array:
         * put iterator_to_array($items, false) in the parameters to give a list to the launched job.
         *
         * @var string|(Closure(iterable<mixed>, JobExecution): array<string, mixed>)
         */
        private string|Closure $parameter,
    ) {
    }

    public function write(iterable $items): void
    {
        if (\is_string($this->parameter)) {
            // A list: keys of the items are read indexes, and would be encoded as an object
            $parameters = [$this->parameter => \iterator_to_array($items, false)];
        } else {
            $parameters = ($this->parameter)($items, $this->jobExecution);
        }

        $execution = $this->launcher->launch($this->jobName, $parameters);
        $this->jobExecution->getLogger()->notice(
            'Triggered job for items batch.',
            ['jobName' => $execution->getJobName(), 'executionId' => $execution->getId()],
        );
    }
}

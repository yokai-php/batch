<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item;

use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;
use Yokai\Batch\Job\JobParametersAwareInterface;
use Yokai\Batch\Job\SummaryAwareInterface;

/**
 * Extends this class if you want to create a decorator of :
 * - {@see ItemReaderInterface}
 * - {@see ItemProcessorInterface}
 * - {@see ItemWriterInterface}
 *
 * This class covers interfaces that the decorated instance might have :
 * - {@see InitializableInterface}
 * - {@see TerminableInterface}
 * - {@see JobExecutionAwareInterface}
 * - {@see SummaryAwareInterface}
 * - {@see JobParametersAwareInterface}
 */
abstract class AbstractElementDecorator implements
    InitializableInterface,
    TerminableInterface,
    JobExecutionAwareInterface
{
    use ElementConfiguratorTrait;
    use JobExecutionAwareTrait;

    public function initialize(): void
    {
        $this->initializeElements($this->getDecoratedElements(), $this->jobExecution);
    }

    public function terminate(BatchStatus $status): void
    {
        $this->terminateElements($this->getDecoratedElements(), $status, $this->jobExecution);
    }

    /**
     * Implement this method and return all elements that your class is decorating.
     *
     * @return iterable<object>
     */
    abstract protected function getDecoratedElements(): iterable;
}

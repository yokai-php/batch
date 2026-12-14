<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Processor;

use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\UnexpectedValueException;
use Yokai\Batch\Finder\FinderInterface;
use Yokai\Batch\Job\Item\ElementConfiguratorTrait;
use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemProcessorInterface;
use Yokai\Batch\Job\Item\TerminableInterface;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;

/**
 * This {@see ItemProcessorInterface} calls different processor for items,
 * based on the logic you put in the provided {@see FinderInterface}.
 */
final class RoutingProcessor implements
    ItemProcessorInterface,
    InitializableInterface,
    TerminableInterface,
    JobExecutionAwareInterface
{
    use ElementConfiguratorTrait;
    use JobExecutionAwareTrait;

    /**
     * @var array<int, ItemProcessorInterface>
     */
    private array $processors = [];

    public function __construct(
        /**
         * @var FinderInterface<ItemProcessorInterface>
         */
        private FinderInterface $finder,
    ) {
    }

    public function process(mixed $item): mixed
    {
        $processor = $this->finder->find($item);
        if (!$processor instanceof ItemProcessorInterface) {
            throw UnexpectedValueException::type(ItemProcessorInterface::class, $processor);
        }

        $processorId = \spl_object_id($processor);

        if (!isset($this->processors[$processorId])) {
            $this->configureElementJobContext($processor, $this->jobExecution);
            $this->initializeElement($processor);
            // Registered once initialized: a processor that fails to initialize must not be terminated.
            $this->processors[$processorId] = $processor;
        }

        return $processor->process($item);
    }

    public function initialize(): void
    {
        $this->processors = [];
    }

    public function terminate(BatchStatus $status): void
    {
        $processors = $this->processors;
        $this->processors = [];

        $this->terminateElements($processors, $status, $this->jobExecution);
    }
}

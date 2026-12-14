<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Writer;

use Closure;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\ElementConfiguratorTrait;
use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\Item\TerminableInterface;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;

/**
 * This {@see ItemWriterInterface} will transfer writing
 * to another {@see ItemWriterInterface},
 * if the closure you provided tells to.
 */
final class ConditionalWriter implements
    ItemWriterInterface,
    JobExecutionAwareInterface,
    InitializableInterface,
    TerminableInterface
{
    use JobExecutionAwareTrait;
    use ElementConfiguratorTrait;

    private bool $initialized = false;

    public function __construct(
        private Closure $shouldWrite,
        private ItemWriterInterface $writer,
    ) {
    }

    public function write(iterable $items): void
    {
        $keptItems = [];
        foreach ($items as $item) {
            if (($this->shouldWrite)($item, $this->jobExecution)) {
                $keptItems[] = $item;
            }
        }

        if ($keptItems === []) {
            return;
        }

        if (!$this->initialized) {
            $this->configureElementJobContext($this->writer, $this->jobExecution);
            $this->initializeElement($this->writer);
            $this->initialized = true;
        }

        $this->writer->write($keptItems);
    }

    public function initialize(): void
    {
        $this->initialized = false;
    }

    public function terminate(BatchStatus $status): void
    {
        if ($this->initialized) {
            $this->initialized = false;
            $this->terminateElement($this->writer, $status);
        }
    }
}

<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item;

use Yokai\Batch\BatchStatus;

/**
 * This interface might be used by any {@see ItemReaderInterface},
 * {@see ItemProcessorInterface} or {@see ItemWriterInterface}.
 * A class implementing this interface will be called by {@see ItemJob}
 * at the end of the execution, whatever its outcome.
 */
interface TerminableInterface
{
    /**
     * Custom logic on job termination: finalize the output, release the resources.
     *
     * Called once the item job has ended, unless {@see InitializableInterface::initialize()} threw:
     * a component that fails to initialize must release what it acquired before throwing.
     *
     * @param BatchStatus $status How the item job ended:
     *                            {@see BatchStatus::Completed} if every item was written,
     *                            {@see BatchStatus::Failed} or {@see BatchStatus::Stopped} otherwise.
     *                            Use {@see BatchStatus::isSuccessful()} to know whether to finalize the output.
     */
    public function terminate(BatchStatus $status): void;
}

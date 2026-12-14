<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Writer\Filesystem;

use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\TerminableInterface;

/**
 * What a file writer does with its file,
 * when the item job ends without writing every item ({@see BatchStatus::Failed} or {@see BatchStatus::Stopped}).
 * In both cases, the file is closed first: see {@see TerminableInterface::terminate()}.
 */
enum PartialOutput
{
    /**
     * The file stays where it was written, with the items written so far.
     * It may look complete: check the status of the job execution before using it.
     */
    case Keep;

    /**
     * The file is removed.
     */
    case Delete;
}

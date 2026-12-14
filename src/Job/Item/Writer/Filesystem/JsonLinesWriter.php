<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item\Writer\Filesystem;

use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\BadMethodCallException;
use Yokai\Batch\Exception\RuntimeException;
use Yokai\Batch\Job\Item\InitializableInterface;
use Yokai\Batch\Job\Item\ItemWriterInterface;
use Yokai\Batch\Job\Item\TerminableInterface;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;
use Yokai\Batch\Job\Parameters\JobParameterAccessorInterface;

/**
 * This {@see ItemWriterInterface} writes each item as a JSON string to a file.
 * @link https://jsonlines.org/
 *
 * The file is closed whatever the outcome of the job.
 * When the job does not complete, the file is kept by default, with the items written so far.
 */
final class JsonLinesWriter implements
    ItemWriterInterface,
    InitializableInterface,
    TerminableInterface,
    JobExecutionAwareInterface
{
    use JobExecutionAwareTrait;

    /**
     * @var resource|null
     */
    private $file = null;
    private string $path;

    public function __construct(
        private JobParameterAccessorInterface $filePath,
        /**
         * What to do with the file when the job does not complete.
         */
        private PartialOutput $onFailure = PartialOutput::Keep,
        /**
         * When not null, the file is written with this suffix (for instance ".partial"),
         * and renamed to its path only when the job completes.
         */
        private string|null $temporarySuffix = null,
    ) {
    }

    public function initialize(): void
    {
        /** @var string $path */
        $path = $this->filePath->get($this->jobExecution);
        $dir = \dirname($path);
        if (!@\is_dir($dir) && !@\mkdir($dir, 0777, true)) {
            throw new RuntimeException(\sprintf('Cannot create dir "%s".', $dir));
        }

        $writtenPath = $path . $this->temporarySuffix;
        $file = @\fopen($writtenPath, 'w+');
        if ($file === false) {
            throw new RuntimeException(\sprintf('Cannot open %s for writing.', $writtenPath));
        }

        $this->file = $file;
        $this->path = $path;
    }

    public function write(iterable $items): void
    {
        $file = $this->file;
        if ($file === null) {
            throw BadMethodCallException::itemComponentNotInitialized($this);
        }

        foreach ($items as $json) {
            if (!\is_string($json)) {
                $json = \json_encode($json, JSON_THROW_ON_ERROR);
            }
            \fwrite($file, $json . \PHP_EOL);
        }
    }

    public function terminate(BatchStatus $status): void
    {
        $file = $this->file;
        if ($file === null) {
            if ($status->isSuccessful()) {
                throw BadMethodCallException::itemComponentNotInitialized($this);
            }

            return;
        }

        $this->file = null;
        \fclose($file);

        $writtenPath = $this->path . $this->temporarySuffix;
        if ($status->isSuccessful()) {
            if ($writtenPath !== $this->path && !@\rename($writtenPath, $this->path)) {
                // the job will fail because of this error
                if ($this->onFailure === PartialOutput::Delete) {
                    @\unlink($writtenPath);
                }

                throw new RuntimeException(\sprintf('Cannot rename %s to %s.', $writtenPath, $this->path));
            }

            return;
        }

        if ($this->onFailure === PartialOutput::Delete && !@\unlink($writtenPath) && \file_exists($writtenPath)) {
            throw new RuntimeException(\sprintf('Cannot delete %s.', $writtenPath));
        }
    }
}

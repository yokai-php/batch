<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job\Item\Writer\Filesystem;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Exception\BadMethodCallException;
use Yokai\Batch\Exception\RuntimeException;
use Yokai\Batch\Job\Item\Writer\Filesystem\JsonLinesWriter;
use Yokai\Batch\Job\Item\Writer\Filesystem\PartialOutput;
use Yokai\Batch\Job\Parameters\StaticValueParameterAccessor;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;

final class JsonLinesWriterTest extends TestCase
{
    private const WRITE_DIR = ARTIFACT_DIR . '/json-lines-writer';
    private const READONLY_WRITE_DIR = ARTIFACT_DIR . '/json-lines-writer-readonly';

    public static function setUpBeforeClass(): void
    {
        \mkdir(self::READONLY_WRITE_DIR);
        \chmod(self::READONLY_WRITE_DIR, 0555);
    }

    public function testWrite(): void
    {
        $filename = self::WRITE_DIR . '/lines.jsonl';
        self::assertFileDoesNotExist($filename);

        $writer = new JsonLinesWriter(new StaticValueParameterAccessor($filename));

        $writer->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));
        $writer->initialize();
        $writer->write([
            ['object' => 'foo'],
            ['array', 'value'],
        ]);
        $writer->write([
            '"string"',
            false,
            null,
            0,
        ]);
        $writer->terminate(BatchStatus::Completed);

        self::assertFileExists($filename);
        self::assertSame(
            <<<JSONL
            {"object":"foo"}
            ["array","value"]
            "string"
            false
            null
            0
            JSONL,
            \trim(\file_get_contents($filename)),
        );
    }

    public function testWriteUnknownDir(): void
    {
        $this->expectException(RuntimeException::class);

        $filename = '/path/to/unknown/dir/lines.jsonl';
        self::assertFileDoesNotExist($filename);

        $writer = new JsonLinesWriter(new StaticValueParameterAccessor($filename));

        $writer->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));
        $writer->initialize();
    }

    public function testWriteToUnauthorizedDir(): void
    {
        $this->expectException(RuntimeException::class);

        $filename = self::READONLY_WRITE_DIR . '/lines.jsonl';
        self::assertFileDoesNotExist($filename);

        $writer = new JsonLinesWriter(new StaticValueParameterAccessor($filename));

        $writer->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));
        $writer->initialize();
    }

    #[DataProvider('unsuccessful')]
    public function testKeepFileWhenJobDoesNotComplete(BatchStatus $status): void
    {
        $filename = self::WRITE_DIR . '/keep-' . $status->name . '.jsonl';
        $streams = \count(\get_resources('stream'));

        $writer = self::writer($filename);
        $writer->write([['line' => 1], ['line' => 2]]);
        $writer->terminate($status);

        self::assertCount($streams, \get_resources('stream'), 'The file was closed');
        self::assertSame('{"line":1}' . \PHP_EOL . '{"line":2}' . \PHP_EOL, \file_get_contents($filename));
    }

    #[DataProvider('unsuccessful')]
    public function testDeleteFileWhenJobDoesNotComplete(BatchStatus $status): void
    {
        $filename = self::WRITE_DIR . '/delete-' . $status->name . '.jsonl';
        $streams = \count(\get_resources('stream'));

        $writer = self::writer($filename, PartialOutput::Delete);
        $writer->write([['line' => 1]]);
        self::assertFileExists($filename);
        $writer->terminate($status);

        self::assertCount($streams, \get_resources('stream'), 'The file was closed');
        self::assertFileDoesNotExist($filename);
    }

    public function testDeleteFileOnlyWhenJobDoesNotComplete(): void
    {
        $filename = self::WRITE_DIR . '/delete-completed.jsonl';

        $writer = self::writer($filename, PartialOutput::Delete);
        $writer->write([['line' => 1]]);
        $writer->terminate(BatchStatus::Completed);

        self::assertSame('{"line":1}' . \PHP_EOL, \file_get_contents($filename));
    }

    public function testRenameTemporaryFileWhenJobCompletes(): void
    {
        $filename = self::WRITE_DIR . '/temporary-completed.jsonl';

        $writer = self::writer($filename, PartialOutput::Keep, '.partial');
        $writer->write([['line' => 1]]);
        self::assertFileExists($filename . '.partial');
        self::assertFileDoesNotExist($filename);
        $writer->terminate(BatchStatus::Completed);

        self::assertFileDoesNotExist($filename . '.partial');
        self::assertSame('{"line":1}' . \PHP_EOL, \file_get_contents($filename));
    }

    #[DataProvider('unsuccessful')]
    public function testKeepTemporaryFileWhenJobDoesNotComplete(BatchStatus $status): void
    {
        $filename = self::WRITE_DIR . '/temporary-keep-' . $status->name . '.jsonl';

        $writer = self::writer($filename, PartialOutput::Keep, '.partial');
        $writer->write([['line' => 1]]);
        $writer->terminate($status);

        self::assertFileDoesNotExist($filename);
        self::assertSame('{"line":1}' . \PHP_EOL, \file_get_contents($filename . '.partial'));
    }

    #[DataProvider('unsuccessful')]
    public function testDeleteTemporaryFileWhenJobDoesNotComplete(BatchStatus $status): void
    {
        $filename = self::WRITE_DIR . '/temporary-delete-' . $status->name . '.jsonl';

        $writer = self::writer($filename, PartialOutput::Delete, '.partial');
        $writer->write([['line' => 1]]);
        $writer->terminate($status);

        self::assertFileDoesNotExist($filename);
        self::assertFileDoesNotExist($filename . '.partial');
    }

    public function testCannotRenameTemporaryFile(): void
    {
        $filename = self::WRITE_DIR . '/temporary-cannot-rename.jsonl';
        \mkdir($filename, 0777, true);

        $writer = self::writer($filename, PartialOutput::Keep, '.partial');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            \sprintf('Cannot rename %s.partial to %s.', $filename, $filename),
        );
        $writer->terminate(BatchStatus::Completed);
    }

    public function testDeleteTemporaryFileWhenRenameFails(): void
    {
        $filename = self::WRITE_DIR . '/temporary-cannot-rename-delete.jsonl';
        \mkdir($filename, 0777, true);

        $writer = self::writer($filename, PartialOutput::Delete, '.partial');

        try {
            $writer->terminate(BatchStatus::Completed);
            self::fail('The file should not have been renamed');
        } catch (RuntimeException $error) {
            self::assertSame(\sprintf('Cannot rename %s.partial to %s.', $filename, $filename), $error->getMessage());
        }

        self::assertFileDoesNotExist($filename . '.partial');
    }

    public function testCannotDeleteFile(): void
    {
        $dir = self::WRITE_DIR . '/cannot-delete';
        $filename = $dir . '/lines.jsonl';

        $writer = self::writer($filename, PartialOutput::Delete);
        \chmod($dir, 0555);

        try {
            $writer->terminate(BatchStatus::Failed);
            self::fail('The file should not have been deleted');
        } catch (RuntimeException $error) {
            self::assertSame(\sprintf('Cannot delete %s.', $filename), $error->getMessage());
        } finally {
            \chmod($dir, 0777);
        }

        self::assertFileExists($filename);
    }

    public function testDeletedFileIsNotAnError(): void
    {
        $filename = self::WRITE_DIR . '/already-deleted.jsonl';

        $writer = self::writer($filename, PartialOutput::Delete);
        \unlink($filename);
        $writer->terminate(BatchStatus::Failed);

        self::assertFileDoesNotExist($filename);
    }

    #[DataProvider('unsuccessful')]
    public function testTerminateWithoutInitializeWhenJobDoesNotComplete(BatchStatus $status): void
    {
        $writer = new JsonLinesWriter(new StaticValueParameterAccessor(self::WRITE_DIR . '/never-initialized.jsonl'));
        $writer->terminate($status);

        self::assertFileDoesNotExist(self::WRITE_DIR . '/never-initialized.jsonl');
    }

    public function testTerminateWithoutInitializeWhenJobCompletes(): void
    {
        $this->expectException(BadMethodCallException::class);

        $writer = new JsonLinesWriter(new StaticValueParameterAccessor(self::WRITE_DIR . '/never-initialized.jsonl'));
        $writer->terminate(BatchStatus::Completed);
    }

    public function testWriteWithoutInitialize(): void
    {
        $this->expectException(BadMethodCallException::class);

        $writer = new JsonLinesWriter(new StaticValueParameterAccessor(self::WRITE_DIR . '/never-initialized.jsonl'));
        $writer->write([['line' => 1]]);
    }

    public function testWriteAfterTerminate(): void
    {
        $writer = self::writer(self::WRITE_DIR . '/write-after-terminate.jsonl');
        $writer->terminate(BatchStatus::Failed);

        $this->expectException(BadMethodCallException::class);
        $writer->write([['line' => 1]]);
    }

    public static function unsuccessful(): \Generator
    {
        yield [BatchStatus::Failed];
        yield [BatchStatus::Stopped];
    }

    private static function writer(
        string $filename,
        PartialOutput $onFailure = PartialOutput::Keep,
        string|null $temporarySuffix = null,
    ): JsonLinesWriter {
        $writer = new JsonLinesWriter(new StaticValueParameterAccessor($filename), $onFailure, $temporarySuffix);
        $writer->setJobExecution(JobExecution::createRoot('123456', 'test', new NullJobExecutionLogger()));
        $writer->initialize();

        return $writer;
    }
}

<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Exception\CannotDeleteLogsException;
use Yokai\Batch\Exception\CannotRemoveJobExecutionException;
use Yokai\Batch\Exception\CannotStoreJobExecutionException;
use Yokai\Batch\Exception\FilesystemException;
use Yokai\Batch\Exception\JobExecutionNotFoundException;
use Yokai\Batch\Factory\JobExecutionLoggerFactory\InMemoryJobExecutionLoggerFactory;
use Yokai\Batch\Factory\JobExecutionLoggerFactory\NullJobExecutionLoggerFactory;
use Yokai\Batch\Factory\JobExecutionLoggerFactoryInterface;
use Yokai\Batch\JobExecution;
use Yokai\Batch\JobParameters;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Serializer\JobExecutionSerializerInterface;
use Yokai\Batch\Serializer\JsonJobExecutionSerializer;
use Yokai\Batch\Storage\FilesystemJobExecutionStorage;
use Yokai\Batch\Storage\JobExecutionOverview;
use Yokai\Batch\Storage\Query;
use Yokai\Batch\Storage\QueryBuilder;
use Yokai\Batch\Storage\SortDirection;
use Yokai\Batch\Summary;
use Yokai\Batch\Test\Storage\JobExecutionStorageTestTrait;
use Yokai\Batch\Warning;

final class FilesystemJobExecutionStorageTest extends TestCase
{
    use JobExecutionStorageTestTrait;

    private const STORAGE_DIR = ARTIFACT_DIR . '/filesystem-storage';
    private const READONLY_STORAGE_DIR = ARTIFACT_DIR . '/filesystem-storage-readonly';

    private Stub&JobExecutionSerializerInterface $serializer;

    public static function setUpBeforeClass(): void
    {
        \mkdir(self::READONLY_STORAGE_DIR);
        \mkdir(self::READONLY_STORAGE_DIR . '/export');
        \file_put_contents(self::READONLY_STORAGE_DIR . '/export/123456789.txt', 'export/123456789');
        \chmod(self::READONLY_STORAGE_DIR . '/export/123456789.txt', 555);
        \chmod(self::READONLY_STORAGE_DIR . '/export', 0555);
    }

    protected function setUp(): void
    {
        $this->serializer = $this->createStub(JobExecutionSerializerInterface::class);
        $this->serializer->method('extension')
            ->willReturn('txt');
    }

    private function createSerializerMock(): MockObject&JobExecutionSerializerInterface
    {
        $serializer = $this->createMock(JobExecutionSerializerInterface::class);
        $serializer->method('extension')
            ->willReturn('txt');

        return $serializer;
    }

    private function createStorage(
        string $dir = self::STORAGE_DIR,
        JobExecutionSerializerInterface|null $serializer = null,
        JobExecutionLoggerFactoryInterface|null $loggerFactory = null,
    ): FilesystemJobExecutionStorage {
        return new FilesystemJobExecutionStorage(
            $serializer ?? $this->serializer,
            $loggerFactory ?? new NullJobExecutionLoggerFactory(),
            $dir,
        );
    }

    /**
     * A root job execution, which logs reference is given.
     */
    private static function createRootWithLogs(string $id, string $jobName, string $logsReference): JobExecution
    {
        $logger = new InMemoryJobExecutionLogger(new SystemClock(), $logsReference);

        return JobExecution::createRoot($id, $jobName, $logger);
    }

    /**
     * A logger factory that records the logs it is asked to delete, and fails for the references given.
     */
    private static function createLogsDeletionSpy(string ...$undeletable): JobExecutionLoggerFactoryInterface
    {
        return new class($undeletable) implements JobExecutionLoggerFactoryInterface {
            /**
             * @var list<string>
             */
            public array $deleted = [];

            /**
             * @param list<string> $undeletable
             */
            public function __construct(
                private readonly array $undeletable,
            ) {
            }

            public function create(string $jobExecutionId): InMemoryJobExecutionLogger
            {
                return new InMemoryJobExecutionLogger(new SystemClock());
            }

            public function restore(string $logsReference): InMemoryJobExecutionLogger
            {
                return new InMemoryJobExecutionLogger(new SystemClock(), $logsReference);
            }

            public function delete(string $logsReference): void
            {
                if (\in_array($logsReference, $this->undeletable, true)) {
                    throw new CannotDeleteLogsException($logsReference);
                }

                $this->deleted[] = $logsReference;
            }
        };
    }

    public function testStore(): void
    {
        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());

        $serializer = $this->createSerializerMock();
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($jobExecution)
            ->willReturn('serialized job execution');

        $this->createStorage(serializer: $serializer)->store($jobExecution);

        $file = self::STORAGE_DIR . '/export/123456789.txt';
        self::assertFileExists($file);
        self::assertIsReadable($file);
        self::assertSame('serialized job execution', \file_get_contents($file));
    }

    public function testStoreFileNotWritable(): void
    {
        $this->expectException(CannotStoreJobExecutionException::class);

        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        $serializer = $this->createSerializerMock();
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($jobExecution)
            ->willReturn('serialized job execution');

        $this->createStorage(self::READONLY_STORAGE_DIR, $serializer)->store($jobExecution);
    }

    public function testStoreFilePathNotFound(): void
    {
        $this->expectException(CannotStoreJobExecutionException::class);

        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());

        $this->createStorage('/path/not/found')->store($jobExecution);
    }

    public function testRetrieve(): void
    {
        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        \file_put_contents(self::STORAGE_DIR . '/export/123456789.txt', 'serialized and stored job execution');

        $serializer = $this->createSerializerMock();
        $serializer->expects(self::once())
            ->method('unserialize')
            ->with('serialized and stored job execution')
            ->willReturn($jobExecution);

        self::assertSame($jobExecution, $this->createStorage(serializer: $serializer)->retrieve('export', '123456789'));
    }

    #[DataProvider('list')]
    public function testList(string $jobName, array $expectedCouples): void
    {
        $storage = $this->createStorage(
            __DIR__ . '/fixtures/filesystem-job-execution',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        self::assertExecutions($expectedCouples, $storage->list($jobName));
    }

    public static function list(): \Generator
    {
        yield [
            'export',
            [
                ['export', '20210920'],
                ['export', '20210922'],
            ],
        ];
        yield [
            'list',
            [
                ['list', '20210910'],
                ['list', '20210915'],
                ['list', '20210920'],
            ],
        ];
    }

    #[DataProvider('query')]
    public function testQueryWithProvider(QueryBuilder $query, array $expectedCouples): void
    {
        $storage = $this->createStorage(
            __DIR__ . '/fixtures/filesystem-job-execution',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        self::assertExecutions($expectedCouples, $storage->query($query->getQuery()));
        self::assertCount($storage->count($query->getQuery()), $expectedCouples);
    }

    public static function query(): \Generator
    {
        yield 'No filter' => [
            new QueryBuilder(),
            [
                ['export', '20210920'],
                ['export', '20210922'],
                ['list', '20210910'],
                ['list', '20210915'],
                ['list', '20210920'],
            ],
        ];
        yield 'Filter ids' => [
            (new QueryBuilder())
                ->ids(['20210920']),
            [
                ['export', '20210920'],
                ['list', '20210920'],
            ],
        ];
        yield 'Filter job names' => [
            (new QueryBuilder())
                ->jobs(['list']),
            [
                ['list', '20210910'],
                ['list', '20210915'],
                ['list', '20210920'],
            ],
        ];
        yield 'Filter statuses' => [
            (new QueryBuilder())
                ->statuses([BatchStatus::Failed]),
            [
                ['list', '20210910'],
            ],
        ];
        yield 'Order by start ASC' => [
            (new QueryBuilder())
                ->sort(SortDirection::StartAsc),
            [
                ['list', '20210910'],
                ['list', '20210915'],
                ['export', '20210920'],
                ['list', '20210920'],
                ['export', '20210922'],
            ],
        ];
        yield 'Order by start DESC' => [
            (new QueryBuilder())
                ->sort(SortDirection::StartDesc),
            [
                ['export', '20210922'],
                ['list', '20210920'],
                ['export', '20210920'],
                ['list', '20210915'],
                ['list', '20210910'],
            ],
        ];
        yield 'Order by end ASC' => [
            (new QueryBuilder())
                ->sort(SortDirection::EndAsc),
            [
                ['list', '20210910'],
                ['list', '20210915'],
                ['export', '20210920'],
                ['list', '20210920'],
                ['export', '20210922'],
            ],
        ];
        yield 'Order by end DESC' => [
            (new QueryBuilder())
                ->sort(SortDirection::EndDesc),
            [
                ['export', '20210922'],
                ['list', '20210920'],
                ['export', '20210920'],
                ['list', '20210915'],
                ['list', '20210910'],
            ],
        ];
        yield 'Filter start time lower boundary' => [
            (new QueryBuilder())
                ->startTime(new \DateTimeImmutable('2021-09-20T10:35:48+0200'), null),
            [
                ['export', '20210920'],
                ['export', '20210922'],
                ['list', '20210920'],
            ],
        ];
        yield 'Filter start time upper boundary' => [
            (new QueryBuilder())
                ->startTime(null, new \DateTimeImmutable('2021-09-20T10:35:50+0200')),
            [
                ['export', '20210920'],
                ['list', '20210910'],
                ['list', '20210915'],
            ],
        ];
        yield 'Filter start time boundaries' => [
            (new QueryBuilder())
                ->startTime(
                    new \DateTimeImmutable('2021-09-20T10:35:48+0200'),
                    new \DateTimeImmutable('2021-09-20T10:35:50+0200'),
                ),
            [
                ['export', '20210920'],
            ],
        ];
        yield 'Filter end time lower boundary' => [
            (new QueryBuilder())
                ->endTime(new \DateTimeImmutable('2021-09-20T10:35:48+0200'), null),
            [
                ['export', '20210920'],
                ['export', '20210922'],
                ['list', '20210920'],
            ],
        ];
        yield 'Filter end time upper boundary' => [
            (new QueryBuilder())
                ->endTime(null, new \DateTimeImmutable('2021-09-20T10:35:50+0200')),
            [
                ['export', '20210920'],
                ['list', '20210910'],
                ['list', '20210915'],
            ],
        ];
        yield 'Filter end time boundaries' => [
            (new QueryBuilder())
                ->endTime(
                    new \DateTimeImmutable('2021-09-20T10:35:48+0200'),
                    new \DateTimeImmutable('2021-09-20T10:35:50+0200'),
                ),
            [
                ['export', '20210920'],
            ],
        ];
    }

    #[DataProvider('query')]
    public function testOverviewWithProvider(QueryBuilder $query, array $expectedCouples): void
    {
        $storage = $this->createStorage(
            __DIR__ . '/fixtures/filesystem-job-execution',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        $overviews = [...$storage->overview($query->getQuery())];
        self::assertContainsOnlyInstancesOf(JobExecutionOverview::class, $overviews);
        self::assertExecutions($expectedCouples, $overviews);
    }

    public function testQueryAndOverviewPaginate(): void
    {
        $storage = $this->createStorage(
            __DIR__ . '/fixtures/filesystem-job-execution',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        $query = (new QueryBuilder())->sort(SortDirection::StartAsc)->limit(2, 1)->getQuery();
        $expected = [
            ['list', '20210915'],
            ['export', '20210920'],
        ];

        self::assertExecutions($expected, $storage->query($query));
        self::assertExecutions($expected, $storage->overview($query));
    }

    public function testOverviewOfCompleteExecution(): void
    {
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/overview',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        $execution = JobExecution::createRoot(
            '20210920',
            'export',
            new InMemoryJobExecutionLogger(new SystemClock()),
            BatchStatus::Failed,
            new JobParameters(['type' => 'full']),
            new Summary(['count' => 3]),
        );
        $execution->setLaunchedAt(new \DateTimeImmutable('2021-09-20T10:35:40+0200'));
        $execution->setStartTime(new \DateTimeImmutable('2021-09-20T10:35:48+0200'));
        $execution->setEndTime(new \DateTimeImmutable('2021-09-20T10:36:00+0200'));
        $execution->addWarning(new Warning('Skipped item'));
        $execution->addFailureException(new \RuntimeException('Failed item'));
        $execution->addChildExecution($child = JobExecution::createChild($execution, 'upload'));
        $child->addWarning(new Warning('Skipped upload'));
        $execution->getLogger()->info('Exported');
        $storage->store($execution);

        $overviews = [...$storage->overview((new QueryBuilder())->getQuery())];

        self::assertCount(1, $overviews);
        self::assertSame('20210920', $overviews[0]->getId());
        self::assertSame('export', $overviews[0]->getJobName());
        self::assertSame(BatchStatus::Failed, $overviews[0]->getStatus());
        self::assertEquals($execution->getLaunchedAt(), $overviews[0]->getLaunchedAt());
        self::assertEquals($execution->getStartTime(), $overviews[0]->getStartTime());
        self::assertEquals($execution->getEndTime(), $overviews[0]->getEndTime());

        // the complete execution is still available
        $retrieved = $storage->retrieve('export', '20210920');
        self::assertCount(1, $retrieved->getWarnings());
        self::assertCount(1, $retrieved->getFailures());
        self::assertCount(1, $retrieved->getChildExecution('upload')?->getWarnings() ?? []);
        self::assertStringContainsString('Exported', $retrieved->getLogger()->getReference());
    }

    public function testQuerySkipsFileThatCannotBeReadAgain(): void
    {
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/read-again',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );
        $storage->store(JobExecution::createRoot('20210910', 'export', new NullJobExecutionLogger()));
        $storage->store(JobExecution::createRoot('20210920', 'export', new NullJobExecutionLogger()));

        // files are read once to be filtered, then the ones of the page are read again
        $logger = new InMemoryJobExecutionLogger(new SystemClock());
        $storage = new FilesystemJobExecutionStorage(
            new class(new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(
                new SystemClock()
            ))) implements
                JobExecutionSerializerInterface {
                private array $reads = [];

                public function __construct(private readonly JsonJobExecutionSerializer $decorated)
                {
                }

                public function serialize(JobExecution $jobExecution): string
                {
                    return $this->decorated->serialize($jobExecution);
                }

                public function unserialize(string $serializedJobExecution): JobExecution
                {
                    $execution = $this->decorated->unserialize($serializedJobExecution);
                    $this->reads[$execution->getId()] = ($this->reads[$execution->getId()] ?? 0) + 1;
                    if ($execution->getId() === '20210910' && $this->reads[$execution->getId()] > 1) {
                        throw new \RuntimeException('File removed meanwhile.');
                    }

                    return $execution;
                }

                public function extension(): string
                {
                    return $this->decorated->extension();
                }
            },
            new NullJobExecutionLoggerFactory(),
            self::STORAGE_DIR . '/read-again',
            $logger,
        );

        self::assertExecutions(
            [['export', '20210920']],
            $storage->query((new QueryBuilder())->sort(SortDirection::StartAsc)->getQuery()),
        );
        self::assertStringContainsString(
            'WARNING: Failed to read job execution file, skipping.',
            $logger->getReference(),
        );
    }

    public function testQuerySkipsExecutionThatNoLongerMatches(): void
    {
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/changed-meanwhile',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );
        $first = JobExecution::createRoot('20210910', 'export', new NullJobExecutionLogger(), BatchStatus::Running);
        $first->setStartTime(new \DateTimeImmutable('2021-09-10T10:00:00+0200'));
        $storage->store($first);
        $second = JobExecution::createRoot('20210920', 'export', new NullJobExecutionLogger(), BatchStatus::Running);
        $second->setStartTime(new \DateTimeImmutable('2021-09-20T10:00:00+0200'));
        $storage->store($second);

        $executions = $storage->query(
            (new QueryBuilder())->statuses([BatchStatus::Running])->sort(SortDirection::StartAsc)->getQuery(),
        );
        $statuses = [];
        foreach ($executions as $execution) {
            $statuses[] = $execution->getId() . ':' . $execution->getStatus()->name;
            if ($execution->getId() === '20210910') {
                // another process completes the second execution, while the result is iterated
                $second->setStatus(BatchStatus::Completed);
                $storage->store($second);
            }
        }

        self::assertSame(['20210910:Running'], $statuses);
    }

    public function testCountIgnoresLimit(): void
    {
        $storage = $this->createStorage(
            __DIR__ . '/fixtures/filesystem-job-execution',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        // Fixtures contain 5 executions in total.
        // With limit(2, 0), query() must return 2 results while count() must return 5.
        $query = (new QueryBuilder())->limit(2, 0)->getQuery();

        $results = [];
        foreach ($storage->query($query) as $execution) {
            $results[] = $execution;
        }
        self::assertCount(2, $results);
        self::assertSame(5, $storage->count($query));
    }

    public function testRetrieveFilePathNotFound(): void
    {
        $this->expectException(JobExecutionNotFoundException::class);

        $this->createStorage('/path/not/found')->retrieve('123456789', 'export');
    }

    public function testRemoveFilePathNotFound(): void
    {
        $this->expectException(CannotRemoveJobExecutionException::class);

        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        $this->createStorage('/path/not/found')->remove($jobExecution);
    }

    public function testRemove(): void
    {
        $jobExecution = JobExecution::createRoot('will_be_removed', 'export', new NullJobExecutionLogger());

        $serializer = $this->createSerializerMock();
        $serializer->expects(self::once())
            ->method('serialize')
            ->with($jobExecution)
            ->willReturn('serialized job execution');

        $path = self::STORAGE_DIR . '/export/will_be_removed.txt';
        $storage = $this->createStorage(serializer: $serializer);
        self::assertFileDoesNotExist($path);
        $storage->store($jobExecution);
        self::assertFileExists($path);
        $storage->remove($jobExecution);
        self::assertFileDoesNotExist($path);
    }

    public function testRemoveDeletesLogs(): void
    {
        $logs = self::createLogsDeletionSpy();
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/remove-logs',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
            $logs,
        );
        $export = self::createRootWithLogs('123', 'export', '123.log');
        $export->addChildExecution(JobExecution::createChild($export, 'extract'));
        $storage->store($export);

        $storage->remove($export);

        self::assertSame(['123.log'], $logs->deleted);
        self::assertFileDoesNotExist(self::STORAGE_DIR . '/remove-logs/export/123.json');
    }

    public function testRemoveChildDoesNotDeleteLogsOfTheRoot(): void
    {
        $logs = self::createLogsDeletionSpy();
        $storage = $this->createStorage(loggerFactory: $logs);
        $export = self::createRootWithLogs('123', 'export', '123.log');
        $export->addChildExecution($extract = JobExecution::createChild($export, 'extract'));
        @\mkdir(self::STORAGE_DIR . '/extract', 0777, true);
        \file_put_contents(self::STORAGE_DIR . '/extract/123.txt', 'serialized child job execution');

        $storage->remove($extract);

        self::assertSame([], $logs->deleted);
        self::assertFileDoesNotExist(self::STORAGE_DIR . '/extract/123.txt');
    }

    public function testRemoveWhenLogsCannotBeDeleted(): void
    {
        $storage = $this->createStorage(loggerFactory: self::createLogsDeletionSpy('123.log'));
        $export = self::createRootWithLogs('123', 'export', '123.log');
        @\mkdir(self::STORAGE_DIR . '/export', 0777, true);
        \file_put_contents(self::STORAGE_DIR . '/export/123.txt', 'serialized job execution');

        try {
            $storage->remove($export);
            self::fail('An exception should have been thrown.');
        } catch (CannotRemoveJobExecutionException $exception) {
            self::assertInstanceOf(CannotDeleteLogsException::class, $exception->getPrevious());
        }

        // the job execution stays, so its removal can be tried again
        self::assertFileExists(self::STORAGE_DIR . '/export/123.txt');
    }

    public function testRemoveFileNotWritable(): void
    {
        $this->expectException(CannotRemoveJobExecutionException::class);

        $jobExecution = JobExecution::createRoot('123456789', 'export', new NullJobExecutionLogger());
        $this->createStorage(self::READONLY_STORAGE_DIR)->remove($jobExecution);
    }

    public function testPurge(): void
    {
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/purge',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
        );

        foreach (['20210920', '20210922'] as $id) {
            $storage->store(JobExecution::createRoot($id, 'export', new NullJobExecutionLogger()));
        }
        foreach (['20210910', '20210915', '20210920'] as $id) {
            $storage->store(JobExecution::createRoot($id, 'list', new NullJobExecutionLogger()));
        }

        // limit is ignored by purge — all 3 "list" executions must be deleted
        $storage->purge((new QueryBuilder())->jobs(['list'])->limit(1, 0)->getQuery());

        self::assertExecutions(
            [
                ['export', '20210920'],
                ['export', '20210922'],
            ],
            $storage->query((new QueryBuilder())->getQuery()),
        );
        self::assertSame(2, $storage->count((new QueryBuilder())->getQuery()));
    }

    public function testPurgeSkipsUnreadableFiles(): void
    {
        $dir = self::STORAGE_DIR . '/purge-unreadable';
        $storage = $this->createStorage(
            $dir,
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock()))
        );
        $storage->store(JobExecution::createRoot('20210920', 'export', new NullJobExecutionLogger()));
        \file_put_contents($dir . '/export/invalid.json', 'not a job execution');

        $storage->purge((new QueryBuilder())->getQuery());

        self::assertFileDoesNotExist($dir . '/export/20210920.json');
        self::assertFileExists($dir . '/export/invalid.json');
    }

    public function testPurgeFileNotWritable(): void
    {
        $dir = self::STORAGE_DIR . '/purge-readonly';
        $storage = $this->createStorage(
            $dir,
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock()))
        );
        $storage->store(JobExecution::createRoot('20210920', 'export', new NullJobExecutionLogger()));
        \chmod($dir . '/export', 0555);

        try {
            $storage->purge((new QueryBuilder())->getQuery());
            self::fail('Purge was expected to fail.');
        } catch (CannotRemoveJobExecutionException $exception) {
            self::assertSame(
                'Cannot remove job execution "20210920" of job "export"',
                $exception->getMessage(),
            );
            self::assertInstanceOf(FilesystemException::class, $exception->getPrevious());
        } finally {
            \chmod($dir . '/export', 0777);
        }

        self::assertFileExists($dir . '/export/20210920.json');
    }

    public function testPurgeDeletesLogs(): void
    {
        $logs = self::createLogsDeletionSpy();
        $storage = $this->createStorage(
            self::STORAGE_DIR . '/purge-logs',
            new JsonJobExecutionSerializer(new InMemoryJobExecutionLoggerFactory(new SystemClock())),
            $logs,
        );
        foreach ([['123', 'export'], ['456', 'import'], ['789', 'import']] as [$id, $name]) {
            $execution = self::createRootWithLogs($id, $name, "$id.log");
            $execution->addChildExecution(JobExecution::createChild($execution, 'child'));
            $storage->store($execution);
        }

        $storage->purge((new QueryBuilder())->jobs(['import'])->getQuery());

        // one deletion per root job execution
        $deleted = $logs->deleted;
        \sort($deleted);
        self::assertSame(['456.log', '789.log'], $deleted);
        self::assertExecutions([['export', '123']], $storage->query((new QueryBuilder())->getQuery()));
    }
}

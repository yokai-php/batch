<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Storage;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Exception\JobExecutionNotFoundException;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Storage\NullJobExecutionStorage;

final class NullJobExecutionStorageTest extends TestCase
{
    public function testNoStorage(): void
    {
        $storage = new NullJobExecutionStorage();
        $storage->store(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger()));
        $storage->store($execution = JobExecution::createRoot('456', 'testing', new NullJobExecutionLogger()));
        $storage->remove($execution);
        $storage->remove(JobExecution::createRoot('unknown', 'execution', new NullJobExecutionLogger()));

        self::assertTrue(true); // no exception thrown in any case
    }

    public function testCannotRetrieve(): void
    {
        $this->expectException(JobExecutionNotFoundException::class);
        $storage = new NullJobExecutionStorage();
        $storage->store(JobExecution::createRoot('123', 'testing', new NullJobExecutionLogger()));
        $storage->retrieve('testing', '123');
    }
}

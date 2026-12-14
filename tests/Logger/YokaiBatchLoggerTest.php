<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Logger;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\Event\PostExecuteEvent;
use Yokai\Batch\Event\PreExecuteEvent;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;
use Yokai\Batch\Logger\YokaiBatchLogger;
use Yokai\Batch\Tests\Dummy\DebugEventDispatcher;

final class YokaiBatchLoggerTest extends TestCase
{
    public function testLaunch(): void
    {
        $dispatcher = new DebugEventDispatcher();
        $logger = new YokaiBatchLogger();

        $dispatcher->addListener(PreExecuteEvent::class, $logger->onPreExecute(...));
        $dispatcher->addListener(PostExecuteEvent::class, $logger->onPostExecute(...));

        $execution = JobExecution::createRoot(
            '123',
            'test.job_executor',
            new InMemoryJobExecutionLogger(new SystemClock())
        );

        $logger->log('info', 'before');
        $preExecuteEvent = new PreExecuteEvent($execution);
        $dispatcher->dispatch($preExecuteEvent);

        $logger->log('info', 'between');

        $postExecuteEvent = new PostExecuteEvent($execution);
        $dispatcher->dispatch($postExecuteEvent);
        $logger->log('info', 'after');

        $logs = $execution->getLogger()->getLogsContent();
        self::assertStringNotContainsString('before', $logs);
        self::assertStringContainsString('between', $logs);
        self::assertStringNotContainsString('after', $logs);
    }

    public function testLogAfterChildExecution(): void
    {
        $logger = new YokaiBatchLogger();
        $parent = JobExecution::createRoot('123', 'parent', new InMemoryJobExecutionLogger(new SystemClock()));
        $child = $parent->createChildExecution('child');

        $logger->onPreExecute(new PreExecuteEvent($parent));
        $logger->onPreExecute(new PreExecuteEvent($child));
        $logger->log('info', 'during child');
        $logger->onPostExecute(new PostExecuteEvent($child));
        $logger->log('info', 'after child');
        $logger->onPostExecute(new PostExecuteEvent($parent));
        $logger->log('info', 'after parent');

        $logs = $parent->getLogger()->getLogsContent();
        self::assertStringContainsString('during child', $logs);
        self::assertStringContainsString('after child', $logs);
        self::assertStringNotContainsString('after parent', $logs);
    }

    public function testLogBeforeAnyExecution(): void
    {
        $logger = new YokaiBatchLogger();
        $logger->log('info', 'nothing running');

        $execution = JobExecution::createRoot('123', 'test', new InMemoryJobExecutionLogger(new SystemClock()));
        $logger->onPostExecute(new PostExecuteEvent($execution));
        $logger->log('info', 'still nothing');

        self::assertSame('', $execution->getLogger()->getLogsContent());
    }

    public function testPostExecuteForgetsItsOwnExecutionOnly(): void
    {
        $logger = new YokaiBatchLogger();
        $first = JobExecution::createRoot('1', 'first', new InMemoryJobExecutionLogger(new SystemClock()));
        $second = JobExecution::createRoot('2', 'second', new InMemoryJobExecutionLogger(new SystemClock()));

        $logger->onPreExecute(new PreExecuteEvent($first));
        $logger->onPreExecute(new PreExecuteEvent($second));
        // Unbalanced events: the first execution ends while the second one is still running.
        $logger->onPostExecute(new PostExecuteEvent($first));
        $logger->log('info', 'in second');
        $logger->onPostExecute(new PostExecuteEvent($second));
        $logger->log('info', 'nowhere');

        self::assertStringContainsString('in second', $second->getLogger()->getLogsContent());
        self::assertStringNotContainsString('nowhere', $second->getLogger()->getLogsContent());
        self::assertSame('', $first->getLogger()->getLogsContent());
    }
}

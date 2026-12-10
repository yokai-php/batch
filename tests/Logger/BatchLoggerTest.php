<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Logger;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Event\PostExecuteEvent;
use Yokai\Batch\Event\PreExecuteEvent;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\BatchLogger;
use Yokai\Batch\Tests\Dummy\DebugEventDispatcher;

class BatchLoggerTest extends TestCase
{
    public function testLaunch(): void
    {
        $dispatcher = new DebugEventDispatcher();
        $logger = new BatchLogger();

        $dispatcher->addListener(PreExecuteEvent::class, [$logger, 'onPreExecute']);
        $dispatcher->addListener(PostExecuteEvent::class, [$logger, 'onPostExecute']);

        $execution = JobExecution::createRoot('123', 'test.job_executor');

        $logger->log('info', 'before');
        $preExecuteEvent = new PreExecuteEvent($execution);
        $dispatcher->dispatch($preExecuteEvent);

        $logger->log('info', 'between');

        $postExecuteEvent = new PostExecuteEvent($execution);
        $dispatcher->dispatch($postExecuteEvent);
        $logger->log('info', 'after');

        self::assertStringNotContainsString('before', $execution->getLogs()->__toString());
        self::assertStringContainsString('between', $execution->getLogs()->__toString());
        self::assertStringNotContainsString('after', $execution->getLogs()->__toString());
    }

    public function testLogAfterChildExecution(): void
    {
        $logger = new BatchLogger();
        $parent = JobExecution::createRoot('123', 'parent');
        $child = $parent->createChildExecution('child');

        $logger->onPreExecute(new PreExecuteEvent($parent));
        $logger->onPreExecute(new PreExecuteEvent($child));
        $logger->log('info', 'during child');
        $logger->onPostExecute(new PostExecuteEvent($child));
        $logger->log('info', 'after child');
        $logger->onPostExecute(new PostExecuteEvent($parent));
        $logger->log('info', 'after parent');

        $logs = $parent->getLogs()->__toString();
        self::assertStringContainsString('during child', $logs);
        self::assertStringContainsString('after child', $logs);
        self::assertStringNotContainsString('after parent', $logs);
    }

    public function testLogBeforeAnyExecution(): void
    {
        $logger = new BatchLogger();
        $logger->log('info', 'nothing running');

        $execution = JobExecution::createRoot('123', 'test');
        $logger->onPostExecute(new PostExecuteEvent($execution));
        $logger->log('info', 'still nothing');

        self::assertSame('', $execution->getLogs()->__toString());
    }

    public function testPostExecuteForgetsItsOwnExecutionOnly(): void
    {
        $logger = new BatchLogger();
        $first = JobExecution::createRoot('1', 'first');
        $second = JobExecution::createRoot('2', 'second');

        $logger->onPreExecute(new PreExecuteEvent($first));
        $logger->onPreExecute(new PreExecuteEvent($second));
        // Unbalanced events: the first execution ends while the second one is still running.
        $logger->onPostExecute(new PostExecuteEvent($first));
        $logger->log('info', 'in second');
        $logger->onPostExecute(new PostExecuteEvent($second));
        $logger->log('info', 'nowhere');

        self::assertStringContainsString('in second', $second->getLogs()->__toString());
        self::assertStringNotContainsString('nowhere', $second->getLogs()->__toString());
        self::assertSame('', $first->getLogs()->__toString());
    }
}

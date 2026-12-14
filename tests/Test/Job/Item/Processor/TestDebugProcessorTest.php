<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Test\Job\Item\Processor;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\Item\Processor\CallbackProcessor;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;
use Yokai\Batch\Test\Job\Item\Processor\TestDebugProcessor;

final class TestDebugProcessorTest extends TestCase
{
    public function test(): void
    {
        $processor = new TestDebugProcessor(new CallbackProcessor(fn($item) => (string)$item));
        $processor->assertWasNotConfigured();
        $processor->assertWasNotUsed();

        $processor->configure(JobExecution::createRoot('123456', 'testing', new NullJobExecutionLogger()));
        $processor->initialize();
        self::assertSame('123', $processor->process(123));
        $processor->terminate(BatchStatus::Completed);

        $processor->assertWasConfigured();
        $processor->assertWasUsed();
    }
}

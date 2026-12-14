<?php

declare(strict_types=1);

namespace Yokai\Batch\Tests\Job;

use PHPUnit\Framework\TestCase;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobExecutionAwareTrait;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\NullJobExecutionLogger;

final class JobExecutionAwareTraitTest extends TestCase
{
    public function testAccessors(): void
    {
        $root = JobExecution::createRoot('123', 'export', new NullJobExecutionLogger());
        $root->addChildExecution($child = JobExecution::createChild($root, 'extract'));

        $aware = new class implements JobExecutionAwareInterface {
            use JobExecutionAwareTrait;

            public function jobExecution(): JobExecution
            {
                return $this->getJobExecution();
            }

            public function rootExecution(): JobExecution
            {
                return $this->getRootExecution();
            }
        };
        $aware->setJobExecution($child);

        self::assertSame($child, $aware->jobExecution());
        self::assertSame($root, $aware->rootExecution());
    }
}

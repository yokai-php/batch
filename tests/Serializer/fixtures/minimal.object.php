<?php

declare(strict_types=1);

use Yokai\Batch\Clock\SystemClock;
use Yokai\Batch\JobExecution;
use Yokai\Batch\Logger\InMemoryJobExecutionLogger;

return JobExecution::createRoot('123456789', 'export', new InMemoryJobExecutionLogger(new SystemClock()));

<?php

declare(strict_types=1);

namespace Yokai\Batch\Job\Item;

use Throwable;
use Yokai\Batch\BatchStatus;
use Yokai\Batch\Job\JobExecutionAwareInterface;
use Yokai\Batch\Job\JobParametersAwareInterface;
use Yokai\Batch\Job\SummaryAwareInterface;
use Yokai\Batch\JobExecution;

/**
 * Use this trait whenever you have objects that might implement :
 * - {@see JobExecutionAwareInterface}
 * - {@see JobParametersAwareInterface}
 * - {@see SummaryAwareInterface}
 * - {@see InitializableInterface}
 * - {@see TerminableInterface}
 */
trait ElementConfiguratorTrait
{
    private function configureElementJobContext(object $element, JobExecution $jobExecution): void
    {
        if ($element instanceof JobExecutionAwareInterface) {
            $element->setJobExecution($jobExecution);
        }
        if ($element instanceof JobParametersAwareInterface) {
            $element->setJobParameters($jobExecution->getParameters());
        }
        if ($element instanceof SummaryAwareInterface) {
            $element->setSummary($jobExecution->getSummary());
        }
    }

    private function initializeElement(object $element): void
    {
        if ($element instanceof InitializableInterface) {
            $element->initialize();
        }
    }

    private function terminateElement(object $element, BatchStatus $status): void
    {
        if ($element instanceof TerminableInterface) {
            $element->terminate($status);
        }
    }

    /**
     * Configure and initialize elements, in order.
     *
     * When an element fails to initialize, the elements initialized before it
     * are terminated with a {@see BatchStatus::Failed} status, and the error is thrown.
     *
     * @param iterable<object> $elements
     */
    private function initializeElements(iterable $elements, JobExecution $jobExecution): void
    {
        $initialized = [];

        try {
            foreach ($elements as $element) {
                $this->configureElementJobContext($element, $jobExecution);
                $this->initializeElement($element);
                $initialized[] = $element;
            }
        } catch (Throwable $exception) {
            $this->terminateElements($initialized, BatchStatus::Failed, $jobExecution);

            throw $exception;
        }
    }

    /**
     * Terminate elements, in order. Every element is terminated, even when another one fails to.
     *
     * With a {@see BatchStatus::Failed} status, errors thrown while terminating are logged,
     * so they never hide the error that made the execution fail.
     * Otherwise, the first error makes the execution fail:
     * the following elements are terminated with a {@see BatchStatus::Failed} status, and the error is thrown.
     *
     * @param iterable<object> $elements
     */
    private function terminateElements(iterable $elements, BatchStatus $status, JobExecution $jobExecution): void
    {
        $error = null;
        foreach ($elements as $element) {
            try {
                $this->terminateElement($element, $status);
            } catch (Throwable $exception) {
                if ($status === BatchStatus::Failed) {
                    $jobExecution->logError(
                        $exception,
                        \sprintf('An error occurred while terminating %s.', \get_debug_type($element)),
                    );

                    continue;
                }

                $error = $exception;
                $status = BatchStatus::Failed;
            }
        }

        if ($error !== null) {
            throw $error;
        }
    }
}

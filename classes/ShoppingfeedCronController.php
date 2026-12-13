<?php
/**
 * Copyright since 2019 Shopping Feed
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to tech@202-ecommerce.com so we can send you a copy immediately.
 *
 * @author    202 ecommerce <tech@202-ecommerce.com>
 * @copyright Since 2019 Shopping Feed
 * @license   https://opensource.org/licenses/AFL-3.0  Academic Free License (AFL 3.0)
 */

use ShoppingfeedAddon\Services\SfProcessMonitorHandler;
use ShoppingfeedClasslib\Extensions\ProcessLogger\ProcessLoggerHandler;
use ShoppingfeedClasslib\Extensions\ProcessMonitor\Controllers\Front\CronController;
use ShoppingfeedClasslib\Extensions\ProcessMonitor\ProcessMonitorHandler;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ShoppingfeedCronController extends CronController
{
    /**
     * Added for a compatibility with PS 1.6
     *
     * @param string|null $value
     * @param string|null $controller
     * @param string|null $method
     *
     * @throws PrestaShopException
     */
    protected function ajaxDie($value = null, $controller = null, $method = null)
    {
        $this->ajaxRender($value, $controller, $method);
        exit;
    }

    /**
     * Added for a compatibility with PS 1.6
     *
     * @param null $value
     * @param null $controller
     * @param null $method
     *
     * @throws PrestaShopException
     */
    protected function ajaxRender($value = null, $controller = null, $method = null)
    {
        if ($controller === null) {
            $controller = get_class($this);
        }

        if ($method === null) {
            $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
            $method = $bt[1]['function'];
        }

        /* @deprecated deprecated since 1.6.1.1 */
        Hook::exec('actionAjaxDieBefore', ['controller' => $controller, 'method' => $method, 'value' => $value]);

        /*
         * @deprecated deprecated since 1.6.1.1
         * use 'actionAjaxDie'.$controller.$method.'Before' instead
         */
        Hook::exec('actionBeforeAjaxDie' . $controller . $method, ['value' => $value]);
        Hook::exec('actionAjaxDie' . $controller . $method . 'Before', ['value' => $value]);
        header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');

        echo $value;
    }

    public function initContent()
    {
        /* @phpstan-ignore-next-line */
        $this->processMonitor = new SfProcessMonitorHandler();
        $processName = $this->getProcessName();

        if (false === ($data = $this->processMonitor->lock($processName))) {
            $return = ['success' => false, 'error' => 'Lock return false. Process ID already in run.'];
            $this->ajaxDie(json_encode($return));
        }

        try {
            Hook::exec(
                'actionProcessMonitorExecution',
                [
                    'processName' => $processName,
                    'processData' => $data,
                ],
                null,
                true
            );

            Hook::exec(
                'actionShoppingfeedProcessMonitorExecution',
                [
                    'processName' => $processName,
                    'processData' => $data,
                ],
                null,
                true
            );

            $data = $this->processCron($data);
        } catch (Throwable $e) {
            $this->handleProcessFailure($this->processMonitor, $processName, $data, $e);

            throw new Exception('Process Monitor Failed.', 0, $e);
        }

        $this->processMonitor->unlock($data);

        $return = ['success' => true];
        $this->ajaxDie(json_encode($return));
    }

    /**
     * Logs the error and releases the lock of a process that failed,
     * so the next cron run doesn't have to wait for the one-hour takeover.
     *
     * @param ProcessMonitorHandler $processMonitor
     * @param string $processName
     * @param mixed $data the process data read when locking, saved back as is
     * @param Throwable $e
     */
    protected function handleProcessFailure($processMonitor, $processName, $data, Throwable $e)
    {
        try {
            $rootCause = $e;
            while ($rootCause->getPrevious() !== null) {
                $rootCause = $rootCause->getPrevious();
            }

            ProcessLoggerHandler::addLog(
                sprintf(
                    'Process failed: %s: %s in %s:%d',
                    get_class($rootCause),
                    $rootCause->getMessage(),
                    $rootCause->getFile(),
                    $rootCause->getLine()
                ),
                $processMonitor->getProcessObjectModelName(),
                $processMonitor->getProcessObjectModelId(),
                $processName,
                'error'
            );
            // Closing the logger also prevents its shutdown function from logging the rethrown error again
            ProcessLoggerHandler::closeLogger();
            $processMonitor->unlock(is_array($data) ? $data : []);
        } catch (Throwable $cleanupError) {
            // The original error is rethrown by the caller, it matters more than this one
        }
    }
}

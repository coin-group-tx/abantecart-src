<?php

use lib\KlaviyoCatalogSync;

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

class ControllerResponsesExtensionKlaviyo extends AController
{
    public function cronSyncKlaviyoCatalog()
    {
        if (!(int) $this->request->get['cron']) {
            return;
        }
        ini_set('max_execution_time', 120);
        $lockHandle = acquireProcessLock(DIR_LOGS . 'klaviyo' . DS . 'catalog_sync.lock', $error);
        if (!$lockHandle) {
            $this->cronLockSkipped(__FUNCTION__, $error);
            return;
        }
        try {
            $summary = (new KlaviyoCatalogSync($this->registry))->run();
            $this->log->write(__FUNCTION__ . ': ' . var_export($summary, true));
        } finally {
            releaseProcessLock($lockHandle);
        }
    }

    /**
     * Log and output the reason why a cron method was skipped (see acquireProcessLock())
     *
     * @param string $caller
     * @param string|null $error
     *
     * @return void
     */
    protected function cronLockSkipped(string $caller, ?string $error): void
    {
        $message = $caller . ': ' . $error . '. Skipped.';
        $this->log->write($message);
        echo $message;
    }
}

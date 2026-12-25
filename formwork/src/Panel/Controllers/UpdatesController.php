<?php

namespace Formwork\Panel\Controllers;

use Formwork\Backup\Backupper;
use Formwork\Cache\CacheManager;
use Formwork\Http\JsonResponse;
use Formwork\Http\Response;
use Formwork\Http\ResponseStatus;
use Formwork\Translations\Exceptions\TranslatedException;
use Formwork\Updater\Updater;
use Formwork\Users\Attributes\Permission;
use RuntimeException;

final class UpdatesController extends AbstractController
{
    /**
     * Updates@check action
     */
    #[Permission('panel.updates.check')]
    public function check(Updater $updater): JsonResponse|Response
    {
        try {
            $upToDate = $updater->checkUpdates();
        } catch (RuntimeException) {
            return JsonResponse::error($this->translate('panel.updates.status.cannotCheck'), ResponseStatus::InternalServerError, [
                'status' => $this->translate('panel.updates.status.cannotCheck'),
            ]);
        }
        if ($upToDate) {
            return JsonResponse::success($this->translate('panel.updates.status.upToDate'), data: [
                'uptodate' => true,
            ]);
        }
        return JsonResponse::success($this->translate('panel.updates.status.found'), data: [
            'uptodate' => false,
            'release'  => $updater->latestRelease(),
        ]);
    }

    /**
     * Updates@update action
     */
    #[Permission('panel.updates.update')]
    public function update(
        Updater $updater,
        CacheManager $cacheManager,
        Backupper $backupper,
    ): JsonResponse|Response {
        if ($this->config->getBool('system.updates.backupBefore')) {
            try {
                $backupper->backup();
            } catch (TranslatedException) {
                return JsonResponse::error($this->translate('panel.updates.status.cannotMakeBackup'), ResponseStatus::InternalServerError, [
                    'status' => $this->translate('panel.updates.status.cannotMakeBackup'),
                ]);
            }
        }
        try {
            $updater->update();
        } catch (RuntimeException) {
            return JsonResponse::error($this->translate('panel.updates.status.cannotInstall'), ResponseStatus::InternalServerError, [
                'status' => $this->translate('panel.updates.status.cannotInstall'),
            ]);
        }

        // Clear all caches, as their data may depend on the previous version
        foreach ($cacheManager->getAll() as $cache) {
            $cache->clear();
        }

        return JsonResponse::success($this->translate('panel.updates.installed'), data: [
            'status' => $this->translate('panel.updates.status.upToDate'),
        ]);
    }
}

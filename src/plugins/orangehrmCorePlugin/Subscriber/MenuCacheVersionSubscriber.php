<?php

/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace OrangeHRM\Core\Subscriber;

use OrangeHRM\Core\Traits\Auth\AuthUserTrait;
use OrangeHRM\Core\Traits\Service\ConfigServiceTrait;
use OrangeHRM\Core\Traits\Service\MenuServiceTrait;
use OrangeHRM\Framework\Event\AbstractEventSubscriber;
use OrangeHRM\Pim\Service\PIMLeftMenuService;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Fork: drops the session-cached main menu and PIM tabs once `instance.version` changes,
 * so that configuration applied by a migration (e.g. disabled modules, revoked tabs)
 * shows up for logged-in users without a new login.
 */
class MenuCacheVersionSubscriber extends AbstractEventSubscriber
{
    use AuthUserTrait;
    use ConfigServiceTrait;
    use MenuServiceTrait;

    public const SESSION_KEY_CACHE_VERSION = 'core.menu.cache_version';
    public const CONFIG_KEY_INSTANCE_VERSION = 'instance.version';

    protected ?PIMLeftMenuService $pimLeftMenuService = null;

    /**
     * @inheritDoc
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                ['onRequestEvent', 0],
            ],
        ];
    }

    /**
     * @return PIMLeftMenuService
     */
    public function getPimLeftMenuService(): PIMLeftMenuService
    {
        return $this->pimLeftMenuService ??= new PIMLeftMenuService();
    }

    /**
     * @param PIMLeftMenuService $pimLeftMenuService
     */
    public function setPimLeftMenuService(PIMLeftMenuService $pimLeftMenuService): void
    {
        $this->pimLeftMenuService = $pimLeftMenuService;
    }

    /**
     * @param RequestEvent $event
     */
    public function onRequestEvent(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $authUser = $this->getAuthUser();
        if (!$authUser->isAuthenticated()) {
            return;
        }

        $instanceVersion = $this->getConfigService()
            ->getConfigDao()
            ->getValue(self::CONFIG_KEY_INSTANCE_VERSION);
        if ($authUser->getAttribute(self::SESSION_KEY_CACHE_VERSION) === $instanceVersion) {
            return;
        }

        $this->getMenuService()->invalidateCachedMenuItems();
        $this->getPimLeftMenuService()->clearCachedMenu();
        $authUser->setAttribute(self::SESSION_KEY_CACHE_VERSION, $instanceVersion);
    }
}

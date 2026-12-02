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

namespace OrangeHRM\Tests\Core\Subscriber;

use OrangeHRM\Authentication\Auth\User;
use OrangeHRM\Core\Dao\ConfigDao;
use OrangeHRM\Core\Service\ConfigService;
use OrangeHRM\Core\Service\MenuService;
use OrangeHRM\Core\Subscriber\MenuCacheVersionSubscriber;
use OrangeHRM\Framework\Http\Request;
use OrangeHRM\Framework\Services;
use OrangeHRM\Pim\Service\PIMLeftMenuService;
use OrangeHRM\Tests\Util\KernelTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * @group Core
 * @group Subscriber
 */
class MenuCacheVersionSubscriberTest extends KernelTestCase
{
    private function createRequestEvent(int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $kernel = $this->getMockBuilder(HttpKernelInterface::class)->getMock();
        return new RequestEvent($kernel, new Request(), $type);
    }

    /**
     * @param bool $authenticated
     * @param string|null $cachedVersion
     * @return User|\PHPUnit\Framework\MockObject\MockObject
     */
    private function createAuthUser(bool $authenticated, ?string $cachedVersion)
    {
        $authUser = $this->getMockBuilder(User::class)
            ->onlyMethods(['isAuthenticated', 'getAttribute', 'setAttribute'])
            ->disableOriginalConstructor()
            ->getMock();
        $authUser->method('isAuthenticated')->willReturn($authenticated);
        $authUser->method('getAttribute')
            ->willReturnCallback(
                fn (string $name, $default = null) => $name === MenuCacheVersionSubscriber::SESSION_KEY_CACHE_VERSION
                    ? $cachedVersion
                    : $default
            );
        return $authUser;
    }

    private function createConfigService(string $instanceVersion): ConfigService
    {
        $configDao = $this->getMockBuilder(ConfigDao::class)
            ->onlyMethods(['getValue'])
            ->getMock();
        $configDao->method('getValue')
            ->with(MenuCacheVersionSubscriber::CONFIG_KEY_INSTANCE_VERSION)
            ->willReturn($instanceVersion);
        $configService = new ConfigService();
        $configService->setConfigDao($configDao);
        return $configService;
    }

    private function createSubscriber(
        $authUser,
        ConfigService $configService,
        MenuService $menuService,
        PIMLeftMenuService $pimLeftMenuService
    ): MenuCacheVersionSubscriber {
        $this->createKernelWithMockServices([
            Services::AUTH_USER => $authUser,
            Services::CONFIG_SERVICE => $configService,
            Services::MENU_SERVICE => $menuService,
        ]);
        $subscriber = new MenuCacheVersionSubscriber();
        $subscriber->setPimLeftMenuService($pimLeftMenuService);
        return $subscriber;
    }

    public function testInvalidatesCachesWhenVersionChanged(): void
    {
        $authUser = $this->createAuthUser(true, '5.9.0');
        $authUser->expects($this->once())
            ->method('setAttribute')
            ->with(MenuCacheVersionSubscriber::SESSION_KEY_CACHE_VERSION, '5.9.0.1');

        $menuService = $this->getMockBuilder(MenuService::class)
            ->onlyMethods(['invalidateCachedMenuItems'])
            ->getMock();
        $menuService->expects($this->once())->method('invalidateCachedMenuItems');

        $pimLeftMenuService = $this->getMockBuilder(PIMLeftMenuService::class)
            ->onlyMethods(['clearCachedMenu'])
            ->getMock();
        $pimLeftMenuService->expects($this->once())->method('clearCachedMenu');

        $subscriber = $this->createSubscriber(
            $authUser,
            $this->createConfigService('5.9.0.1'),
            $menuService,
            $pimLeftMenuService
        );
        $subscriber->onRequestEvent($this->createRequestEvent());
    }

    public function testInvalidatesCachesWhenNoVersionInSession(): void
    {
        $authUser = $this->createAuthUser(true, null);
        $authUser->expects($this->once())
            ->method('setAttribute')
            ->with(MenuCacheVersionSubscriber::SESSION_KEY_CACHE_VERSION, '5.9.0.1');

        $menuService = $this->getMockBuilder(MenuService::class)
            ->onlyMethods(['invalidateCachedMenuItems'])
            ->getMock();
        $menuService->expects($this->once())->method('invalidateCachedMenuItems');

        $pimLeftMenuService = $this->getMockBuilder(PIMLeftMenuService::class)
            ->onlyMethods(['clearCachedMenu'])
            ->getMock();
        $pimLeftMenuService->expects($this->once())->method('clearCachedMenu');

        $subscriber = $this->createSubscriber(
            $authUser,
            $this->createConfigService('5.9.0.1'),
            $menuService,
            $pimLeftMenuService
        );
        $subscriber->onRequestEvent($this->createRequestEvent());
    }

    public function testDoesNothingWhenVersionUnchanged(): void
    {
        $authUser = $this->createAuthUser(true, '5.9.0.1');
        $authUser->expects($this->never())->method('setAttribute');

        $menuService = $this->getMockBuilder(MenuService::class)
            ->onlyMethods(['invalidateCachedMenuItems'])
            ->getMock();
        $menuService->expects($this->never())->method('invalidateCachedMenuItems');

        $pimLeftMenuService = $this->getMockBuilder(PIMLeftMenuService::class)
            ->onlyMethods(['clearCachedMenu'])
            ->getMock();
        $pimLeftMenuService->expects($this->never())->method('clearCachedMenu');

        $subscriber = $this->createSubscriber(
            $authUser,
            $this->createConfigService('5.9.0.1'),
            $menuService,
            $pimLeftMenuService
        );
        $subscriber->onRequestEvent($this->createRequestEvent());
    }

    public function testDoesNothingWhenNotAuthenticated(): void
    {
        $authUser = $this->createAuthUser(false, null);
        $authUser->expects($this->never())->method('setAttribute');

        $menuService = $this->getMockBuilder(MenuService::class)
            ->onlyMethods(['invalidateCachedMenuItems'])
            ->getMock();
        $menuService->expects($this->never())->method('invalidateCachedMenuItems');

        $pimLeftMenuService = $this->getMockBuilder(PIMLeftMenuService::class)
            ->onlyMethods(['clearCachedMenu'])
            ->getMock();
        $pimLeftMenuService->expects($this->never())->method('clearCachedMenu');

        $subscriber = $this->createSubscriber(
            $authUser,
            $this->createConfigService('5.9.0.1'),
            $menuService,
            $pimLeftMenuService
        );
        $subscriber->onRequestEvent($this->createRequestEvent());
    }

    public function testDoesNothingOnSubRequest(): void
    {
        $authUser = $this->createAuthUser(true, null);
        $authUser->expects($this->never())->method('setAttribute');

        $menuService = $this->getMockBuilder(MenuService::class)
            ->onlyMethods(['invalidateCachedMenuItems'])
            ->getMock();
        $menuService->expects($this->never())->method('invalidateCachedMenuItems');

        $pimLeftMenuService = $this->getMockBuilder(PIMLeftMenuService::class)
            ->onlyMethods(['clearCachedMenu'])
            ->getMock();

        $subscriber = $this->createSubscriber(
            $authUser,
            $this->createConfigService('5.9.0.1'),
            $menuService,
            $pimLeftMenuService
        );
        $subscriber->onRequestEvent($this->createRequestEvent(HttpKernelInterface::SUB_REQUEST));
    }

    public function testSubscribedToKernelRequest(): void
    {
        $this->assertArrayHasKey('kernel.request', MenuCacheVersionSubscriber::getSubscribedEvents());
    }
}

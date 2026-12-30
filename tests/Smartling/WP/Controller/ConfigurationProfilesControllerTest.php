<?php

namespace Smartling\Tests\WP\Controller;

use PHPUnit\Framework\TestCase;
use Smartling\ApiWrapperInterface;
use Smartling\DbAl\LocalizationPluginProxyInterface;
use Smartling\DbAl\UploadQueueManager;
use Smartling\Helpers\AdminPostSecurityChecker;
use Smartling\Helpers\WpObjectCache;
use Smartling\Helpers\PluginInfo;
use Smartling\Helpers\SiteHelper;
use Smartling\Queue\QueueInterface;
use Smartling\Settings\SettingsManager;
use Smartling\Submissions\SubmissionManager;
use Smartling\WP\Controller\ConfigurationProfilesController;

class ConfigurationProfilesControllerTest extends TestCase {

    private array $storedRequest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storedRequest = $_REQUEST;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_REQUEST = $this->storedRequest;
    }

    public function testPurgeUploadQueue(): void
    {
        $_REQUEST = ['_c_action' => ConfigurationProfilesController::ACTION_QUEUE_PURGE, 'argument' => QueueInterface::UPLOAD_QUEUE];

        $uploadQueueManager = $this->createMock(UploadQueueManager::class);
        $uploadQueueManager->expects($this->once())->method('purge');

        $x = $this->getController($uploadQueueManager);

        $this->assertEquals([
            'data' => [],
            'errors' => [],
            'messages' => [],
            'status' => ['code' => 200, 'message' => 'Ok'],
        ], $x->processCnq());
    }

    /**
     * @dataProvider invalidArgumentProvider
     */
    public function testRejectsArgumentsOutsideOfAllowList(string $action, string $argument): void
    {
        $_REQUEST = ['_c_action' => $action, 'argument' => $argument];
        $queue = $this->createMock(QueueInterface::class);
        $queue->expects($this->never())->method('purge');

        $result = $this->getController($this->createMock(UploadQueueManager::class), $queue)->processCnq();

        $this->assertSame(400, $result['status']['code']);
    }

    public function invalidArgumentProvider(): array
    {
        return [
            'arbitrary hook' => [ConfigurationProfilesController::ACTION_QUEUE_FORCE, 'wp_logout'],
            'queue name is not a job' => [ConfigurationProfilesController::ACTION_QUEUE_FORCE, QueueInterface::UPLOAD_QUEUE],
            'unknown queue' => [ConfigurationProfilesController::ACTION_QUEUE_PURGE, 'unknown'],
        ];
    }

    public function testUnauthorizedRequestsDoNothing(): void
    {
        $_REQUEST = ['_c_action' => ConfigurationProfilesController::ACTION_QUEUE_PURGE, 'argument' => QueueInterface::UPLOAD_QUEUE];
        $uploadQueueManager = $this->createMock(UploadQueueManager::class);
        $uploadQueueManager->expects($this->never())->method('purge');
        $checker = $this->createMock(AdminPostSecurityChecker::class);
        $checker->expects($this->exactly(3))->method('enforce')->willReturn(false);
        $this->expectOutputString('');

        $x = $this->getController($uploadQueueManager, securityChecker: $checker);
        $x->processCnqAction();
        $x->downloadLog();
        $x->cleanLog();
    }

    private function getController(
        UploadQueueManager $uploadQueueManager,
        ?QueueInterface $queue = null,
        ?AdminPostSecurityChecker $securityChecker = null,
    ): ConfigurationProfilesController {
        return new ConfigurationProfilesController(
            $this->createMock(ApiWrapperInterface::class),
            $this->createMock(LocalizationPluginProxyInterface::class),
            $this->createMock(PluginInfo::class),
            $this->createMock(SettingsManager::class),
            $this->createMock(SiteHelper::class),
            $this->createMock(SubmissionManager::class),
            $this->createMock(WpObjectCache::class),
            $queue ?? $this->createMock(QueueInterface::class),
            $uploadQueueManager,
            $securityChecker ?? $this->createMock(AdminPostSecurityChecker::class),
        );
    }
}

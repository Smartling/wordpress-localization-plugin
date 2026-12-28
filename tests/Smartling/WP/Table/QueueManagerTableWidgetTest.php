<?php

namespace {
    if (!class_exists('WP_List_Table')) {
        class WP_List_Table
        {
            public function __construct($args = [])
            {
            }

            public function get_pagenum()
            {
                return 1;
            }

            public function set_pagination_args($args)
            {
            }
        }
    }

    if (!function_exists('__')) {
        function __($a)
        {
            return $a;
        }
    }

    if (!function_exists('esc_html')) {
        function esc_html($a)
        {
            return htmlspecialchars($a, ENT_QUOTES);
        }
    }

    if (!function_exists('wp_create_nonce')) {
        function wp_create_nonce($action = -1)
        {
            return 'test-nonce';
        }
    }

    if (!function_exists('admin_url')) {
        function admin_url($path = '')
        {
            return 'http://example.com/wp-admin/' . ltrim($path, '/');
        }
    }
}

namespace Smartling\Tests\Smartling\WP\Table {

    use PHPUnit\Framework\TestCase;
    use Smartling\ApiWrapperInterface;
    use Smartling\DbAl\UploadQueueManager;
    use Smartling\Queue\QueueInterface;
    use Smartling\Settings\ConfigurationProfileEntity;
    use Smartling\Settings\Locale;
    use Smartling\Settings\SettingsManager;
    use Smartling\Submissions\SubmissionManager;
    use Smartling\Vendor\GuzzleHttp\Exception\RequestException;
    use Smartling\Vendor\GuzzleHttp\Psr7\Request;
    use Smartling\Vendor\GuzzleHttp\Psr7\Response;
    use Smartling\Vendor\Smartling\Exceptions\SmartlingApiException;
    use Smartling\WP\Table\QueueManagerTableWidget;

    class QueueManagerTableWidgetTest extends TestCase
    {
        private function buildWidget(
            ApiWrapperInterface $api,
            int $uploadQueueCount = 1,
            int $downloadQueueCount = 0,
        ): QueueManagerTableWidget {
            $profile = $this->createMock(ConfigurationProfileEntity::class);
            $profile->method('getProjectId')->willReturn('testProject');

            $sourceLocale = $this->createMock(Locale::class);
            $sourceLocale->method('getBlogId')->willReturn(1);
            $profile->method('getSourceLocale')->willReturn($sourceLocale);

            $settingsManager = $this->createMock(SettingsManager::class);
            $settingsManager->method('getActiveProfile')->willReturn($profile);

            $queue = $this->createMock(QueueInterface::class);
            $queue->method('stats')->willReturn([
                QueueInterface::QUEUE_NAME_LAST_MODIFIED_CHECK_QUEUE => 0,
                QueueInterface::QUEUE_NAME_DOWNLOAD_QUEUE => $downloadQueueCount,
            ]);

            $uploadQueueManager = $this->createMock(UploadQueueManager::class);
            $uploadQueueManager->method('count')->willReturn($uploadQueueCount);

            $submissionManager = $this->createMock(SubmissionManager::class);
            $submissionManager->method('getTotalInCheckStatusHelperQueue')->willReturn(0);

            // Use an anonymous subclass to bypass WP_List_Table::__construct(), which
            // calls convert_to_screen() / get_current_screen() and requires a fully
            // initialised WordPress admin environment that is unavailable in unit tests.
            return new class(
                $api,
                $queue,
                $settingsManager,
                $submissionManager,
                $uploadQueueManager,
            ) extends QueueManagerTableWidget {
                /** @noinspection PhpMissingParentConstructorInspection */
                public function __construct(
                    protected ApiWrapperInterface $api,
                    protected QueueInterface $queue,
                    protected SettingsManager $settingsManager,
                    protected SubmissionManager $submissionManager,
                    protected UploadQueueManager $uploadQueueManager,
                ) {
                    $this->setSource([]);
                }
            };
        }
        public function testPrepareItemsDoesNotThrowWhenApiCredentialsAreInvalid(): void
        {
            $authError = new SmartlingApiException(
                [['key' => 'authentication.failed', 'message' => 'Invalid credentials']],
                401,
            );

            $api = $this->createMock(ApiWrapperInterface::class);
            $api->method('acquireLock')->willThrowException($authError);

            $widget = $this->buildWidget($api, downloadQueueCount: 3);

            $widget->prepare_items();

            $this->assertNotEmpty($widget->items);
            $downloadRow = $widget->items[3];
            $this->assertStringContainsString('API error', $downloadRow['run_cron']);
            $this->assertStringContainsString('Invalid credentials', $downloadRow['run_cron']);
        }

        public function testPrepareItemsShowsRunningMessageWhenLockHeld(): void
        {
            $lockError = new SmartlingApiException(
                [['key' => 'resource.locked', 'message' => 'Resource is locked']],
                423,
            );

            $api = $this->createMock(ApiWrapperInterface::class);
            $api->method('acquireLock')->willThrowException($lockError);

            $widget = $this->buildWidget($api, downloadQueueCount: 3);

            $widget->prepare_items();

            $downloadRow = $widget->items[3];
            $this->assertStringContainsString('Running', $downloadRow['run_cron']);
        }

        public function testPrepareItemsShowsRunningMessageWhenSdkWrapsGuzzle423(): void
        {
            // Reproduces the real SDK behavior: BaseApiAbstract::sendRequest() catches
            // Guzzle's ClientException for a 423 Locked response and wraps it in a
            // SmartlingApiException whose errors array is empty (only the message is set).
            $guzzleException = new RequestException(
                'Client error: `POST https://api.smartling.com/distributed-lock-api/v2/projects/x/locks` resulted in a `423 Locked` response',
                new Request('POST', 'https://api.smartling.com/distributed-lock-api/v2/projects/x/locks'),
                new Response(423, [], '{"response":{"code":"RESOURCE_LOCKED","errors":[{"key":"resource.locked","message":"Failed to acquire a lock"}]}}'),
            );
            $api = $this->createMock(ApiWrapperInterface::class);
            $api->method('acquireLock')->willThrowException(new SmartlingApiException(
                'Guzzle:RequestException: ' . $guzzleException->getMessage(),
                0,
                $guzzleException,
            ));

            $widget = $this->buildWidget($api, downloadQueueCount: 3);

            $widget->prepare_items();

            $downloadRow = $widget->items[3];
            $this->assertStringContainsString('Running', $downloadRow['run_cron']);
            $this->assertStringNotContainsString('API error', $downloadRow['run_cron']);
        }

        public function testActionLinksHaveNonce(): void
        {
            $widget = $this->buildWidget($this->createMock(ApiWrapperInterface::class), downloadQueueCount: 3);

            $widget->prepare_items();

            foreach ([$widget->items[0], $widget->items[3]] as $row) {
                $this->assertStringContainsString('_wpnonce=', $row['run_cron']);
                $this->assertStringContainsString('_wpnonce=', $row['queue_purge']);
            }
        }

        public function testUploadRowDoesNotProbeDistributedLock(): void
        {
            $api = $this->createMock(ApiWrapperInterface::class);
            $api->expects($this->never())->method('acquireLock');

            $widget = $this->buildWidget($api, uploadQueueCount: 3);

            $widget->prepare_items();

            $uploadRow = $widget->items[0];
            $this->assertStringNotContainsString('Running', $uploadRow['run_cron']);
        }

        public function testUploadRowShowsLiveCounterSpanWithCurrentCount(): void
        {
            $api = $this->createMock(ApiWrapperInterface::class);

            $widget = $this->buildWidget($api, uploadQueueCount: 3);

            $widget->prepare_items();

            $uploadRow = $widget->items[0];
            $this->assertStringContainsString('<span id="smartling-upload-queue-count">3</span>', $uploadRow['run_cron']);
        }

        public function testUploadRowWrapsCellStateInStableContainer(): void
        {
            $api = $this->createMock(ApiWrapperInterface::class);

            $widget = $this->buildWidget($api, uploadQueueCount: 3);

            $widget->prepare_items();

            $uploadRow = $widget->items[0];
            $this->assertStringContainsString(
                '<span id="smartling-upload-cron-cell">',
                $uploadRow['run_cron'],
            );
        }
    }
}

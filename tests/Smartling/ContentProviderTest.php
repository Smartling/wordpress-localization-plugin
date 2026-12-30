<?php

namespace {
    if (!class_exists('WP_Post')) {
        #[AllowDynamicProperties]
        class WP_Post
        {
        }
    }
}

namespace Smartling\Tests\Smartling {

    use PHPUnit\Framework\TestCase;
    use Smartling\Base\SmartlingCore;
    use Smartling\ContentProvider;
    use Smartling\Exception\EntityNotFoundException;
    use Smartling\Helpers\ContentAccessChecker;
    use Smartling\Helpers\ContentHelper;
    use Smartling\Helpers\FileUriHelper;
    use Smartling\Helpers\WordpressFunctionProxyHelper;
    use Smartling\Models\Content;
    use Smartling\Processors\ContentEntitiesIOFactory;
    use Smartling\Submissions\SubmissionManager;

    class ContentProviderTest extends TestCase
    {
        private function post(int $id, string $type = 'page'): \WP_Post
        {
            $post = (new \ReflectionClass(\WP_Post::class))->newInstanceWithoutConstructor();
            foreach (['ID' => $id, 'post_type' => $type, 'post_title' => "Title $id", 'post_date_gmt' => '', 'post_modified_gmt' => ''] as $key => $value) {
                $post->$key = $value;
            }

            return $post;
        }

        private function getProvider(WordpressFunctionProxyHelper $wpProxy, array $forbiddenIds = []): ContentProvider
        {
            $wpProxy->method('get_taxonomies')->willReturn([]);
            $wpProxy->method('get_post_types')->willReturn([]);
            $wpProxy->method('get_current_blog_id')->willReturn(1);
            $wpProxy->method('post_type_exists')->willReturnCallback(static fn($type) => in_array($type, ['post', 'page'], true));
            $accessChecker = $this->createMock(ContentAccessChecker::class);
            $accessChecker->method('canAccess')->willReturnCallback(
                static fn(Content $content) => !in_array($content->getId(), $forbiddenIds, true)
            );

            return new ContentProvider(
                $accessChecker,
                $this->createMock(ContentHelper::class),
                $this->createMock(ContentEntitiesIOFactory::class),
                $this->createMock(FileUriHelper::class),
                $this->createMock(SmartlingCore::class),
                $this->createMock(SubmissionManager::class),
                $wpProxy,
            );
        }

        public function testGetAssetsFiltersByTypeAndAccess(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->once())->method('get_posts')
                ->with($this->callback(static fn(array $arguments) => $arguments['post_type'] === 'page'))
                ->willReturn([$this->post(1), $this->post(2), $this->post(3)]);

            $assets = $this->getProvider($wpProxy, [1])->getAssets('page', null);

            $this->assertSame(['page-2', 'page-3'], array_column($assets, 'assetUid'));
        }

        public function testGetAssetsFillsLimitPastInaccessiblePosts(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->exactly(3))->method('get_posts')->willReturnCallback(
                fn(array $arguments) => array_map(
                    fn(int $id) => $this->post($id),
                    array_slice(range(1, 200), $arguments['offset'], $arguments['numberposts']),
                )
            );

            $assets = $this->getProvider($wpProxy, range(1, 150))->getAssets('page', null, 2);

            $this->assertSame(['page-151', 'page-152'], array_column($assets, 'assetUid'));
        }

        public function testGetAssetsStopsWhenPostsRunOut(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->exactly(2))->method('get_posts')->willReturnCallback(
                fn(array $arguments) => array_slice([$this->post(1), $this->post(2), $this->post(3)], $arguments['offset'], $arguments['numberposts'])
            );

            $this->assertSame([], $this->getProvider($wpProxy, [1, 2, 3])->getAssets('page', null, 2));
        }

        public function testGetAssetsUsesOneQueryWhenEverythingIsAccessible(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->once())->method('get_posts')->willReturn([$this->post(1), $this->post(2)]);

            $this->assertCount(2, $this->getProvider($wpProxy)->getAssets('page', null, 2));
        }

        /**
         * @dataProvider callableNameProvider
         */
        public function testGetAssetsRejectsUnknownTypeWithoutCallingIt(string $assetType): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->never())->method('get_posts');
            $this->expectException(\InvalidArgumentException::class);
            $this->expectOutputString('');

            $this->getProvider($wpProxy)->getAssets($assetType, null);
        }

        public function callableNameProvider(): array
        {
            return [['phpinfo'], ['unknown']];
        }

        public function testGetAssetRejectsTypeMismatch(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->method('get_post')->willReturn($this->post(1));
            $this->expectException(EntityNotFoundException::class);

            $this->getProvider($wpProxy)->getAsset(new Content(1, 'category'));
        }

        public function testGetRelatedAssetsStopsAtDepth(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->expects($this->exactly(2))->method('get_posts')->willReturnCallback(
                fn(array $arguments) => [$this->post($arguments['post_parent'] + 1)]
            );

            $related = $this->getProvider($wpProxy)->getRelatedAssets(new Content(1, 'page'), 100, false, 2);

            $this->assertSame(['page-2', 'page-3'], array_column($related, 'assetUid'));
        }

        public function testGetRelatedAssetsRespectsLimitAndAccess(): void
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->method('get_posts')->willReturnCallback(function (array $arguments) {
                $parent = $arguments['post_parent'];

                return array_slice([$this->post($parent * 10 + 1), $this->post($parent * 10 + 2)], $arguments['offset'], $arguments['numberposts']);
            });

            $related = $this->getProvider($wpProxy, [11])->getRelatedAssets(new Content(1, 'page'), 2, false, 2);

            $this->assertSame(['page-12', 'page-121'], array_column($related, 'assetUid'));
        }
    }
}

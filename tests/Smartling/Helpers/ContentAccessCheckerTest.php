<?php

namespace {
    if (!class_exists('WP_Post')) {
        #[AllowDynamicProperties]
        class WP_Post
        {
        }
    }
    if (!class_exists('WP_Term')) {
        class WP_Term
        {
            public $name;
            public $taxonomy;
            public $term_id;

            public function __construct($object)
            {
                $this->name = $object->name;
                $this->taxonomy = $object->taxonomy;
                $this->term_id = $object->term_id;
            }
        }
    }
}

namespace Smartling\Tests\Smartling\Helpers {

    use PHPUnit\Framework\TestCase;
    use Smartling\Helpers\ContentAccessChecker;
    use Smartling\Helpers\SmartlingUserCapabilities;
    use Smartling\Helpers\WordpressFunctionProxyHelper;
    use Smartling\Models\Content;

    class ContentAccessCheckerTest extends TestCase
    {
        private function getChecker(array $allowed): ContentAccessChecker
        {
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->method('post_type_exists')->willReturnCallback(static fn($type) => $type === 'page');
            $wpProxy->method('taxonomy_exists')->willReturnCallback(static fn($type) => $type === 'category');
            $wpProxy->method('current_user_can')->willReturnCallback(static fn(...$args) => in_array($args, $allowed, true));

            return new ContentAccessChecker($wpProxy);
        }

        public function testApiRequiresSmartlingCapability(): void
        {
            $this->assertFalse($this->getChecker([['read'], ['edit_posts']])->canUseApi());
            $this->assertTrue($this->getChecker([[SmartlingUserCapabilities::SMARTLING_CAPABILITY_WIDGET_CAP]])->canUseApi());
        }

        public function testAccessIsCheckedPerItem(): void
        {
            $checker = $this->getChecker([['edit_post', 1], ['edit_term', 2]]);

            $this->assertTrue($checker->canAccess(new Content(1, 'page')));
            $this->assertFalse($checker->canAccess(new Content(2, 'page')));
            $this->assertTrue($checker->canAccess(new Content(2, 'category')));
            $this->assertFalse($checker->canAccess(new Content(1, 'category')));
            $this->assertFalse($checker->canAccess(new Content(1, 'unknown')));
        }

        public function testExistsRequiresMatchingType(): void
        {
            $post = (new \ReflectionClass(\WP_Post::class))->newInstanceWithoutConstructor();
            $post->post_type = 'page';
            $term = (new \ReflectionClass(\WP_Term::class))->newInstanceWithoutConstructor();
            $wpProxy = $this->createMock(WordpressFunctionProxyHelper::class);
            $wpProxy->method('post_type_exists')->willReturnCallback(static fn($type) => in_array($type, ['page', 'post'], true));
            $wpProxy->method('taxonomy_exists')->willReturnCallback(static fn($type) => $type === 'category');
            $wpProxy->method('get_post')->willReturnCallback(static fn($id) => $id === 1 ? $post : null);
            $wpProxy->method('get_term')->willReturnCallback(static fn($id) => $id === 2 ? $term : null);
            $checker = new ContentAccessChecker($wpProxy);

            $this->assertTrue($checker->exists(new Content(1, 'page')));
            $this->assertFalse($checker->exists(new Content(1, 'post')));
            $this->assertFalse($checker->exists(new Content(3, 'page')));
            $this->assertTrue($checker->exists(new Content(2, 'category')));
            $this->assertFalse($checker->exists(new Content(3, 'category')));
            $this->assertFalse($checker->exists(new Content(1, 'unknown')));
        }
    }
}

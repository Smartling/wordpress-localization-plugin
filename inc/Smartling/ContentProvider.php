<?php

namespace Smartling;

use Smartling\Base\SmartlingCore;
use Smartling\DbAl\WordpressContentEntities\EntityWithMetadata;
use Smartling\DbAl\WordpressContentEntities\PostEntityStd;
use Smartling\DbAl\WordpressContentEntities\TaxonomyEntityStd;
use Smartling\Exception\EntityNotFoundException;
use Smartling\Helpers\ContentAccessChecker;
use Smartling\Helpers\ContentHelper;
use Smartling\Helpers\FileUriHelper;
use Smartling\Helpers\WordpressFunctionProxyHelper;
use Smartling\Models\Content;
use Smartling\Processors\ContentEntitiesIOFactory;
use Smartling\Submissions\SubmissionEntity;
use Smartling\Submissions\SubmissionManager;
use Smartling\Submissions\SubmissionSimple;

class ContentProvider {
    private const ACCESSIBLE_POSTS_BATCH_SIZE = 100;

    private bool $knownTypesAdded = false;

    public function __construct(
        private ContentAccessChecker $contentAccessChecker,
        private ContentHelper $contentHelper,
        private ContentEntitiesIOFactory $contentEntitiesIOFactory,
        private FileUriHelper $fileUriHelper,
        private SmartlingCore $core,
        private SubmissionManager $submissionManager,
        private WordpressFunctionProxyHelper $wordpressProxy,
    ) {
    }

    public function getAsset(Content $content): array
    {
        $post = $this->wordpressProxy->get_post($content->getId());
        if (!$post instanceof \WP_Post || $post->post_type !== $content->getType()) {
            throw new EntityNotFoundException("Asset {$content->getType()}-{$content->getId()} not found");
        }

        return $this->mapAssetDetails($post);
    }

    public function getAssets(
        ?string $assetType,
        ?string $searchTerm,
        int $limit = 30,
        string $sortBy = 'DESC',
        string $orderBy = 'ID',
    ): array {
        $this->addHandlersForRegisteredTypes();
        $arguments = [
            'orderby' => $orderBy,
            'order' => $sortBy,
        ];

        if ($assetType !== null) {
            if (!$this->wordpressProxy->post_type_exists($assetType)) {
                throw new \InvalidArgumentException('Unknown assetType');
            }
            $arguments['post_type'] = $assetType;
        }
        if ($searchTerm !== null) {
            $arguments['s'] = $searchTerm;
        }

        return array_map(function (\WP_Post $post) {
            return $this->mapAssetDetails($post);
        }, $this->getAccessiblePosts($arguments, $limit));
    }

    public function getContent(Content $assetUid): string
    {
        $this->addHandlersForRegisteredTypes();
        return $this->core->getXMLFiltered($this->submissionManager->findOne([
            SubmissionEntity::FIELD_CONTENT_TYPE => $assetUid->getType(),
            SubmissionEntity::FIELD_SOURCE_BLOG_ID => $this->wordpressProxy->get_current_blog_id(),
            SubmissionEntity::FIELD_SOURCE_ID => $assetUid->getId(),
        ]));
    }

    public function getRawContent(Content $assetUid): array
    {
        $this->addHandlersForRegisteredTypes();
        $entity = $this->contentHelper->getWrapper($assetUid->getType())->get($assetUid->getId());
        $result = [
            'entity' => $entity->toArray(),
        ];
        if ($entity instanceof EntityWithMetadata) {
            $result['meta'] = $entity->getMetadata();
        }

        return $result;
    }

    public function getRelatedAssets(
        Content $assetUid,
        int $limit = 10,
        bool $essential = false,
        int $childDepth = 0,
        int $relatedDepth = 0,
    ): array {
        if ($childDepth < 1 || $limit < 1 || !$this->wordpressProxy->post_type_exists($assetUid->getType())) {
            return [];
        }

        $posts = $this->getAccessiblePosts([
            'orderby' => 'date',
            'post_parent' => $assetUid->getId(),
            'post_type' => $assetUid->getType(),
        ], $limit);
        $children = array_map(static function (\WP_Post $post) {
            return [
                'assetUid' => $post->post_type . '-' . $post->ID,
                'title' => $post->post_title,
                'contentType' => null,
                'isLocalizable' => true,
                'hasChildren' => false,
                'isFolder' => false,
            ];
        }, $posts);
        foreach ($posts as $post) {
            $remaining = $limit - count($children);
            if ($remaining < 1) {
                break;
            }
            $children = array_merge($children, $this->getRelatedAssets(
                new Content($post->ID, $post->post_type),
                $remaining,
                $essential,
                $childDepth - 1,
                $relatedDepth,
            ));
        }

        return $children;
    }

    /**
     * Keeps querying until the limit is filled, so that posts the user can't access don't shorten the list.
     *
     * @return \WP_Post[]
     */
    private function getAccessiblePosts(array $arguments, int $limit): array
    {
        // Posts with equal sort values could otherwise repeat or go missing between batches
        if ($arguments['orderby'] !== 'relevance') {
            $arguments['orderby'] .= ' ID';
        }
        $result = [];
        $offset = 0;
        $batchSize = $limit;
        do {
            $posts = $this->wordpressProxy->get_posts(array_merge($arguments, [
                'numberposts' => $batchSize,
                'offset' => $offset,
            ]));
            foreach ($posts as $post) {
                if ($this->contentAccessChecker->canAccess(new Content($post->ID, $post->post_type))) {
                    $result[$post->ID] = $post;
                    if (count($result) === $limit) {
                        break 2;
                    }
                }
            }
            $hasMore = $limit > 0 && count($posts) === $batchSize;
            $offset += $batchSize;
            $batchSize = max($limit, self::ACCESSIBLE_POSTS_BATCH_SIZE);
        } while ($hasMore);

        return array_values($result);
    }

    public function mapAssetDetails(\WP_Post $post): array
    {
        return [
            'assetUid' => $post->post_type . '-' . $post->ID,
            'title' => $post->post_title,
            'isLocalizable' => true,
            'icon' => 'PAGE',
            'identity' => $post->ID,
            'externalLink' => $this->wordpressProxy->get_permalink($post),
            'fileUri' => $this->fileUriHelper->generateFileUri(new SubmissionSimple(
                $post->post_type,
                $this->wordpressProxy->get_current_blog_id(),
                $post->ID,
                $post->post_title,
            )),
            'sourceLocaleId' => '', // TODO discuss
            'contentType' => null, // TODO discuss
            'created' => $post->post_date_gmt,
            'updated' => $post->post_modified_gmt,
        ];
    }

    private function addHandlersForRegisteredTypes(): void
    {
        if ($this->knownTypesAdded) {
            return;
        }
        foreach ($this->wordpressProxy->get_taxonomies() as $taxonomy) {
            $this->contentEntitiesIOFactory->registerHandler($taxonomy, new TaxonomyEntityStd($taxonomy));
        }
        foreach ($this->wordpressProxy->get_post_types() as $postType) {
            $this->contentEntitiesIOFactory->registerHandler($postType, new PostEntityStd($postType));
        }
        $this->knownTypesAdded = true;
    }
}

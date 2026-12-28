<?php

namespace Smartling\Helpers;

use Smartling\Models\Content;

/**
 * Decides whether the current user may read content through the REST API. Raw content includes passwords and all
 * metadata, so edit access is required.
 */
class ContentAccessChecker
{
    public function __construct(private WordpressFunctionProxyHelper $wpProxy)
    {
    }

    public function canUseApi(): bool
    {
        return $this->wpProxy->current_user_can(SmartlingUserCapabilities::SMARTLING_CAPABILITY_WIDGET_CAP);
    }

    public function canAccess(Content $content): bool
    {
        if ($this->wpProxy->post_type_exists($content->getType())) {
            return $this->wpProxy->current_user_can('edit_post', $content->getId());
        }
        if ($this->wpProxy->taxonomy_exists($content->getType())) {
            return $this->wpProxy->current_user_can('edit_term', $content->getId());
        }

        return false;
    }
}

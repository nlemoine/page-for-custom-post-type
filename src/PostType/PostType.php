<?php

declare(strict_types=1);

namespace n5s\PageForCustomPostType\PostType;

use n5s\PageForCustomPostType\Core\Api;
use n5s\PageForCustomPostType\Core\RewriteManager;
use WP_Post_Type;

/**
 * Modifies post type registration arguments for PFCPT.
 */
final class PostType
{
    /**
     * Store original post type args before modification.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $originalArgs = [];

    public function __construct(
        private readonly Api $api,
        private readonly RewriteManager $rewriteManager
    ) {
    }

    /**
     * Modify post type args before registration.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function updatePostTypeArgs(array $args, string $postType): array
    {
        // Don't modify built-in or non-public post types
        if ($this->shouldSkipPostType($args)) {
            return $args;
        }

        // Store original args only once (first call) for later reference (e.g., in admin dropdown)
        if (!isset($this->originalArgs[$postType])) {
            $this->originalArgs[$postType] = $args;
        }

        // Check if this post type has a page assigned (without language filters)
        $pageId = $this->api->getPageIdFromPostType($postType, false);

        if (!$pageId) {
            return $args;
        }

        // Only modify rewrite slug if the option is enabled
        if ($this->api->shouldUsePageSlug($postType)) {
            // Get the page slug (cached)
            $pageSlug = $this->rewriteManager->getCachedPageSlug($postType);

            if (\is_string($pageSlug)) {
                // Set page slug as rewrite slug
                $rewrite = $args['rewrite'] ?? [];
                if (!\is_array($rewrite)) {
                    $rewrite = [];
                }
                $rewrite['slug'] = $pageSlug;
                $args['rewrite'] = $rewrite;
            }
        }

        // Disable native archive (we use the page instead)
        $args['has_archive'] = false;

        return $args;
    }

    /**
     * Keep the post type rules off the archive pagination.
     *
     * For every post type that has a page, whether or not it is rebased on
     * the page slug. The post type rules and the page share a base as soon as
     * the post type is registered with the page path as its slug, or with a
     * permastruct starting with it, and /{page}/page/2/ is then matched as a
     * single. Without a shared base all the exclusion costs is the second
     * page of a post named after the pagination base.
     */
    public function excludePaginationBase(string $postType, WP_Post_Type $postTypeObject): void
    {
        if (!$this->api->shouldConsiderPostType($postTypeObject)) {
            return;
        }

        if (!$this->api->getPageIdFromPostType($postType, false)) {
            return;
        }

        $this->rewriteManager->addRewriteTags($postTypeObject);

        // Before the multilingual plugins duplicate the rules per language,
        // so that both copies come out of a regex that works.
        add_filter(
            "{$postType}_rewrite_rules",
            [$this->rewriteManager, 'restorePaginationExclusion'],
            5
        );
    }

    /**
     * Restore the feed rules that turning the native archive off takes away.
     *
     * The plugin forces has_archive off because the page is the archive, and
     * WP_Post_Type::set_props() derives rewrite['feeds'] from it. Serving the
     * archive from a page is no reason for the post type to lose the feed of
     * each of its posts, so they are put back unless the post type was
     * registered with feeds explicitly turned off.
     */
    public function restoreFeedRules(string $postType, WP_Post_Type $postTypeObject): void
    {
        if (!$this->api->shouldConsiderPostType($postTypeObject)) {
            return;
        }

        if (!$this->api->getPageIdFromPostType($postType, false)) {
            return;
        }

        if (!$this->wantsFeeds($postType)) {
            return;
        }

        $this->rewriteManager->restoreFeedRules($postType);
    }

    /**
     * Whether feeds were asked for, before the plugin touched the args.
     */
    private function wantsFeeds(string $postType): bool
    {
        $originalArgs = $this->getOriginalArgs($postType);
        $rewrite = $originalArgs['rewrite'] ?? null;

        if (!\is_array($rewrite) || !isset($rewrite['feeds'])) {
            return true;
        }

        return (bool) $rewrite['feeds'];
    }

    /**
     * Get original args for a post type.
     *
     * @return array<string, mixed>|null
     */
    public function getOriginalArgs(string $postType): ?array
    {
        return $this->originalArgs[$postType] ?? null;
    }

    /**
     * Check if post type should be skipped.
     *
     * @param array<string, mixed> $args
     */
    private function shouldSkipPostType(array $args): bool
    {
        // Skip built-in post types
        if (!empty($args['_builtin'])) {
            return true;
        }

        // Skip non-public post types
        if (isset($args['public']) && !$args['public']) {
            return true;
        }

        // Skip non-publicly-queryable post types
        if (isset($args['publicly_queryable']) && !$args['publicly_queryable']) {
            return true;
        }

        return false;
    }
}

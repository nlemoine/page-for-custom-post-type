<?php

declare(strict_types=1);

namespace n5s\PageForCustomPostType\Tests\Integration;

use n5s\PageForCustomPostType\Core\Api;
use n5s\PageForCustomPostType\Tests\Fixtures\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Integration tests for the archive pagination.
 *
 * The plugin disables has_archive and serves the archive from the page, so
 * core generates no pagination rule for that base. Wherever the post type
 * rules and the page share a base, /{page}/page/2/ collides with the single
 * rule. A lookahead on the post type's rewrite tag keeps the single rules off
 * that URL, and the child page fallback covers the permastructs where the tag
 * cannot.
 *
 * The base is shared when the post type is rebased on the page slug, when it
 * is registered with the page path as its own slug, and when its permastruct
 * starts with it. These tests exercise the resulting URLs in each case:
 * archive pagination, singles, single pagination and attachments, across
 * permastructs, hierarchies, with_front and index permalinks.
 */
class ArchivePaginationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createFixtures();
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $args
     */
    private function reRegisterPostType(string $postType, array $args = []): void
    {
        $postTypeObject = get_post_type_object($postType);

        if ($postTypeObject !== null) {
            $args = array_merge(get_object_vars($postTypeObject), $args);
            unregister_post_type($postType);
        }

        register_post_type($postType, $args);
    }

    /**
     * Enable "use page slug" on the book post type and rebuild the rules.
     *
     * @param array<string, mixed> $args Extra register_post_type() args
     */
    private function enableUseSlug(array $args = []): void
    {
        update_option('page_for_' . self::BOOK_POST_TYPE . '_use_slug', true);

        $this->reRegisterPostType(self::BOOK_POST_TYPE, $args);
        flush_rewrite_rules();
    }

    /**
     * Register the book post type on the page path, with the option off.
     *
     * @param array<string, mixed> $args Extra register_post_type() args
     */
    private function ownThePagePath(array $args = []): void
    {
        update_option('page_for_' . self::BOOK_POST_TYPE . '_use_slug', false);

        $this->dropGeneratedRules();
        $this->reRegisterPostType(self::BOOK_POST_TYPE, array_merge([
            'rewrite' => ['slug' => 'home-for-books'],
        ], $args));
        flush_rewrite_rules();
    }

    /**
     * Register the book post type again with the option off, the way the
     * next request would. The fixture registers it before its page is
     * assigned, which leaves it without anything the plugin does at
     * registration.
     */
    private function registerWithoutPageSlug(): void
    {
        update_option('page_for_' . self::BOOK_POST_TYPE . '_use_slug', false);

        $this->dropGeneratedRules();
        $this->reRegisterPostType(self::BOOK_POST_TYPE);
        flush_rewrite_rules();
    }

    private function createAttachment(int $parentId, string $name = 'an-image'): int
    {
        return (int) static::factory()->post->create([
            'post_type' => 'attachment',
            'post_parent' => $parentId,
            'post_name' => $name,
            'post_status' => 'inherit',
            'post_mime_type' => 'image/jpeg',
        ]);
    }

    private function assertMatchedRule(string $expected): void
    {
        global $wp;

        $this->assertSame($expected, $wp->matched_rule);
    }

    private function assertIsBookArchivePageTwo(): void
    {
        global $wp_query;

        $this->assertFalse($wp_query->is_404, 'Expected the archive, got a 404');
        $this->assertTrue($wp_query->is_home);
        $this->assertTrue(is_paged());
        $this->assertSame($this->homeForBookId, $wp_query->queried_object_id);
        $this->assertSame(self::BOOK_POST_TYPE, $wp_query->{Api::QUERY_VAR_IS_PFCPT});
        $this->assertNotEmpty($wp_query->posts);
        $this->assertSame(
            [self::BOOK_POST_TYPE],
            array_values(array_unique(array_column($wp_query->posts, 'post_type')))
        );
    }

    // -----------------------------------------------------------------
    // Standard permastruct, use page slug enabled
    // -----------------------------------------------------------------

    public function testArchivePaginationWithPageSlug(): void
    {
        $this->enableUseSlug();

        $this->get(home_url('/home-for-books/page/2/'));

        // The post type rules step aside, core's page rule resolves it.
        $this->assertMatchedRule('(.?.+?)/page/?([0-9]{1,})/?$');
        $this->assertIsBookArchivePageTwo();
    }

    public function testSingleWithPageSlug(): void
    {
        $this->enableUseSlug();

        $this->get(get_permalink($this->bookIds[0]));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
    }

    public function testSingleNextPagePaginationWithPageSlug(): void
    {
        $this->enableUseSlug();

        wp_update_post([
            'ID' => $this->bookIds[0],
            'post_content' => 'first<!--nextpage-->second',
        ]);

        $this->get(get_permalink($this->bookIds[0]) . '2/');

        global $wp_query;

        $this->assertFalse($wp_query->is_404);
        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
        $this->assertSame(2, (int) get_query_var('page'));
    }

    public function testAttachmentUnderSingleWithPageSlug(): void
    {
        $this->enableUseSlug();

        $attachmentId = $this->createAttachment($this->bookIds[0]);

        $permalink = get_attachment_link($attachmentId);
        $this->assertStringContainsString('/home-for-books/', $permalink);

        $this->get($permalink);

        $this->assertMatchedRule('home-for-books/(?!page/[0-9]+/?$)[^/]+/([^/]+)/?$');
        $this->assertTrue(is_attachment());
        $this->assertSame($attachmentId, get_queried_object_id());
    }

    public function testAttachmentUnderSingleWithExplicitSegmentWithPageSlug(): void
    {
        $this->enableUseSlug();

        $attachmentId = $this->createAttachment($this->bookIds[0]);

        $this->get(home_url(\sprintf(
            '/home-for-books/%s/attachment/an-image/',
            get_post_field('post_name', $this->bookIds[0])
        )));

        $this->assertMatchedRule('home-for-books/(?!page/[0-9]+/?$)[^/]+/attachment/([^/]+)/?$');
        $this->assertTrue(is_attachment());
        $this->assertSame($attachmentId, get_queried_object_id());
    }

    public function testAttachmentUnderHierarchicalSingleWithPageSlug(): void
    {
        $this->enableUseSlug(['hierarchical' => true]);

        $parentId = (int) static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => 'trilogy',
        ]);
        $attachmentId = $this->createAttachment($parentId, 'cover');

        $this->get(get_attachment_link($attachmentId));

        $this->assertMatchedRule('home-for-books/(?!page/[0-9]+/?$)(.+?)(?:/([0-9]+))?/?$');
        $this->assertTrue(is_attachment());
        $this->assertSame($attachmentId, get_queried_object_id());
    }

    public function testBookNamedLikeThePaginationBaseDoesNotStealTheArchive(): void
    {
        $this->enableUseSlug();

        static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => 'page',
        ]);

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    // -----------------------------------------------------------------
    // Post names around the pagination base
    //
    // Only /{page}/page/{number}/ belongs to the archive. A post whose name
    // starts with the base, or is the base, keeps its own URL.
    // -----------------------------------------------------------------

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesAroundThePaginationBaseProvider(): iterable
    {
        yield 'starts with the base' => ['pagemaster'];
        yield 'the base itself' => ['page'];
        yield 'the base and a number' => ['page2'];
        yield 'the base, a dash and a number' => ['page-2'];
    }

    #[DataProvider('namesAroundThePaginationBaseProvider')]
    public function testPostNamedAroundThePaginationBaseIsReachable(string $name): void
    {
        $this->enableUseSlug();

        $bookId = (int) static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => $name,
        ]);
        $this->assertSame($name, get_post_field('post_name', $bookId));

        $this->get(home_url("/home-for-books/{$name}/"));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($bookId, get_queried_object_id());
    }

    public function testPostNamedAroundThePaginationBaseIsReachableWithoutPageSlug(): void
    {
        // The tag carries the lookahead on the post type's own slug too.
        $this->registerWithoutPageSlug();

        $bookId = (int) static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => 'pagemaster',
        ]);

        $this->get(home_url('/books/pagemaster/'));

        $this->assertMatchedRule('books/(?!page/[0-9]+/?$)([^/]+)(?:/([0-9]+))?/?$');
        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($bookId, get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Use page slug disabled, the post type keeps a slug of its own
    // -----------------------------------------------------------------

    public function testArchivePaginationWithoutPageSlug(): void
    {
        $this->registerWithoutPageSlug();

        $this->get(home_url('/home-for-books/page/2/'));

        // The post type rules sit on another base: core's generic page rule
        // resolves it.
        $this->assertMatchedRule('(.?.+?)/page/?([0-9]{1,})/?$');
        $this->assertIsBookArchivePageTwo();
    }

    public function testAttachmentUnderSingleWithoutPageSlug(): void
    {
        $this->registerWithoutPageSlug();

        $attachmentId = $this->createAttachment($this->bookIds[0]);

        $permalink = get_attachment_link($attachmentId);
        $this->assertStringContainsString('/books/', $permalink);

        $this->get($permalink);

        // The tag carries the lookahead whatever the option says, so the
        // attachment rules are repaired here too.
        $this->assertMatchedRule('books/(?!page/[0-9]+/?$)[^/]+/([^/]+)/?$');
        $this->assertTrue(is_attachment());
        $this->assertSame($attachmentId, get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Use page slug disabled, the post type is registered on the page path
    //
    // The option is one way to make the post type and the page share a base.
    // Registering the post type with the page path as its slug is another,
    // and the archive collides with the single rule just the same.
    // -----------------------------------------------------------------

    public function testArchivePaginationWhenThePostTypeOwnsThePagePath(): void
    {
        $this->ownThePagePath();

        $this->assertStringStartsWith(
            home_url('/home-for-books/'),
            (string) get_permalink($this->bookIds[0])
        );

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertMatchedRule('(.?.+?)/page/?([0-9]{1,})/?$');
        $this->assertIsBookArchivePageTwo();
    }

    public function testArchivePaginationWhenAHierarchicalPostTypeOwnsThePagePath(): void
    {
        $this->ownThePagePath(['hierarchical' => true]);

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertMatchedRule('(.?.+?)/page/?([0-9]{1,})/?$');
        $this->assertIsBookArchivePageTwo();
    }

    public function testSingleWhenThePostTypeOwnsThePagePath(): void
    {
        $this->ownThePagePath();

        $this->get(get_permalink($this->bookIds[0]));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
    }

    public function testAttachmentUnderSingleWhenThePostTypeOwnsThePagePath(): void
    {
        $this->ownThePagePath();

        $attachmentId = $this->createAttachment($this->bookIds[0]);

        $this->get(get_attachment_link($attachmentId));

        $this->assertMatchedRule('home-for-books/(?!page/[0-9]+/?$)[^/]+/([^/]+)/?$');
        $this->assertTrue(is_attachment());
        $this->assertSame($attachmentId, get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Hierarchical post type
    // -----------------------------------------------------------------

    public function testArchivePaginationWithHierarchicalPostType(): void
    {
        $this->enableUseSlug(['hierarchical' => true]);

        $this->assertTrue(is_post_type_hierarchical(self::BOOK_POST_TYPE));

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testNestedSingleWithHierarchicalPostType(): void
    {
        $this->enableUseSlug(['hierarchical' => true]);

        $parentId = (int) static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => 'trilogy',
        ]);
        $childId = (int) static::factory()->post->create([
            'post_type' => self::BOOK_POST_TYPE,
            'post_name' => 'volume-one',
            'post_parent' => $parentId,
        ]);

        $permalink = get_permalink($childId);
        $this->assertSame(home_url('/home-for-books/trilogy/volume-one/'), $permalink);

        $this->get($permalink);

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($childId, get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Custom permastruct (extended-cpts style)
    // -----------------------------------------------------------------

    private function registerWithPermastruct(string $struct, bool $useSlug): void
    {
        update_option('page_for_' . self::BOOK_POST_TYPE . '_use_slug', $useSlug);

        $this->dropGeneratedRules();
        $this->reRegisterPostType(self::BOOK_POST_TYPE);

        // extended-cpts registers its own permastruct after the post type.
        add_permastruct(self::BOOK_POST_TYPE, $struct, ['with_front' => false]);

        flush_rewrite_rules();
    }

    /**
     * Permastructs starting with the page path.
     *
     * Where the tag right after the page path is the post type's own, the
     * lookahead keeps the single rules off the pagination. Where it is another
     * one, greedy enough to match the pagination base, the lookahead cannot
     * reach it and the child page fallback resolves the URL instead. The
     * option plays no part either way: such a permastruct does not use the
     * post type slug the option sets.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function permastructProvider(): iterable
    {
        $book = '%' . self::BOOK_POST_TYPE . '%';
        $structs = [
            'a custom taxonomy' => 'home-for-books/%' . self::GENRE_TAXONOMY . '%/' . $book,
            'the category' => 'home-for-books/%category%/' . $book,
            'the author' => 'home-for-books/%author%/' . $book,
            'the post type tag first' => 'home-for-books/' . $book,
        ];

        foreach ($structs as $label => $struct) {
            yield "{$label}, use page slug on" => [$struct, true];
            yield "{$label}, use page slug off" => [$struct, false];
        }
    }

    #[DataProvider('permastructProvider')]
    public function testArchivePaginationWithCustomPermastruct(string $struct, bool $useSlug): void
    {
        $this->registerWithPermastruct($struct, $useSlug);

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testSingleWithCustomPermastruct(): void
    {
        $this->registerWithPermastruct(
            'home-for-books/%' . self::GENRE_TAXONOMY . '%/%' . self::BOOK_POST_TYPE . '%',
            true
        );

        $this->get(home_url('/home-for-books/fantasy/' . get_post_field('post_name', $this->bookIds[0]) . '/'));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // with_front
    // -----------------------------------------------------------------

    public function testArchivePaginationWithFrontDisabled(): void
    {
        $this->set_permalink_structure('/blog/%postname%/');
        $this->enableUseSlug(['rewrite' => ['slug' => 'books', 'with_front' => false]]);

        // The page is not behind the front, and neither are the singles.
        $this->assertSame(home_url('/home-for-books/'), get_permalink($this->homeForBookId));
        $this->assertStringStartsWith(home_url('/home-for-books/'), get_permalink($this->bookIds[0]));

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testArchivePaginationWithFrontEnabled(): void
    {
        $this->set_permalink_structure('/blog/%postname%/');
        $this->enableUseSlug(['rewrite' => ['slug' => 'books', 'with_front' => true]]);

        // Singles sit behind the front, the page does not: no collision, but
        // the archive must still paginate.
        $this->assertSame(home_url('/home-for-books/'), get_permalink($this->homeForBookId));
        $this->assertStringStartsWith(home_url('/blog/home-for-books/'), get_permalink($this->bookIds[0]));

        $this->get(home_url('/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testSingleWithFrontEnabled(): void
    {
        $this->set_permalink_structure('/blog/%postname%/');
        $this->enableUseSlug(['rewrite' => ['slug' => 'books', 'with_front' => true]]);

        $this->get(get_permalink($this->bookIds[0]));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Index permalinks
    // -----------------------------------------------------------------

    public function testArchivePaginationWithIndexPermalinks(): void
    {
        $this->set_permalink_structure('/index.php/%postname%/');
        $this->enableUseSlug();

        $this->assertSame(home_url('/index.php/home-for-books/'), get_permalink($this->homeForBookId));

        $this->get(home_url('/index.php/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testSingleWithIndexPermalinks(): void
    {
        $this->set_permalink_structure('/index.php/%postname%/');
        $this->enableUseSlug();

        $this->get(get_permalink($this->bookIds[0]));

        $this->assertTrue(is_singular(self::BOOK_POST_TYPE));
        $this->assertSame($this->bookIds[0], get_queried_object_id());
    }

    // -----------------------------------------------------------------
    // Nested page and localized pagination base
    // -----------------------------------------------------------------

    public function testArchivePaginationWithNestedPage(): void
    {
        $parentId = (int) static::factory()->post->create([
            'post_type' => 'page',
            'post_name' => 'library',
            'post_status' => 'publish',
        ]);
        wp_update_post([
            'ID' => $this->homeForBookId,
            'post_parent' => $parentId,
        ]);

        $this->enableUseSlug();

        $this->assertSame(home_url('/library/home-for-books/'), get_permalink($this->homeForBookId));
        $this->assertStringStartsWith(home_url('/library/home-for-books/'), get_permalink($this->bookIds[0]));

        $this->get(home_url('/library/home-for-books/page/2/'));

        $this->assertIsBookArchivePageTwo();
    }

    public function testArchivePaginationWithLocalizedPaginationBase(): void
    {
        global $wp_rewrite;

        $wp_rewrite->pagination_base = 'pagina';

        $this->enableUseSlug();

        $this->get(home_url('/home-for-books/pagina/2/'));

        $this->assertMatchedRule('(.?.+?)/pagina/?([0-9]{1,})/?$');
        $this->assertIsBookArchivePageTwo();
    }

    // -----------------------------------------------------------------
    // Other post types are not affected
    // -----------------------------------------------------------------

    public function testOtherPostTypeArchivePaginationIsUnaffected(): void
    {
        $this->enableUseSlug();

        $this->bikeIds = array_merge(
            $this->bikeIds,
            static::factory()->post->create_many(20, ['post_type' => self::BIKE_POST_TYPE])
        );

        $this->get($this->getBikeHomeUrl() . 'page/2/');

        global $wp_query;

        $this->assertFalse($wp_query->is_404);
        $this->assertTrue(is_paged());
        $this->assertSame($this->homeForBikeId, $wp_query->queried_object_id);
        $this->assertSame(self::BIKE_POST_TYPE, $wp_query->{Api::QUERY_VAR_IS_PFCPT});
    }
}

# Page for Custom Post Type

[![QA](https://img.shields.io/github/actions/workflow/status/nlemoine/page-for-custom-post-type/qa.yml?branch=main&label=qa)](https://github.com/nlemoine/page-for-custom-post-type/actions/workflows/qa.yml)
[![Coverage](https://img.shields.io/codecov/c/github/nlemoine/page-for-custom-post-type)](https://codecov.io/gh/nlemoine/page-for-custom-post-type)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%208-brightgreen)](https://phpstan.org/)
[![Packagist Downloads](https://img.shields.io/packagist/dt/n5s/page-for-custom-post-type)](https://packagist.org/packages/n5s/page-for-custom-post-type)

Assign any WordPress page as the archive page for a custom post type — just like the native "page for posts" setting.

## The problem

WordPress custom post type archives are dynamically generated and can't be edited as regular pages. This creates recurring issues:

- **No editable content**: clients can't add a title, excerpt, cover image, or custom fields to archive pages.
- **No SEO control**: archive pages lack the metadata management that pages offer through SEO plugins.
- **No page builder support**: archive templates can't leverage the page editor or custom fields.

Several plugins have attempted to solve this:

- [post-type-archive-pages](https://github.com/highrisedigital/post-type-archive-pages)
- [wp-post-type-archive-pages](https://github.com/DarrenTheDev/wp-post-type-archive-pages)
- [page-for-post-type (humanmade)](https://github.com/humanmade/page-for-post-type)
- [page-for-post-type (statenweb)](https://github.com/statenweb/page-for-post-type)

While these provided inspiration, none fully replicate WordPress's native behavior.

## Approach

This plugin mimics how WordPress handles the **posts page** (`show_on_front=page`, `page_for_posts={id}`). On a posts page request, `$wp_query` contains both:

- `$wp_query->queried_object` — the page itself (`WP_Post`)
- `$wp_query->posts` — the post type's posts (`WP_Post[]`)

This plugin replicates this exact behavior for custom post types, with no extra queries or new functions needed to get your page object.

## Setup

Once activated, your public custom post types appear in **Settings > Reading**.

![Settings > Reading](https://github.com/nlemoine/page-for-custom-post-type/assets/2526939/c725b560-ef7c-468e-9607-ef1617154c1c)

Select any published page to serve as the archive page for each custom post type.

### Use page slug as rewrite slug

An optional checkbox lets you use the assigned page's slug as the post type's rewrite slug. This means your archive URL and single post URLs will share the same base path (e.g., `/products/` for the archive and `/products/my-product/` for a single post).

> **Warning**: Enabling this option changes all single post URLs for the post type. Consider the SEO implications before toggling it on an existing site.

### Slug-change protection

Once "Use page slug as rewrite slug" is on, changing the page slug breaks every published URL for that custom post type. The plugin guards both editing surfaces:

- **Block editor**: a warning notice and confirmation checkbox appear in the document sidebar; the Update button stays disabled until the checkbox is ticked.
- **Quick Edit** on the Pages list: a confirmation dialog blocks the save until acknowledged.

Both only fire when the slug actually differs from the saved value, on pages assigned to a CPT with "use page slug" enabled.

### Child pages of the archive page

When single posts live under the archive page's path, single posts and the archive page's children share the same base, and WordPress resolves that base to the post type first: `/products/spring-sale/` is looked up as a product, and 404s if there is none, even when a `spring-sale` page exists under the archive page. The plugin serves the page when no post matches, at any depth, so nesting pages under the archive page works.

This applies however the base ends up shared: "use page slug" is on, the post type is registered with a rewrite slug equal to the page's path, or it uses a custom permastruct starting with it.

A post still wins over a page with the same slug, which is WordPress's own order. To turn the fallback off and let those URLs 404:

```php
add_filter('pfcpt/fallback_to_sub_page', '__return_false');
```

## Key differences with native CPT archives

|                    | CPT archive                                                | Page for CPT                                                                                      |
| ------------------ | ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| Conditionals       | `is_post_type_archive` = `true`<br>`is_archive` = `true`  | `is_home` = `true`<br>`is_{posttype}_page` = `true`<br>`is_page_for_custom_post_type` = `$posttype` |
| Queried object     | `WP_Post_Type`                                             | `WP_Post`                                                                                         |
| Template hierarchy | `archive-{posttype}.php`<br>`archive.php`<br>`index.php`  | `home-{posttype}.php`<br>`home.php`<br>`index.php`                                                |

## API

### Functions

```php
// Check if the current page is a "page for custom post type"
is_page_for_custom_post_type(?string $postType = null): bool

// Get the custom post type associated with a page ID
get_custom_post_type_for_page(int $pageId): ?string

// Get the page ID assigned to a custom post type
get_page_id_for_custom_post_type(?string $postType = null): ?int

// Get the URL for a custom post type's archive page
get_page_url_for_custom_post_type(?string $postType = null): ?string
```

All functions are available both in the `n5s\PageForCustomPostType` namespace and in the global namespace.

### Query properties

```php
// The post type slug, or false if not a PFCPT page
$wp_query->is_page_for_custom_post_type

// Boolean for a specific post type (e.g., is_product_page)
$wp_query->is_{posttype}_page
```

### Hooks

#### Filters

| Filter | Description |
| ------ | ----------- |
| `pfcpt/page_ids` | Modify the array of page ID / post type mappings |
| `pfcpt/post_type_from_id/page_id` | Filter page ID resolution for a post type |
| `pfcpt/dropdown_page_args` | Customize the page dropdown arguments in Settings |
| `pfcpt/fallback_to_sub_page` | Whether to serve a child page of the archive page when no post matches. Receives the post type and the requested path |

#### Actions

| Action | Description |
| ------ | ----------- |
| `pfcpt/template_redirect` | Fires on `template_redirect` when on a PFCPT page |
| `pfcpt/flush_rewrite_rules` | Fires before rewrite rules are flushed |

## Integrations

### Polylang

Full multilingual support:

- Each language can have its own assigned page
- Archive URLs are automatically translated
- Page slugs are translated when using the "use page slug" option
- Settings dropdown only shows pages in the default language

Requires Polylang 3.4+.

### Yoast SEO (WordPress SEO)

- Full SEO metadata support on archive pages
- Correct breadcrumb trails (archive page appears in single post and taxonomy breadcrumbs)
- Proper `CollectionPage` schema markup
- Pages are indexed as pages, not archives

Requires Yoast SEO 26+.

### WPML

Multilingual support via WPML's String Translation:

- Each language can have its own assigned page
- Archive URLs follow WPML's URL structure
- Page slugs are translatable when using the "use page slug" option

Requires WPML 4.5+.

### The SEO Framework

- SEO metadata support
- Correct breadcrumb trails
- Proper query type detection (page, not archive)

Requires The SEO Framework 5.1+.

### Advanced Custom Fields

Extends the built-in **Page Type** location rule with one value per bound post type, so field groups can target PFCPT pages. Each value is named `{post_type}_page` and is labelled with the post type `archives` label:

```php
'location' => [
    [
        [
            'param' => 'page_type',
            'operator' => '==',
            'value' => 'book_page', // <post_type>_page
        ],
    ],
],
```

The same values are available from the Page Type dropdown in the field group UI.

Requires ACF 6+.

## Requirements

- WordPress 6.0+
- PHP 8.2+

## Installation

### Composer (recommended)

```bash
composer require n5s/page-for-custom-post-type
```

### Manual

Download the latest `page-for-custom-post-type-X.Y.Z.zip` from the [releases page](https://github.com/nlemoine/page-for-custom-post-type/releases) and upload it via **Plugins > Add New > Upload Plugin**. The zip ships with vendor dependencies bundled, so no build step is required.

## Upgrading from 0.x

1.0 makes the "use page slug" behavior opt-in (it was previously always on). On upgrade, the plugin automatically enables it for every CPT that already has a page assigned, so existing URLs stay intact. If you'd rather use the default CPT rewrite slugs going forward, uncheck the option per CPT under **Settings > Reading**.

The legacy procedural API (`is_page_for_custom_post_type()`, `get_page_id_for_custom_post_type()`, etc.) is preserved as deprecated shims that forward to the namespaced equivalents. They'll emit a `_doing_it_wrong` notice when `WP_DEBUG` is on.

## License

GPL-3.0-or-later

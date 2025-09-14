=== LLMagnet AI SEO Optimizer ===
Contributors: navarroido, benwpco
Tags: llm, ai, crawling, markdown, seo
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.8
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically creates and maintains an llms.txt file and associated Markdown files for large language model (LLM) crawlers.

== Description ==

LLMagnet AI SEO Optimizer automatically creates and keeps up-to-date an `llms.txt` file in your site's root directory, along with clean Markdown exports of your content. This helps large language models (LLMs) better understand your website's content structure.

= Key Features =

* **Automatic File Creation**: Creates `/llms.txt` in your WordPress root (same level as robots.txt)
* **Markdown Exports**: Generates clean Markdown files of your content in `/llms-docs/`
* **Configurable Content**: Choose which post types to include and whether to use full content or excerpts
* **Automatic Updates**: Files are regenerated daily and whenever content is updated
* **WP-CLI Support**: Manage generation via command line with `wp llms-txt regenerate`

= How It Works =

1. The plugin creates an `llms.txt` file in your site's root directory that provides an overview of your site structure
2. It exports selected content as clean Markdown files in a `/llms-docs/` directory
3. The `llms.txt` file links to these Markdown exports for LLM crawlers to access

= Why Use This Plugin? =

As large language models become more prevalent, having a standardized way for them to understand your site's content becomes increasingly important. This plugin implements the emerging `llms.txt` standard to help these models better represent your content.

== Installation ==

1. Upload the `llmagnet-ai-seo-optimizer` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to Settings > LLMS.txt to configure which content should be included

== Source code and build ==

This plugin ships compiled frontend assets in `assets/react-build/`. The complete, human-readable source is included under `src/` and can be built locally.

Build steps:

1. Navigate to the plugin directory
2. Install dependencies: `npm install`
3. Development server: `npm run dev`
4. Production build: `npm run build`

== Frequently Asked Questions ==

= What is llms.txt? =

`llms.txt` is an emerging standard for helping large language models (LLMs) better understand website content. Similar to `robots.txt` for search engines, it provides guidance to LLM crawlers about your site's structure and content.

= Will this affect my site's performance? =

No, the plugin is designed to be lightweight. File generation happens in the background and is rate-limited to prevent excessive processing.

= Can I customize which content is included? =

Yes, you can select which post types to include, whether to use full content or excerpts, and how far back in time to include content.

= Do I need to update the files manually? =

No, the plugin automatically updates the files daily and whenever content is published or updated.

= Can I generate the files on demand? =

Yes, you can use the "Generate Now" button on the settings page or the WP-CLI command `wp llms-txt regenerate`.

== Screenshots ==

1. Settings page with configuration options
2. Example of generated llms.txt file
3. Example of Markdown export

== Changelog ==

= 1.0.8 =
* Add Freemius SDK bootstrap and autoload guard
* Add plan indicator chip in dashboard header
* Improve dashboard layout with dropdown menu for actions

= 1.0.7 =
* Add support generate images

= 1.0.3 =
* Removed Settings page - all functionality moved to main dashboard
* Updated menu icon to target/bullseye design
* Moved menu position lower in WordPress admin menu
* Fixed encoding issues in example files

= 1.0.2 =
* Added support for multiple LLM response images
* Added position field (before/after) for images
* Fixed URL generation for images

= 1.0.1 =
* Add documented source code and build instructions
* Rename localized JS global to unique prefix

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.8 =
UI improvements, Freemius integration, hides admin notices in dashboard, adds plan indicator chip, and improves layout with dropdown menu. Update recommended for all users.

= 1.0.3 =
This release simplifies the admin interface by moving all functionality to the main dashboard, updates the menu icon, and fixes encoding issues.

= 1.0.2 =
This release adds support for multiple LLM response images with position control (before/after text).

= 1.0.1 =
This release documents source and build steps and prefixes the localized JS global for improved compatibility.

== Hooks and Filters ==

The plugin provides several hooks for developers to extend its functionality:

= Actions =

* `llms_txt_before_generate` - Fires before generating llms.txt and Markdown files
* `llms_txt_after_generate` - Fires after generating llms.txt and Markdown files
* `llms_txt_before_markdown_export` - Fires before exporting a post as Markdown

= Filters =

* `llms_txt_content` - Filter the content of the llms.txt file
* `llms_txt_post_content` - Filter the content of a post before converting to Markdown
* `llms_txt_markdown_content` - Filter the final Markdown content for a post
* `llms_txt_included_post_types` - Filter which post types are included in exports 
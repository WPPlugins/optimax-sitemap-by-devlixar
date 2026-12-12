=== Optimax Sitemap by Devlixar ===
Contributors: devlixar
Tags: sitemap, xml sitemap, seo, site audit, google
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A complete XML sitemap built by crawling your site like a search engine does, kept up to date on a schedule, with a health score on every crawl.

== Description ==

Most sitemap plugins list what is in your database. Optimax Sitemap crawls your website the way a search engine does, following every link, including pages built with JavaScript, page builders and custom post types. The result is a sitemap of the pages visitors and search engines can actually reach.

**What it does**

* Crawls your site with [Optimax](https://optimax.devlixar.com) and saves the sitemap on your own site at `/sitemap.xml`.
* Keeps it up to date every day or every week, at night on your site's clock, or only when you click Generate.
* Above 50,000 URLs it splits the sitemap into parts with an index, as the sitemap protocol requires.
* Adds the `Sitemap:` line to the robots.txt WordPress makes.
* Shows the last crawl, the number of pages and the site health score (broken links, missing titles and descriptions, slow pages) in a Dashboard box, with a link to the full report.
* Warns you when Yoast SEO, Rank Math, All in One SEO or a sitemap.xml file would answer /sitemap.xml instead, and tells you how to turn theirs off.
* Turns off the WordPress built-in sitemap (wp-sitemap.xml) once yours is ready, so search engines get one complete list.
* Applies your Optimax content plan: existing pages get their new SEO title and meta description (saved in Yoast SEO, Rank Math, All in One SEO or SEOPress when one is active, or by the plugin itself when none is), and pages the plan says are new are created as drafts with the suggested address and heading. Nothing is published by itself.

**What you need**

An Optimax account. Sitemaps need the Pro or Premium plan; content plans work from the Growth plan. Create an API key for your website in Optimax > Dashboard > API keys and paste it into Settings > Optimax Sitemap. Crawls from the plugin count toward your plan's daily crawls.

== Installation ==

1. Install and activate the plugin.
2. In Optimax, open Dashboard > API keys and create a key for this website.
3. In WordPress, open Settings > Optimax Sitemap, paste the key, choose how often to update, and click Connect. The first crawl starts right away.
4. When it is done, submit `https://your-site.com/sitemap.xml` once in Google Search Console > Sitemaps.
5. To apply a content plan, open the Content plan tab and click Apply all pages, or apply pages one by one.

== Frequently Asked Questions ==

= Do I need an Optimax account? =

Yes. The crawling happens on Optimax's servers, so your site does no heavy work. API access is part of the Pro and Premium plans.

= I use Yoast SEO or Rank Math. =

Both make their own sitemap at a similar address. The plugin shows a warning with the exact setting to turn theirs off, so search engines get one complete sitemap. Everything else in those plugins keeps working.

= What does "Apply" change? =

For a page that already exists, only its SEO title and meta description, in the SEO plugin you use. The page title, heading and content stay as they are. For a new page, a draft page is created for you to write and publish. You can apply a page again after changing it in Optimax.

= Where are the files stored? =

In `wp-content/uploads/optimax-sitemap/`. They are served at `/sitemap.xml` (and `/sitemap-2.xml` and so on for very large sites). If your permalinks are set to "Plain", save the Permalinks settings once.

= What happens when I deactivate or delete the plugin? =

Deactivating stops the schedule. Deleting also removes the settings and the saved sitemap files.

= Can I crawl a different address? =

Developers can change it with the `optimax_sitemap_site_url` filter. The API key must be for that website.

== External services ==

This plugin connects to the Optimax service by Devlixar (https://optimax.devlixar.com) to crawl your website and build its sitemap. Nothing is sent until you add an API key.

* What is sent, and when: your API key, your website's address, and the PHP and WordPress versions, when you connect, when you click Generate, when a scheduled update runs, and every minute or so while a crawl is running (to check its progress). Optimax then visits the public pages of your website, the same way a search engine does.
* What comes back: your plan details, the crawl progress, the health score and the finished sitemap files.
* Content plans: when you open the Content plan tab, the plugin fetches the content plans for this website (page names, addresses, keywords, SEO titles, descriptions and headings). When you apply a page, it tells Optimax which page was applied and its address on your site, so your Optimax dashboard shows it.
* Terms of service: https://optimax.devlixar.com/page/terms-and-conditions
* Privacy policy: https://optimax.devlixar.com/page/privacy-policy

== Screenshots ==

1. Settings > Optimax Sitemap: connect, schedule and the latest sitemap.
2. The Dashboard box with the page count and health score.
3. The Content plan tab: apply SEO titles and descriptions, and create drafts for new pages.

== Changelog ==

= 1.1.0 =
* New Content plan tab: applies Optimax content plans. SEO titles and descriptions go to Yoast SEO, Rank Math, All in One SEO or SEOPress, and new pages are created as drafts.
* Keys on the Growth plan connect for content plans (sitemaps stay Pro and Premium).

= 1.0.1 =
* Sitemap addresses now work with every permalink setting, including "Plain".
* When no Optimax sitemap is saved yet, /sitemap.xml goes to the address WordPress gives for its own sitemap.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.0 =
New Content plan tab for your SEO titles, descriptions and new page drafts.

= 1.0.1 =
Sitemap links work with "Plain" permalinks too.

= 1.0.0 =
First release.

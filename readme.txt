=== Plainmap: Interactive US and World Maps ===
Contributors: zabaca
Tags: map, choropleth, usa, world, regions
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Interactive US map by state or world map by country, coloured by your numbers. Clickable, from a spreadsheet or CSV, placed by block or shortcode.

== Description ==

Plainmap makes an interactive map from two columns of a spreadsheet: a name or code, and a number. Choose a US map by state or a world map by country, paste your rows or choose a CSV file, and each region is shaded by its number, with a legend, a tooltip and a table view of the same figures. Give a region a link and it becomes clickable.

You make each map once on the Maps screen: pick a colour scheme, add a title, and watch the preview. Then place it on any page with the **Region map** block or with a shortcode such as `[plainmap id="12"]`.

**Two maps**

* United States by state, with Alaska and Hawaii drawn as insets.
* The world by country.

**What you get**

* Names are matched for you: states by name, postal code or FIPS code; countries by name, two- or three-letter ISO code, or Olympic code. Rows that do not match are listed by name with the reason, so a misspelling is easy to find.
* Five colour schemes, or give one colour and the plugin builds a scheme from it. Smooth shading or five steps.
* An optional link per region (the region becomes a link) and an optional note per region (shown in the tooltip).
* The block can be set to the theme's wide width.
* A prefix and suffix for the numbers (a currency sign, " members"), and the number of decimals.
* Works with the keyboard and on a phone, and every region has a text label for screen readers.
* If scripts do not run (a reader with scripts off, a feed reader, a search engine), the page shows your numbers as a plain table.

**Plain by design**

* The map is plain SVG, drawn by one small script. Nothing is loaded from another server, no fonts, no tracking, no cookies, and no credit link.
* A page without a map loads none of the plugin's files.
* The files for the US map are about 36 KB in all and for the world map about 49 KB (compressed), including the script and styles.
* No paid version is needed for anything described here, there are no locked features, and there is no upgrade prompt.

**For developers**

The map types are registered through a filter, `plainmap_map_types`, so another plugin can add a type (a list of regions and an outline file). The filter `plainmap_box_config` changes the settings the page's script reads. The script announces itself with DOM events, `plainmap:ready` and `plainmap:select`, on the map's element. Every hook is listed in one place, `docs/hooks.md` in the plugin's folder, with the actions `plainmap_editor_panels` and `plainmap_map_saved` and the filter `plainmap_data_sources` for an add-on's own settings and data sources. The source of the data files and the script that makes them are in the plugin's `tools/geo` folder; the scripts and styles are shipped as written, with no build step.

== Installation ==

1. Install the plugin from the Plugins screen, or upload the zip, and activate it.
2. Open **Maps** in the admin menu and choose **Add new map**.
3. Paste two columns from your spreadsheet (or choose a CSV file). The preview updates as you go.
4. Save, then add the **Region map** block to a page and choose your map. Or paste the shortcode shown on the Maps screen.

== Frequently Asked Questions ==

= Does it send data anywhere, or set cookies? =

No. The map is drawn in the visitor's browser from files that ship with the plugin. The plugin makes no request to any other server, sets no cookies, and collects nothing. Your maps are stored in your own WordPress database.

= What happens to my maps if I deactivate or delete the plugin? =

Deactivating keeps every map, so you can switch it back on later. Deleting the plugin from the Plugins screen removes its maps from the database. Pages that mention a map keep the shortcode or block, which then shows nothing.

= Can I use it in Elementor, Beaver Builder, SiteOrigin or a widget? =

Yes, through the shortcode. It was tested in the Classic Editor, with the Shortcode widget in Elementor, a Text Editor module in Beaver Builder Lite, a Text widget in SiteOrigin Page Builder, and a Text widget in a sidebar. It was not tested with Divi or Bricks, so this plugin makes no promise there.

= The map looks like a table for a moment, or until I move the mouse. =

That is what a script optimizer does when it delays JavaScript until the first move or tap: until then, the page shows your numbers as a table. To show the map at once, leave this plugin's script (`plainmap.js` and the files in `assets/outlines`) out of the delay in the optimizer's settings. Combining and deferring scripts are fine.

= Which regions does the world map show? =

The countries in Natural Earth's 1:50m set, drawn in the Equal Earth projection, plus Kosovo, Northern Cyprus and Somaliland. Antarctica and a few uninhabited territories are left out. Borders follow Natural Earth's default view.

= My row did not match. =

The Maps screen lists each row it could not match, with a reason. States can be written as a name (California), a postal code (CA) or a FIPS code (06); countries as a name, a two- or three-letter ISO code, or an Olympic code. Numbers are read as 1,234.56 (commas for thousands, a point for decimals), as 1234.56, or as 1234,5 (one or two digits after a decimal comma); spaces, a currency sign, a percent sign and brackets for a negative are allowed. A number written 1.234,56 (point for thousands, comma for decimals) is not read: the row is listed as having no number, so change it before pasting.

= The map sits on my page's colour. How do I match my site's? =

The map has no box of its own. On a block theme its lines and text follow the theme's Base and Contrast colours, so it fits a tinted or dark page without any setting. On another theme, add CSS that sets `--plainmap-paper` to your page's background and `--plainmap-ink` to its text colour on `.plainmap`.

= Why does the world map change its edges when I add a Pacific island? =

The world map is framed on the continents so the land fills the picture. Nine small island countries far out in the Pacific lie outside that frame: American Samoa, the Cook Islands, Fiji, French Polynesia, Kiribati, Niue, Samoa, Tonga, and Wallis and Futuna. Give one of them a figure and the frame widens just enough to draw it, as a small dot you can point at, tap or reach with the arrow keys. Without a figure for any of them, they are not drawn, and the table view still lists every country you gave.

= Can I show Europe, or click through to a detail view? =

Not in this version.

= Who can make maps? =

Anyone who can edit pages (Editors and Administrators). Contributors and Authors cannot.

The figures in a map are as public as the page that shows it: they are printed into the page as a table and read by the visitor's browser, so do not put anything in a map you would not put on the page.

== Data sources ==

The outlines and names come from public-domain or permissively licensed sources, listed one by one in `data-sources.txt` in the plugin folder:

* US state outlines: US Census Bureau cartographic boundary files (2017), through the us-atlas package.
* World country outlines: Natural Earth (public domain), 1:50m, through the world-atlas package.
* Country names: the i18n-iso-countries package (MIT), Natural Earth, and a hand-made list of common spellings.

== Screenshots ==

1. A US map on a page, with the tooltip showing a region's figure.
2. A world map with five-step shading.
3. The Maps screen: paste or choose a file, and the preview follows.
4. Rows that did not match are listed with the reason.
5. The Region map block in the editor.
6. The same map on a phone.

== Changelog ==

= 0.1.0 =
* First release: US and world maps, the Maps screen, the Region map block and the shortcode.

== Upgrade Notice ==

= 0.1.0 =
First release.

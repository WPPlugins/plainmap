# Hooks for add-ons

Everything another plugin can hook into, in one place. Names are stable from 0.1.0; a change to any of them is a major version.

## Filters

| Filter | Arguments | What it does |
|---|---|---|
| `plainmap_map_types` | `array $types` | Adds a map type. Each type is keyed by an id and gives `label`, `noun`, `plural`, `column`, `outline_url` (a script that sets `window.PlainmapShapes[id]`), either `regions` (id => name) or `regions_file` (a PHP file returning that array), and optionally `match_url` and `example`. The two built-in types use the same filter. |
| `plainmap_box_config` | `array $config, int $id, array $settings` | Changes the settings printed into a map's `data-plainmap` attribute before it is printed. Keep what you add small and plain: it is JSON on every page that shows the map. |
| `plainmap_data_sources` | `array $sources` | Adds a place the numbers can come from. The free ones are `paste` and `csv`. An entry is `id => array( 'label' => string, 'render' => callable\|null )`; `render( int $map_id, array $settings )` prints the source's own controls, shown only while the source is chosen. An entry without a label, or that is not an array, is dropped. The chosen id is saved with the map as its `source`. |

## Actions

| Action | Arguments | When it runs |
|---|---|---|
| `plainmap_editor_panels` | `int $id, array $settings` | Inside the editor form, above the Save button. Fields you print here are posted with the form. `$id` is 0 for a map that is not saved yet. `$settings` holds the plugin's own settings, cleaned: keys the plugin does not know are dropped, so an add-on cannot keep its own keys in it. Keep your settings in post meta on the map (`get_post_meta( $id, '_your_key', true )`) and read them there. |
| `plainmap_map_saved` | `int $id, array $settings` | After a map is saved from the editor, once the nonce and the user's right to edit the map are checked. Read your own fields from the request, unslash and clean them, and store them yourself (post meta on `$id` is the usual place). `$settings` is the plugin's own settings as saved (your keys are not in it). |
| `plainmap_map_duplicated` | `int $new, int $old` | After a map is copied from the Maps list, once the nonce and the user's right to edit the original are checked. The copy already has the original's other post meta (everything except the plugin's own settings, `_edit_*` and `_wp_*` keys), so an add-on that keeps its settings in post meta needs nothing more; use this for anything meta cannot carry. |

## In the browser

| Event or function | Detail |
|---|---|
| `plainmap:ready` | Fired on a map's box (bubbles) when it is drawn. `event.detail.map` is the map object. |
| `plainmap:select` | Fired when a region is selected or cleared. `event.detail` is `{ region, name }`. |
| `plainmap:shape` | Fired on `document` when an outline file has loaded. |
| `window.Plainmap.init(root)` | Draws any maps under `root` that are not drawn yet. Call it after you add a map's markup to the page. |

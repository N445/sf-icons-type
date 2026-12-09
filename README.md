# IconsTypeBundle

`IconSearchType` is a Symfony form type to pick an icon from the
[Iconify](https://iconify.design/) sets that [Symfony UX Icons](https://symfony.com/bundles/ux-icons/current/index.html) renders.

- The field is a text input with a preview of the icon on the right. It is a
  combobox: typing in it opens a card under the field and searches as you type.
- The card holds a set picker and a grid of icons. The set picker is a button
  that opens a filterable list of the allowed sets, with the name, the prefix,
  the number of icons and two sample icons of each set. Choosing a set runs the
  search again with the same words.
- Animated icons have a small play triangle in the corner of their cell, and
  "(animated)" in their accessible name. Hovering a cell, or reaching it with the
  arrow keys, plays its animation again from the start. The footer of the card
  has a replay button for the active icon when it is animated, and a click on
  the preview next to the input plays the chosen icon again. Sets that Iconify
  tags "Contains Animations", such as `line-md`, have an "Animated" badge in the
  set picker.
- Before the user types, the grid shows every icon of the selected set. More
  icons load as the user scrolls (see `display_all_icons`).
- A click on an icon, or `Enter` on the active icon, writes `prefix:name` into the
  input, shows the preview and closes the card.
- A user can also type a full name such as `lucide:house`. The field keeps it when
  the user leaves the field.
- When the user leaves the field with a search term that is not a full
  `prefix:name`, the field gets back its last value. The field never stores a
  search term.
- When the field already has a value, the card opens on the set of that value
  and shows similar icons. The current icon has a check mark. The text is
  selected, so typing replaces it.

The stored value is a plain string, so `{{ ux_icon(entity.icon) }}` renders it.

The browser never calls Iconify. The bundle's own routes call the Iconify API
and cache the results in `cache.app`.

## Requirements

- PHP 8.2 or later
- Symfony 7.3 or later (8.x included)
- AssetMapper, or another way to load an ES module and a CSS file
- StimulusBundle for the default mode (see [Loading modes](#loading-modes))
- A browser with the [Popover API](https://developer.mozilla.org/docs/Web/API/Popover_API)
  (Chrome 114, Firefox 125, Safari 17 or later)

The card opens in the top layer with the Popover API. A parent with `overflow`,
a `<dialog>` opened with `showModal()` or a `z-index` stacking context does not
clip or hide it. Where CSS anchor positioning exists, CSS keeps the card under the
field and flips it above the field when there is no room below. In other browsers,
the script computes the position and updates it on scroll and resize.

## Installation

```bash
composer require n445/sf-icons-type
```

Symfony Flex adds the bundle to `config/bundles.php`. Without Flex, add it by hand:

```php
// config/bundles.php
return [
    // ...
    N445\IconsTypeBundle\IconsTypeBundle::class => ['all' => true],
];
```

Import the routes. The widget calls them to search icons:

```yaml
# config/routes/icons_type.yaml
icons_type:
    resource: '@IconsTypeBundle/config/routes.php'
```

The routes are:

| Name               | Path                  | Returns                                  |
|--------------------|-----------------------|------------------------------------------|
| `iconstype_sets`   | `/_icons-type/sets`   | the names of the icon sets               |
| `iconstype_search` | `/_icons-type/search` | the icons that match a query, with SVG   |
| `iconstype_browse` | `/_icons-type/browse` | one page of the icons of a set, with SVG |
| `iconstype_svg`    | `/_icons-type/svg`    | the SVG of one icon, for the preview     |

The routes are public. To restrict them, add an `access_control` rule, for example
`{ path: ^/_icons-type, roles: ROLE_USER }`.

The widget sends the `include_fonts` and `exclude_fonts` lists of its field with
every request, signed with `kernel.secret`. The server checks the signature and
the sets of Iconify, so a changed URL cannot reach an excluded set. A request for
a set that the field does not allow gets a `400` response.

Every icon in the `search` and `browse` responses, and the `svg` response, has an
`animated` flag. The server sets it when the SVG contains `<animate>`,
`<animateTransform>`, `<animateMotion>`, `<set>`, or `@keyframes` or `animation`
inside a `<style>` (see `AnimatedSvg::isAnimated()`).

`/_icons-type/sets` returns `prefix`, `name`, `total`, `samples` (up to two
small SVGs), `category` and `animated` (the set has the Iconify tag "Contains
Animations") for each allowed set. The bundle renders the samples once and caches
the list.

`/_icons-type/browse` takes `prefix` (empty for the first allowed set), `offset`
and `limit` (96 at most). It returns `prefix`, `name`, `total`, `next` (the next
offset, or `null` on the last page) and `icons`.

The bundle adds its form theme (`@IconsType/form/icon_search_widget.html.twig`) to
`twig.form_themes`. You do not have to add it, except in EasyAdmin (see below).

## Loading modes

### Stimulus (default)

With StimulusBundle and AssetMapper, there is nothing to do after
`composer require`. Flex adds the controller to `assets/controllers.json`, and
StimulusBundle loads it with its CSS file.

The controller identifier is `n445--sf-icons-type--icon-search`.

If Flex did not update `assets/controllers.json`, add the entry by hand:

```json
{
    "controllers": {
        "@n445/sf-icons-type": {
            "icon-search": {
                "enabled": true,
                "fetch": "eager",
                "autoimport": {
                    "@n445/sf-icons-type/dist/style.css": true
                }
            }
        }
    }
}
```

### Classic (without Stimulus)

Set the option to `false`:

```yaml
# config/packages/icons_type.yaml
icons_type:
    stimulus: false
```

The widget then renders `data-iconstype-*` attributes instead of `data-controller`.
The bundle maps its `assets/dist/` directory in AssetMapper under the
`@n445/sf-icons-type` namespace. Add the module and the CSS file to `importmap.php`:

```php
// importmap.php
return [
    // ...
    '@n445/sf-icons-type/iconstype.js' => [
        'path' => '@n445/sf-icons-type/iconstype.js',
    ],
    '@n445/sf-icons-type/style.css' => [
        'path' => '@n445/sf-icons-type/style.css',
        'type' => 'css',
    ],
];
```

Then start the widgets in your entry point, for example `assets/app.js`:

```js
import { startIconSearch } from '@n445/sf-icons-type/iconstype.js';
import '@n445/sf-icons-type/style.css';

startIconSearch();
```

`startIconSearch(root = document)` connects every widget inside `root`. It also
watches `root` with a `MutationObserver`, so widgets that appear later (EasyAdmin
collections, forms loaded with fetch) work too. It returns the observer.

To connect one element yourself, call `connectIconSearch(element)`. It returns an
object with a `disconnect()` method.

If StimulusBundle is installed and Flex added the controller to
`assets/controllers.json`, set `"enabled": false` on it in classic mode. Otherwise
the browser loads a controller that no widget uses.

## Usage

### In a form

```php
use N445\IconsTypeBundle\Form\IconSearchType;

$builder->add('icon', IconSearchType::class, [
    'include_fonts' => ['lucide', 'tabler', 'heroicons'],
    'default_icon_set' => 'lucide',
    'required' => false,
]);
```

Render the value in a template:

```twig
{% if category.icon %}{{ ux_icon(category.icon) }}{% endif %}
```

### In EasyAdmin

EasyAdmin renders its forms with `form_theme ... only`, so it ignores
`twig.form_themes`. Add the theme to the field:

```php
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use N445\IconsTypeBundle\Form\IconSearchType;

public function configureFields(string $pageName): iterable
{
    yield Field::new('icon')
        ->setFormType(IconSearchType::class)
        ->setFormTypeOptions(['include_fonts' => ['lucide', 'tabler']])
        ->addFormTheme('@IconsType/form/icon_search_widget.html.twig');
}
```

You can also add the theme once for the whole CRUD controller with
`Crud::addFormTheme()` in `configureCrud()`.

EasyAdmin does not load your AssetMapper entry point by default. Load it in the
dashboard or in the CRUD controller, so that Stimulus (or `startIconSearch()` in
classic mode) runs:

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;

public function configureAssets(): Assets
{
    return Assets::new()->addAssetMapperEntry('app');
}
```

The `app` entry must import `./bootstrap.js` (the file that starts Stimulus) in
the default mode, or call `startIconSearch()` in classic mode.

### Setting the value from your code

Write the new value into the input, then dispatch a `change` event. The widget
closes its card, keeps the value and updates the preview:

```js
input.value = 'lucide:house';
input.dispatchEvent(new Event('change', { bubbles: true }));
```

The widget ignores `input` events sent by code, so they do not open the card.

## Options

| Option              | Type           | Default         | Description                                                                                          |
|---------------------|----------------|-----------------|------------------------------------------------------------------------------------------------------|
| `include_fonts`     | `string[]`     | `[]`            | The Iconify prefixes in the select and in the search. `[]` allows every Iconify collection.          |
| `exclude_fonts`     | `string[]`     | `[]`            | The prefixes removed from `include_fonts`, or from every collection when `include_fonts` is `[]`.    |
| `display_all_icons` | `bool`         | `true`          | Before the user types, show the icons of the selected set, with infinite scroll. `false` shows a hint. |
| `default_icon_set`  | `string\|null` | `null`          | The set selected when the card opens. `null` selects "All sets".                                     |
| `placeholder`       | `string`       | `'prefix:name'` | The placeholder of the text input. An explicit `attr.placeholder` wins.                              |

Examples:

```php
// Two sets only.
$builder->add('icon', IconSearchType::class, [
    'include_fonts' => ['lucide', 'tabler'],
    'default_icon_set' => 'lucide',
]);

// Every Iconify collection except Material Design Icons.
$builder->add('icon', IconSearchType::class, [
    'exclude_fonts' => ['mdi'],
]);

// The sets of include_fonts, minus the ones in exclude_fonts.
$builder->add('icon', IconSearchType::class, [
    'include_fonts' => ['lucide', 'tabler', 'mdi'],
    'exclude_fonts' => ['mdi'],
    'display_all_icons' => false,
]);
```

The type trims the prefixes, writes them in lowercase and removes duplicates. It
throws an `InvalidOptionsException` when:

- a prefix is not a valid Iconify prefix, such as `Bad!`;
- `exclude_fonts` removes every set of `include_fonts`;
- `default_icon_set` is in `exclude_fonts`, or is not in `include_fonts` when that
  list is not empty.

The full list of prefixes is on [icon-sets.iconify.design](https://icon-sets.iconify.design/).
With `include_fonts` set to `[]`, the select lists every collection that the
Iconify `/collections` endpoint returns. The bundle caches that list in `cache.app`.

When "All sets" is selected and the field is empty, the grid shows the icons of
`default_icon_set`, or of the first allowed set. The footer of the card shows the
name of that set.

All other options of `TextType` work, such as `required`, `disabled` or `attr`.

## Validation

The type adds the `ValidIcon` constraint by default. It checks the `prefix:name`
format: lowercase letters, digits and dashes on both sides of one colon. An empty
value is valid; use `NotBlank` to require one.

You can use the constraint on an entity too:

```php
use N445\IconsTypeBundle\Validator\ValidIcon;

#[ValidIcon]
private ?string $icon = null;
```

`ValidIcon` checks the format only. It does not check that the icon exists on Iconify.

If you pass your own `constraints` option to the field, add `new ValidIcon()` to
the list to keep the check.

## Styling

The CSS classes start with `iconstype-`. The colors use CSS custom properties.
Their default values come from the Bootstrap variables when they exist (EasyAdmin
uses Bootstrap), and from neutral values otherwise. Override them on `.iconstype`
or on a parent element:

| Variable                           | Use                                   |
|------------------------------------|---------------------------------------|
| `--iconstype-font-size`            | font size of the widget               |
| `--iconstype-color`                | text and icon color                   |
| `--iconstype-muted-color`          | buttons and status messages           |
| `--iconstype-background`           | field and card background             |
| `--iconstype-border-color`         | borders                               |
| `--iconstype-radius`               | border radius                         |
| `--iconstype-accent`               | focus and selected icon               |
| `--iconstype-hover-background`     | hovered buttons and icons             |
| `--iconstype-selected-background`  | the icon that matches the value       |
| `--iconstype-focus-ring`           | `box-shadow` of the focused field     |
| `--iconstype-card-shadow`          | `box-shadow` of the card              |
| `--iconstype-card-width`           | maximum width of the card             |
| `--iconstype-cell-size`            | size of a cell in the grid            |
| `--iconstype-icon-size`            | size of the icons                     |
| `--iconstype-grid-height`          | maximum height of the grid            |
| `--iconstype-set-list-height`      | maximum height of the list of sets    |
| `--iconstype-animated-color`       | animated badges and the replay button |

The set picker keeps the current set in a hidden `<select class="iconstype-set">`.
Its value is the prefix, or an empty string for "All sets".

`--iconstype-z-index` is still defined but has no effect: the card is in the top
layer, above every `z-index`.

## Keyboard

The field follows the [WAI-ARIA combobox pattern](https://www.w3.org/WAI/ARIA/apg/patterns/combobox/).
The focus stays in the field. The grid is a `listbox`, and `aria-activedescendant`
marks the active icon. The footer of the card shows the name of the active icon.

- Typing opens the card and searches. `Arrow down` or `Alt` + `Arrow down` opens the card.
- `Arrow down` moves to the first icon, then one row down. `Arrow up` moves one row up,
  and goes back to the text from the first row.
- `Arrow left`, `Arrow right`, `Home` and `End` move between icons once an icon is active.
- `Enter` chooses the active icon. With no active icon, `Enter` keeps a typed
  `prefix:name` and closes the card, or activates the first icon. `Enter` never
  submits the form while the card is open.
- `Escape` closes the card and restores the last value. Inside a `<dialog>`, this
  `Escape` does not close the dialog.
- In the set picker, the filter field has the focus. Typing filters the sets by
  name or prefix, without case or accents. `Arrow up`, `Arrow down`, `Home` and
  `End` move in the list, `Enter` chooses the set and moves the focus back to the
  field, and `Escape` closes the list only, not the card or the dialog.
- Typing a known prefix such as `tabler:` in the field selects that set in the picker.
- `Tab` leaves the field.

With `prefers-reduced-motion: reduce`, animated icons stop on insert: the widget
calls `pauseAnimations()` and sets `animation-play-state: paused` on CSS
animations. They play only on hover, on the active state, with the replay button
or with a click on the preview. The icon button is not in the tab order, as the pattern
  recommends; the set select is.

## Tests

```bash
vendor/bin/phpunit
node --test tests/js/iconstype.test.mjs
```

The JavaScript test uses only Node.js (18 or later) and checks the search parsing,
the keyboard moves and the position of the card.

## Translations

The texts of the widget use the `IconsTypeBundle` translation domain, and the
message of `ValidIcon` uses the `validators` domain. The bundle ships English
(the source text) and French.

## License

MIT. See [LICENSE](LICENSE).

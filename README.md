# IconsTypeBundle

`IconSearchType` is a Symfony form type to pick an icon from the
[Iconify](https://iconify.design/) sets that [Symfony UX Icons](https://symfony.com/bundles/ux-icons/current/index.html) renders.

- The field is a text input with a preview of the icon on the right.
- A click on the field opens a card under it, with a search field, a select to
  choose the icon set and a grid of icons.
- A click on an icon writes `prefix:name` into the input and closes the card.
- The input stays editable, so a user can also type a name such as `lucide:house`.

The stored value is a plain string, so `{{ ux_icon(entity.icon) }}` renders it.

The browser never calls Iconify. The bundle's own routes call the Iconify API
and cache the results in `cache.app`.

## Requirements

- PHP 8.2 or later
- Symfony 7.3 or later (8.x included)
- AssetMapper, or another way to load an ES module and a CSS file
- StimulusBundle for the default mode (see [Loading modes](#loading-modes))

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
| `iconstype_svg`    | `/_icons-type/svg`    | the SVG of one icon, for the preview     |

The routes are public. To restrict them, add an `access_control` rule, for example
`{ path: ^/_icons-type, roles: ROLE_USER }`.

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
    'icon_sets' => ['lucide', 'tabler', 'heroicons'],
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
        ->setFormTypeOptions(['icon_sets' => ['lucide', 'tabler']])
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

## Options

| Option             | Type             | Default         | Description                                                                                       |
|--------------------|------------------|-----------------|---------------------------------------------------------------------------------------------------|
| `icon_sets`        | `string[]\|null` | `null`          | The Iconify prefixes a user can search. `null` uses `IconSearchType::DEFAULT_ICON_SETS`.          |
| `default_icon_set` | `string\|null`   | `null`          | The set selected in the select when the card opens. `null` selects "All sets".                     |
| `placeholder`      | `string`         | `'prefix:name'` | The placeholder of the text input. An explicit `attr.placeholder` wins.                           |

`IconSearchType::DEFAULT_ICON_SETS` is `lucide`, `tabler`, `heroicons`,
`material-symbols`, `ph` (Phosphor), `mdi`, `bi` (Bootstrap Icons) and `fa6-solid`.
The full list of prefixes is on [icon-sets.iconify.design](https://icon-sets.iconify.design/).

When the field already has a value, the card opens on the set and the name of
that value.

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
| `--iconstype-z-index`              | `z-index` of the card                 |

## Keyboard

- `Enter` or `Space` on the icon button opens the card and moves the focus to the search field.
- `Arrow down` in the search field moves the focus to the first icon.
- The arrow keys, `Home` and `End` move between icons. `Arrow up` on the first row goes back to the search field.
- `Enter` on an icon chooses it.
- `Escape` closes the card and moves the focus back to the icon button.

## Translations

The texts of the widget use the `IconsTypeBundle` translation domain, and the
message of `ValidIcon` uses the `validators` domain. The bundle ships English
(the source text) and French.

## License

MIT. See [LICENSE](LICENSE).

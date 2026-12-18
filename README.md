# Silverstripe Menues

Manage any number of navigation menus in the CMS – nested to any depth, sortable on every level – and render them anywhere in your templates with a single global variable.

```ss
$NavigationMenu('footer-menu')
$NavigationMenu('main-menu', 'Dropdown')
$NavigationMenuBreadcrumbs('main-menu')
```

## Requirements

- PHP 8.3+
- Silverstripe CMS 6 (`silverstripe/framework` ^6, `silverstripe/cms` ^6)
- [`silverstripe/linkfield`](https://github.com/silverstripe/silverstripe-linkfield) ^5
- [`symbiote/silverstripe-gridfieldextensions`](https://github.com/symbiote/silverstripe-gridfieldextensions) ^5
- Optional: [`tractorcow/silverstripe-fluent`](https://github.com/tractorcow/silverstripe-fluent) ^8 for multilingual menus

## Installation

```bash
composer require clesson-de/silverstripe-menues
```

Then run `dev/build?flush=1`.

## Features

- Any number of menus, each with a **name** and a unique key (**UKey**).
  The UKey is generated from the name if left empty and may contain letters, digits, `-` and `_`.
- Any number of **menu items** per menu, nested to any depth (Silverstripe's `Hierarchy` extension), shown as an expandable **tree** in the menu form. Drag & drop sorts items within a level and moves them between levels.
- Each item has:

  | Field           | Required | Description                                                            |
  |-----------------|----------|------------------------------------------------------------------------|
  | Title           | yes      | Visible link text                                                      |
  | Alt title       | no       | Rendered as `title` attribute of the link                              |
  | Link            | no       | Any link type of silverstripe/linkfield (page, URL, file, email, phone, custom types). The link modal has no own link text, the item title is used. Items without link are rendered as label, e.g. as a dropdown parent |
  | Image           | no       | Optional image/icon                                                    |
  | Extra CSS class | no       | One or more additional CSS classes                                     |

- Draft/publish workflow: menus and items are versioned. Publishing a menu publishes all its items, links and images.
- Active state: items linking to a page know whether they are `current` or `section` (the current page is a sub page, or a nested item is active).
- **Breadcrumbs along a menu** – independent of the SiteTree.
- Templates are overridable in your theme, and you can pass any template name per call.
- Works with and without **Fluent**: one shared tree, translated texts.
- CMS texts in English, German, French, Italian, Dutch and Spanish.

## Why a `has_one` Link instead of extending `Link`?

A menu item *has* a link, it is not one: `Link` in silverstripe/linkfield is polymorphic (`SiteTreeLink`, `ExternalLink`, `FileLink`, …) and the link type is defined by the class. Extending `Link` would force one item class per link type and make nesting, images and CSS classes awkward. Instead `MenuItem` owns a `has_one` `Link`, edited with the regular `LinkField`. This way every link type – including custom ones you add to your project – works out of the box, and items without a link are possible.

As the visible text is the item's title, the field is configured with `setExcludeLinkTextField(true)`: the link modal only asks for the target (and "open in new window").

## CMS

After installation you will find a new section **Menus** in the CMS. Create a menu, save it, then add items. The items are shown as a tree: expand an item with the arrow to see and add its sub items. Drag items by the handle to sort them or to move them to another level. Remember to **publish** the menu – unpublished changes are only visible in the draft stage (`?stage=Stage`). Publishing the menu publishes all its items, links and images.

Access is granted to administrators and to all groups with the permission *Access to 'Menus' section*.

## Usage in templates

### Render a menu

```ss
$NavigationMenu('footer-menu')
```

renders the menu with the UKey `footer-menu` using the default template. If the menu does not exist (or is not published), nothing is rendered.

### Use another template

```ss
$NavigationMenu('footer-menu', 'FlatMenu')
```

The second argument is the name of a template. It is looked up in this order, the first existing template wins:

1. `templates/Menus/FlatMenu.ss` (your theme or app)
2. `templates/Clesson/Silverstripe/Menues/Menus/FlatMenu.ss` (theme or this module)
3. `templates/FlatMenu.ss`
4. the default template `templates/Clesson/Silverstripe/Menues/Models/Menu.ss`

The module ships the default (nested `<ul>` list) and `FlatMenu` (top level only, e.g. for footers). Put your own menu variants into `themes/<your-theme>/templates/Menus/`, e.g. `Menus/Dropdown.ss`, `Menus/Offcanvas.ss`.

The prefixes can be configured:

```yaml
Clesson\Silverstripe\Menues\Models\Menu:
  template_prefixes:
    - 'Navigation/'
```

### Override the default templates

Copy the files into your theme and adjust them:

- `templates/Clesson/Silverstripe/Menues/Models/Menu.ss` – the wrapper (`<nav>`)
- `templates/Clesson/Silverstripe/Menues/Includes/MenuItems.ss` – the recursive item list

### Full control in the page template

`$NavigationMenuData('key')` returns the menu object itself:

```ss
<% with $NavigationMenuData('main-menu') %>
    <ul class="nav">
        <% loop $Items %>
            <li class="nav__item nav__item--$LinkingMode $ExtraClasses">
                <a href="$URL"<% if $AltTitle %> title="$AltTitle.ATT"<% end_if %>>$Title</a>
                <% if $HasChildren %>
                    <ul>
                        <% loop $Children %><li><a href="$URL">$Title</a></li><% end_loop %>
                    </ul>
                <% end_if %>
            </li>
        <% end_loop %>
    </ul>
<% end_with %>
```

### Breadcrumbs

```ss
$NavigationMenuBreadcrumbs('main-menu')
$NavigationMenuBreadcrumbs('main-menu', 'MyBreadcrumbs')
```

renders the path to the current page **along the given menu** – not along the SiteTree. This matters when the menu is structured differently from the page tree (e.g. a page is placed under a heading without link, or several page trees are merged into one menu).

How the path is determined:

1. The menu item linking to the current page is looked up (the deepest one if the page is linked several times). The breadcrumbs are this item and its parent items.
2. If the current page is not in the menu, the item linking to its closest parent page is used and the current page is appended as last crumb (disable with `breadcrumbs_append_current_page: false`).
3. If neither the page nor one of its parents is in the menu, nothing is rendered – so you can fall back to the SiteTree breadcrumbs:

```ss
<% if $NavigationMenuBreadcrumbs('main-menu') %>
    $NavigationMenuBreadcrumbs('main-menu')
<% else %>
    $Breadcrumbs
<% end_if %>
```

The default template is `templates/Clesson/Silverstripe/Menues/Models/Menu_Breadcrumbs.ss`, a custom template name is resolved like for menus (`Menus/MyBreadcrumbs`, …). In your own templates you can also loop over `$NavigationMenuData('main-menu').Breadcrumbs`; every crumb has `$Title`, `$AltTitle`, `$URL`, `$IsCurrent`, `$Level` and `$MenuItem` (or `$Page` for the appended current page).

### Template variables

**Menu**

| Variable  | Description                          |
|-----------|--------------------------------------|
| `$Title`  | Name of the menu                     |
| `$UKey`   | Unique key                           |
| `$Items`  | Top level items (sorted)             |
| `$Breadcrumbs` | Path to the current page along this menu |

**MenuItem**

| Variable                | Description                                                              |
|-------------------------|--------------------------------------------------------------------------|
| `$Title`                | Title                                                                    |
| `$AltTitle`             | Alt title (for the `title` attribute)                                    |
| `$URL`                  | URL of the link, empty if no link is set                                 |
| `$OpenInNew`            | Whether the link should open in a new window                             |
| `$Link`                 | The `Link` object itself                                                 |
| `$Image`                | The image (`Image`), e.g. `$Image.ScaleMaxHeight(24)`                    |
| `$ExtraCssClass`        | Extra CSS class as entered                                               |
| `$ExtraClasses`         | Extra CSS classes, sanitised (invalid class names removed)               |
| `$Children`             | Sub items (sorted, from the `Hierarchy` extension)                       |
| `$HasChildren`          | Whether there are sub items                                              |
| `$Level`                | Depth, top level is `1`                                                  |
| `$LinkingMode`          | `current`, `section` or `link`                                           |
| `$IsCurrent`            | Links to the current page                                                |
| `$IsSection`            | Links to the current page or an ancestor, or a sub item is active        |

## Why `$NavigationMenu` and not `$Menu`?

`ContentController` already has a method `getMenu($level)` (used as `$Menu(1)` in many themes). Methods of the current page take precedence over global template variables, so `$Menu('footer-menu')` would never reach this module inside a page template. You can rename the global though, as long as it does not clash with a method on your pages/controllers:

```yaml
Clesson\Silverstripe\Menues\View\MenuTemplateProvider:
  template_global_name: 'Navigation'   # → $Navigation('key') and $NavigationData('key')
```

## Multilingual menus with Fluent

The module works without [Fluent](https://github.com/tractorcow/silverstripe-fluent). If Fluent is installed, it is integrated automatically (`_config/fluent.yml`):

- **One tree for all locales.** Nesting, sort order, link targets and images are shared. Page links automatically point to the page in the current locale.
- **Translated texts.** The item title and alt title as well as the menu name are translated per locale.
- **Visibility per locale.** An item is shown in a locale when it is localised (and published) in that locale or one of its fallback locales – Fluent's default `frontend_publish_required: fallback`. So you can leave single items out of a locale simply by not translating them. Menus themselves are always available.

Why one shared tree? Menus usually mirror the same site structure in every language, and maintaining the tree once avoids diverging menus. If a locale needs a completely different navigation, create a separate menu for it and pick it in the template, e.g. `$NavigationMenu('main-en')`.

Everything follows Fluent's configuration, so you can adjust it in your project, e.g. translate link targets and images, too, or require exact localisations:

```yaml
Clesson\Silverstripe\Menues\Models\MenuItem:
  translate:
    - Title
    - AltTitle
    - LinkID
    - ImageID
  frontend_publish_required: 'exact'
```

To select items per locale with checkboxes instead, add `TractorCow\Fluent\Extension\FluentFilteredExtension` to `MenuItem`. Note that items without any selected locale are then hidden everywhere.

## Upgrading from 1.0

In 1.0 nested items were stored without menu reference. Run `dev/build` after upgrading, it assigns the menu to all nested items. Templates need no changes.

## Configuration

```yaml
Clesson\Silverstripe\Menues\Models\MenuItem:
  upload_folder: 'Menus'
  allowed_image_extensions: [jpg, jpeg, png, gif, webp, avif]
```

```yaml
Clesson\Silverstripe\Menues\Models\Menu:
  max_nesting_level: 10                  # depth of the tree in the CMS
  breadcrumbs_append_current_page: true
```

## Caching

Menus are queried once per request and key. If you render large menus on every page, wrap them in a [partial cache](https://docs.silverstripe.org/en/developer_guides/performance/partial_caching/). Keep in mind that the active state (`$LinkingMode`) and the breadcrumbs depend on the current page, so include `$ID` of the page (and the locale, when using Fluent) in the cache key.

## Running the tests

Standalone in the module directory (in-memory SQLite):

```bash
composer install
vendor/bin/phpunit
```

Or from the root of a Silverstripe 6 project that requires this module:

```bash
vendor/bin/phpunit --bootstrap vendor/silverstripe/framework/tests/bootstrap.php vendor/clesson-de/silverstripe-menues/tests
```

## License

BSD-3-Clause, see [LICENSE](LICENSE).

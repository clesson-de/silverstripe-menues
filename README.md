# Silverstripe Menues

Manage any number of navigation menus in the CMS – nested to any depth, sortable on every level – and render them anywhere in your templates with a single global variable.

```ss
$NavigationMenu('footer-menu')
$NavigationMenu('main-menu', 'Dropdown')
```

## Requirements

- PHP 8.3+
- Silverstripe CMS 6 (`silverstripe/framework` ^6, `silverstripe/cms` ^6)
- [`silverstripe/linkfield`](https://github.com/silverstripe/silverstripe-linkfield) ^5
- [`symbiote/silverstripe-gridfieldextensions`](https://github.com/symbiote/silverstripe-gridfieldextensions) ^5

## Installation

```bash
composer require clesson-de/silverstripe-menues
```

Then run `dev/build?flush=1`.

## Features

- Any number of menus, each with a **name** and a unique key (**UKey**).
  The UKey is generated from the name if left empty and may contain letters, digits, `-` and `_`.
- Any number of **menu items** per menu, nested to any depth, sortable via drag & drop on every level.
- Each item has:

  | Field           | Required | Description                                                            |
  |-----------------|----------|------------------------------------------------------------------------|
  | Title           | yes      | Visible link text                                                      |
  | Alt title       | no       | Rendered as `title` attribute of the link                              |
  | Link            | no       | Any link type of silverstripe/linkfield (page, URL, file, email, phone, custom types). Items without link are rendered as label, e.g. as a dropdown parent |
  | Image           | no       | Optional image/icon                                                    |
  | Extra CSS class | no       | One or more additional CSS classes                                     |

- Draft/publish workflow: menus and items are versioned. Publishing a menu publishes all its items, links and images.
- Active state: items linking to a page know whether they are `current` or `section` (the current page is a sub page, or a nested item is active).
- Templates are overridable in your theme, and you can pass any template name per call.
- English and German translations.

## Why a `has_one` Link instead of extending `Link`?

A menu item *has* a link, it is not one: `Link` in silverstripe/linkfield is polymorphic (`SiteTreeLink`, `ExternalLink`, `FileLink`, …) and the link type is defined by the class. Extending `Link` would force one item class per link type and make nesting, images and CSS classes awkward. Instead `MenuItem` owns a `has_one` `Link`, edited with the regular `LinkField`. This way every link type – including custom ones you add to your project – works out of the box, and items without a link are possible.

## CMS

After installation you will find a new section **Menus** in the CMS. Create a menu, save it, then add items. Open an item to add sub items. Remember to **publish** the menu – unpublished changes are only visible in the draft stage (`?stage=Stage`).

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

### Template variables

**Menu**

| Variable  | Description                          |
|-----------|--------------------------------------|
| `$Title`  | Name of the menu                     |
| `$UKey`   | Unique key                           |
| `$Items`  | Top level items (sorted)             |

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
| `$Children`             | Sub items (sorted)                                                       |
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

## Configuration

```yaml
Clesson\Silverstripe\Menues\Models\MenuItem:
  upload_folder: 'Menus'
  allowed_image_extensions: [jpg, jpeg, png, gif, webp, avif]
```

## Caching

Menus are queried once per request and key. If you render large menus on every page, wrap them in a [partial cache](https://docs.silverstripe.org/en/developer_guides/performance/partial_caching/). Keep in mind that the active state (`$LinkingMode`) depends on the current page, so include `$ID` of the page in the cache key.

## Running the tests

From the root of a Silverstripe 6 project that requires this module:

```bash
vendor/bin/phpunit vendor/clesson-de/silverstripe-menues/tests
```

## License

BSD-3-Clause, see [LICENSE](LICENSE).

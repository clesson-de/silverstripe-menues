# Changelog

## 1.1.0

### Added
- Menu items use Silverstripe's `Hierarchy` extension. The menu form shows the items as an expandable tree
  (`GridFieldNestedForm`), drag & drop sorts items and moves them between levels.
- Breadcrumbs along a menu: `$NavigationMenuBreadcrumbs('ukey')` and `Menu::Breadcrumbs()`, independent of the SiteTree.
- Optional Fluent support (`tractorcow/silverstripe-fluent` ^8): one shared tree, translated titles; the module keeps
  working without Fluent.
- Config `Menu.max_nesting_level` and `Menu.breadcrumbs_append_current_page`.

### Changed
- The link modal no longer asks for a link text, the item title is the visible text.
- Every item stores its menu (`MenuID`), nested items included. `dev/build` migrates data from 1.0.
- `Menu::Items()` returns the top level items (unchanged for templates), all items are available via `Menu::AllItems()`.
- Duplicating a menu copies the whole item tree including links.
- CMS tree: no sorting/filter header (the order is manual), no image placeholder, page links show the page title.

## 1.0.0

- Initial release.

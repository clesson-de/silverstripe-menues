<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\View;

use Clesson\Silverstripe\Menues\Models\Menu;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Resettable;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Versioned\Versioned;
use SilverStripe\View\TemplateGlobalProvider;

/**
 * Provides the global template variables to render menus anywhere:
 *
 *   $NavigationMenu('footer-menu')               renders with the default template
 *   $NavigationMenu('footer-menu', 'FlatMenu')   renders with a custom template
 *   <% with $NavigationMenuData('footer-menu') %> ... <% end_with %>
 *   $NavigationMenuBreadcrumbs('main-menu')      breadcrumbs of the current page along a menu
 *
 * The variable names are configurable, see $template_global_name.
 * Note: "$Menu" cannot be used as name, ContentController::getMenu($level)
 * takes precedence over globals inside page templates.
 *
 * @package Clesson\Silverstripe\Menues
 * @subpackage View
 */
class MenuTemplateProvider implements TemplateGlobalProvider, Resettable
{
    use Configurable;

    /**
     * Name of the global that renders a menu. A second global with the suffix
     * "Data" returns the Menu object itself for custom loops.
     */
    private static string $template_global_name = 'NavigationMenu';

    /**
     * @var array<string, Menu|null> Menus already fetched during this request.
     */
    private static array $menus = [];

    /**
     * Registers the globals for the menu, its data and its breadcrumbs under the configured name.
     */
    public static function get_template_global_variables(): array
    {
        $name = (string) static::config()->get('template_global_name') ?: 'NavigationMenu';
        return [
            $name => [
                'method' => 'renderMenu',
                'casting' => 'HTMLFragment',
            ],
            $name . 'Data' => [
                'method' => 'getMenu',
            ],
            $name . 'Breadcrumbs' => [
                'method' => 'renderBreadcrumbs',
                'casting' => 'HTMLFragment',
            ],
        ];
    }

    /**
     * Render the menu with the given UKey. Returns an empty string if no such
     * menu exists (in the current stage), so templates never break.
     */
    public static function renderMenu(string $ukey = '', ?string $template = null): string
    {
        $menu = static::getMenu($ukey);
        if (!$menu) {
            return '';
        }
        $html = $menu->renderMenu($template);
        return $html instanceof DBHTMLText ? (string) $html->getValue() : (string) $html;
    }

    /**
     * Render the breadcrumbs of the current page along the menu with the
     * given UKey. Empty if the menu does not exist or does not contain the
     * current page (or one of its parents).
     */
    public static function renderBreadcrumbs(string $ukey = '', ?string $template = null): string
    {
        $menu = static::getMenu($ukey);
        if (!$menu || !$menu->Breadcrumbs()->exists()) {
            return '';
        }
        return (string) $menu->renderBreadcrumbs($template)->getValue();
    }

    /**
     * The menu with the given UKey or null.
     */
    public static function getMenu(string $ukey = ''): ?Menu
    {
        $key = Versioned::get_reading_mode() . '|' . static::currentLocale() . '|' . $ukey;
        if (!array_key_exists($key, self::$menus)) {
            self::$menus[$key] = Menu::getByUKey($ukey);
        }
        return self::$menus[$key];
    }

    /**
     * The locale the menu is rendered in (Fluent if installed, i18n otherwise).
     */
    public static function currentLocale(): string
    {
        $fluentState = 'TractorCow\\Fluent\\State\\FluentState';
        if (class_exists($fluentState)) {
            $locale = $fluentState::singleton()->getLocale();
            if ($locale) {
                return (string) $locale;
            }
        }
        return i18n::get_locale();
    }

    /**
     * Clears the fetched menus, so that no state leaks between requests and tests.
     */
    public static function reset(): void
    {
        self::$menus = [];
    }
}

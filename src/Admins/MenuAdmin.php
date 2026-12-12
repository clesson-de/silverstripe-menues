<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Admins;

use Clesson\Silverstripe\Menues\Models\Menu;
use SilverStripe\Admin\ModelAdmin;

/**
 * CMS section to manage navigation menus and their items.
 *
 * @package Clesson\Silverstripe\Menues
 * @subpackage Admins
 */
class MenuAdmin extends ModelAdmin
{
    private static string $url_segment = 'menus';

    private static string $menu_title = 'Menus';

    private static string $menu_icon_class = 'font-icon-list';

    private static float $menu_priority = -0.4;

    private static array $managed_models = [
        Menu::class,
    ];

    /**
     * Menus are edited as a whole, importing CSV makes no sense here.
     */
    public $showImportForm = false;
}

<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Models;

use Clesson\Silverstripe\Menues\Admins\MenuAdmin;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldFilterHeader;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Versioned\Versioned;
use SilverStripe\View\Parsers\URLSegmentFilter;
use SilverStripe\View\SSViewer;
use Symbiote\GridFieldExtensions\GridFieldNestedForm;
use Symbiote\GridFieldExtensions\GridFieldOrderableRows;
use Symbiote\GridFieldExtensions\GridFieldTitleHeader;

/**
 * A navigation menu, identified by a unique key (UKey).
 *
 * A menu holds any number of top level {@link MenuItem}s. Every item can
 * hold further items, so menus can be nested to any depth.
 *
 * Render a menu in any template via the global template variable:
 *   $NavigationMenu('footer-menu')
 *   $NavigationMenu('footer-menu', 'FlatMenu')
 *
 * @property string $Title
 * @property string $UKey
 * @method HasManyList<MenuItem> AllItems() All items of all levels
 * @mixin Versioned
 *
 * @package Clesson\Silverstripe\Menues
 * @subpackage Models
 */
class Menu extends DataObject
{
    /**
     * Allowed characters of a UKey.
     */
    public const string UKEY_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';

    private static string $table_name = 'ClessonMenues_Menu';

    private static string $singular_name = 'Menu';

    private static string $plural_name = 'Menus';

    private static array $db = [
        'Title' => 'Varchar(255)',
        'UKey' => 'Varchar(100)',
    ];

    private static array $has_many = [
        // Items of all levels, use Items() for the top level only.
        'AllItems' => MenuItem::class . '.Menu',
    ];

    // Publishing a menu publishes all its items (and their links and images).
    private static array $owns = [
        'AllItems',
    ];

    // Items are deleted and duplicated as a tree, see onBeforeDelete() and onAfterDuplicate().
    private static array $cascade_deletes = [];

    private static array $cascade_duplicates = [];

    /**
     * Max depth of the item tree in the CMS.
     */
    private static int $max_nesting_level = 10;

    /**
     * When the current page is not linked in the menu but one of its parent
     * pages is, the breadcrumbs end with the current page itself.
     */
    private static bool $breadcrumbs_append_current_page = true;

    /**
     * Breadcrumbs cache, keyed by the ID of the current page.
     *
     * @var array<int, ArrayList>
     */
    private array $breadcrumbsCache = [];

    private static array $extensions = [
        Versioned::class,
    ];

    private static array $indexes = [
        'UKey' => [
            'type' => 'unique',
            'columns' => ['UKey'],
        ],
    ];

    private static string $default_sort = 'Title ASC';

    private static array $summary_fields = [
        'Title',
        'UKey',
        'AllItems.Count',
    ];

    private static array $searchable_fields = [
        'Title',
        'UKey',
    ];

    /**
     * Prefixes used to resolve a custom template name, passed as second
     * argument to the template global (e.g. $NavigationMenu('main', 'Dropdown')).
     * The template name is appended to every prefix and the first existing
     * template wins. If none exists, the default template of this class is used.
     */
    private static array $template_prefixes = [
        'Menus/',
        'Clesson/Silverstripe/Menues/Menus/',
    ];

    /**
     * Find a menu by its unique key in the current reading stage.
     */
    public static function getByUKey(string $ukey): ?static
    {
        $ukey = trim($ukey);
        if ($ukey === '') {
            return null;
        }
        /** @var static|null $menu */
        $menu = static::get()->filter('UKey', $ukey)->first();
        return $menu;
    }

    /**
     * Translated labels for the fields, the item tree and the item count column.
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.TITLE', 'Name');
        $labels['UKey'] = _t(__CLASS__ . '.UKEY', 'Unique key (UKey)');
        $labels['Items'] = _t(__CLASS__ . '.ITEMS', 'Menu items');
        $labels['AllItems.Count'] = $labels['Items'];
        return $labels;
    }

    /**
     * Edit form with the menu fields and, once the menu is saved, the sortable item tree.
     */
    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields): void {
            $fields->removeByName(['Items', 'AllItems']);

            /** @var TextField|null $ukeyField */
            $ukeyField = $fields->dataFieldByName('UKey');
            $ukeyField?->setDescription(_t(
                __CLASS__ . '.UKEY_DESCRIPTION',
                'Unique key used in templates, e.g. <code>$NavigationMenu(\'{ukey}\')</code>. '
                . 'Allowed: letters, digits, "-" and "_". Generated from the name if left empty.',
                ['ukey' => $this->UKey ?: 'footer-menu']
            ));

            if (!$this->isInDB()) {
                $fields->addFieldToTab('Root.Main', LiteralField::create(
                    'ItemsNotice',
                    '<p class="alert alert-info">'
                    . _t(__CLASS__ . '.SAVE_FIRST', 'Save the menu first to add menu items.')
                    . '</p>'
                ));
                return;
            }

            // Tree view: every item can be expanded to show (and add) its sub items,
            // drag & drop sorts within a level and moves items between levels.
            $config = GridFieldConfig_RecordEditor::create(50);
            // The order is defined manually, sorting or filtering would break the tree.
            $config->removeComponentsByType([GridFieldSortableHeader::class, GridFieldFilterHeader::class]);
            $config->addComponent(GridFieldTitleHeader::create(), GridFieldDataColumns::class);
            $config->addComponent(GridFieldOrderableRows::create('Sort'));
            $config->addComponent(
                GridFieldNestedForm::create()
                    ->setRelationName('Children')
                    ->setMaxNestingLevel((int) static::config()->get('max_nesting_level')),
                GridFieldOrderableRows::class
            );
            $fields->addFieldToTab('Root.Main', GridField::create(
                'Items',
                $this->fieldLabel('Items'),
                $this->Items(),
                $config
            ));
        });

        return parent::getCMSFields();
    }

    /**
     * Requires a name and a UKey that is well-formed and not used by another menu.
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (trim((string) $this->Title) === '') {
            $result->addFieldError('Title', _t(__CLASS__ . '.TITLE_REQUIRED', 'Please enter a name.'));
        }

        $ukey = trim((string) $this->UKey);
        if ($ukey !== '') {
            if (!preg_match(self::UKEY_PATTERN, $ukey)) {
                $result->addFieldError('UKey', _t(
                    __CLASS__ . '.UKEY_INVALID',
                    'The key may only contain letters, digits, "-" and "_" and must start with a letter or digit.'
                ));
            } elseif ($this->ukeyExists($ukey)) {
                $result->addFieldError('UKey', _t(
                    __CLASS__ . '.UKEY_NOT_UNIQUE',
                    'The key "{ukey}" is already used by another menu.',
                    ['ukey' => $ukey]
                ));
            }
        }

        return $result;
    }

    /**
     * Top level items of this menu, sorted. New items added to this list
     * get the MenuID automatically.
     *
     * @return HasManyList<MenuItem>
     */
    public function Items(): HasManyList
    {
        return $this->AllItems()->filter('ParentID', 0);
    }

    /**
     * Generates the UKey from the name if it was left empty.
     */
    protected function onBeforeWrite(): void
    {
        $this->UKey = trim((string) $this->UKey);
        if ($this->UKey === '') {
            $this->UKey = $this->generateUniqueUKey((string) $this->Title);
        }
        parent::onBeforeWrite();
    }

    /**
     * A duplicate must not share the key of the original.
     */
    public function onBeforeDuplicate($original, $doWrite = true, $relations = null): void
    {
        $this->UKey = '';
    }

    /**
     * Never copy AllItems as flat list (Versioned adds owned has_many
     * relations automatically), the tree is copied in onAfterDuplicate().
     */
    protected function duplicateRelations($sourceObject, $destinationObject, $relations): void
    {
        $relations = array_values(array_diff((array) $relations, ['AllItems']));
        if ($relations) {
            parent::duplicateRelations($sourceObject, $destinationObject, $relations);
        }
    }

    /**
     * Copy the item tree of the original menu, keeping the nesting.
     */
    public function onAfterDuplicate($original, $doWrite = true, $relations = null): void
    {
        if (!$doWrite || !$original instanceof Menu || !$this->isInDB()) {
            return;
        }
        foreach ($original->Items() as $item) {
            $this->duplicateItemTree($item, 0);
        }
    }

    /**
     * Deleting a menu deletes its item tree in the same stage (also covers
     * archiving with Versioned).
     */
    protected function onBeforeDelete(): void
    {
        parent::onBeforeDelete();
        if ($this->ID) {
            // Top level items only, each one deletes its own sub items.
            foreach ($this->Items()->toArray() as $item) {
                $item->delete();
            }
        }
    }

    /**
     * Render this menu. When a template name is given, it is looked up via
     * the configured template prefixes first; the default template of this
     * class is always the fallback.
     */
    public function renderMenu(?string $template = null): DBHTMLText
    {
        return $this->renderWith($this->getMenuTemplates($template));
    }

    /**
     * Render the breadcrumbs of the current page along this menu.
     * Default template: Clesson/Silverstripe/Menues/Models/Menu_Breadcrumbs.ss
     */
    public function renderBreadcrumbs(?string $template = null): DBHTMLText
    {
        return $this->renderWith($this->getMenuTemplates($template, '_Breadcrumbs'));
    }

    /**
     * The path to the current page along this menu (not along the SiteTree).
     *
     * The menu item linking to the current page is looked up first (the
     * deepest one, if the page is linked several times). If there is none,
     * the item linking to the closest parent page is used and the current
     * page is appended (see $breadcrumbs_append_current_page). If the
     * current page is not covered by the menu at all, the list is empty.
     *
     * Each crumb provides: Title, AltTitle, URL, IsCurrent, Level and either
     * MenuItem or Page.
     *
     * @return ArrayList<ArrayData>
     */
    public function Breadcrumbs(): ArrayList
    {
        $current = MenuItem::currentPage();
        $cacheKey = $current ? (int) $current->ID : 0;
        if (isset($this->breadcrumbsCache[$cacheKey])) {
            return $this->breadcrumbsCache[$cacheKey];
        }

        $crumbs = ArrayList::create();
        $this->breadcrumbsCache[$cacheKey] = $crumbs;
        if (!$current) {
            return $crumbs;
        }

        // Page ID => deepest menu item linking to it
        $itemsByPage = [];
        foreach ($this->AllItems() as $item) {
            $page = $item->getLinkedPage();
            if (!$page) {
                continue;
            }
            $pageID = (int) $page->ID;
            if (!isset($itemsByPage[$pageID]) || $item->getLevel() > $itemsByPage[$pageID]->getLevel()) {
                $itemsByPage[$pageID] = $item;
            }
        }

        // The current page, or its closest parent page, linked in this menu
        $match = null;
        $page = $current;
        $guard = 0;
        while ($page && $page->exists() && $guard++ < 100) {
            if (isset($itemsByPage[(int) $page->ID])) {
                $match = $itemsByPage[(int) $page->ID];
                break;
            }
            $page = $page->ParentID ? $page->Parent() : null;
        }
        if (!$match) {
            return $crumbs;
        }
        $isExact = (int) $page->ID === (int) $current->ID;

        $chain = array_reverse($match->getAncestors(true)->toArray());
        foreach ($chain as $item) {
            $crumbs->push(ArrayData::create([
                'Title' => $item->Title,
                'AltTitle' => $item->AltTitle,
                'URL' => $item->getURL(),
                'IsCurrent' => false,
                'Level' => $item->getLevel(),
                'MenuItem' => $item,
            ]));
        }

        if ($isExact) {
            $crumbs->last()->setField('IsCurrent', true);
        } elseif (static::config()->get('breadcrumbs_append_current_page')) {
            $crumbs->push(ArrayData::create([
                'Title' => $current->MenuTitle ?: $current->Title,
                'AltTitle' => '',
                'URL' => $current->Link(),
                'IsCurrent' => true,
                'Level' => count($chain) + 1,
                'Page' => $current,
            ]));
        }

        $this->extend('updateBreadcrumbs', $crumbs, $current);

        return $crumbs;
    }

    /**
     * Candidate templates, most specific first.
     *
     * @return string[]
     */
    public function getMenuTemplates(?string $template = null, string $suffix = ''): array
    {
        $templates = [];
        $template = trim((string) $template);
        // Only allow sane template names, never path traversal.
        $template = str_replace('\\', '/', $template);
        if ($template !== '' && preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $template)) {
            foreach ((array) static::config()->get('template_prefixes') as $prefix) {
                $templates[] = $prefix . $template;
            }
            $templates[] = $template;
        }

        $defaults = SSViewer::get_templates_by_class(static::class, $suffix, DataObject::class);
        $templates = array_merge($templates, $defaults);

        $this->extend('updateMenuTemplates', $templates, $template, $suffix);

        // Candidates may be strings or arrays (e.g. ['type' => 'Includes', ...]).
        $unique = [];
        foreach ($templates as $candidate) {
            $unique[is_array($candidate) ? serialize($candidate) : $candidate] = $candidate;
        }
        return array_values($unique);
    }

    /**
     * Renders the menu with the default template when the object itself is output in a template.
     */
    public function forTemplate(): string
    {
        return (string) $this->renderMenu()->getValue();
    }

    /**
     * Menus are public navigation: everyone may view them unless an extension decides otherwise.
     */
    public function canView($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        if ($result !== null) {
            return $result;
        }
        // Menus are public navigation, editors see drafts through the admin.
        return true;
    }

    /**
     * Administrators and members with access to the menu section may edit menus, extensions can change this.
     */
    public function canEdit($member = null): bool
    {
        return $this->checkManagePermission(__FUNCTION__, $member);
    }

    /**
     * Administrators and members with access to the menu section may delete menus, extensions can change this.
     */
    public function canDelete($member = null): bool
    {
        return $this->checkManagePermission(__FUNCTION__, $member);
    }

    /**
     * Administrators and members with access to the menu section may create menus, extensions can change this.
     */
    public function canCreate($member = null, $context = []): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member, $context);
        if ($result !== null) {
            return $result;
        }
        return static::canManage($member);
    }

    /**
     * Whether the member may manage menus (and their items) in the CMS.
     */
    public static function canManage(Member|int|null $member = null): bool
    {
        return Permission::checkMember($member, ['ADMIN', 'CMS_ACCESS_' . MenuAdmin::class]);
    }

    /**
     * Asks the extensions first and falls back to the permission to manage menus.
     */
    private function checkManagePermission(string $method, Member|int|null $member): bool
    {
        $result = $this->extendedCan($method, $member);
        if ($result !== null) {
            return $result;
        }
        return static::canManage($member);
    }

    /**
     * Copies an item with all its nested items into this menu, below the given parent item.
     */
    private function duplicateItemTree(MenuItem $item, int $parentID): void
    {
        $children = $item->stageChildren(true)->toArray();
        // duplicate() copies the Link as well (cascade_duplicates).
        $copy = $item->duplicate();
        $copy->MenuID = $this->ID;
        $copy->ParentID = $parentID;
        $copy->write();
        foreach ($children as $child) {
            $this->duplicateItemTree($child, (int) $copy->ID);
        }
    }

    /**
     * Whether another menu already uses the key.
     */
    private function ukeyExists(string $ukey): bool
    {
        // Check both stages, a key must stay unique even for unpublished menus.
        return Versioned::withVersionedMode(function () use ($ukey): bool {
            Versioned::set_stage(Versioned::DRAFT);
            $list = static::get()->filter('UKey', $ukey);
            if ($this->isInDB()) {
                $list = $list->exclude('ID', $this->ID);
            }
            return $list->exists();
        });
    }

    /**
     * Derives an unused key from the name, a number is appended if the key is already taken.
     */
    private function generateUniqueUKey(string $title): string
    {
        $base = URLSegmentFilter::create()->filter($title);
        $base = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $base), '-_');
        if ($base === '') {
            $base = 'menu';
        }

        $ukey = $base;
        $i = 2;
        while ($this->ukeyExists($ukey)) {
            $ukey = $base . '-' . $i++;
        }
        return $ukey;
    }
}

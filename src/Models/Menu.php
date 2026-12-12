<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Models;

use Clesson\Silverstripe\Menues\Admins\MenuAdmin;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Security\Member;
use SilverStripe\Security\Permission;
use SilverStripe\Versioned\Versioned;
use SilverStripe\View\Parsers\URLSegmentFilter;
use SilverStripe\View\SSViewer;
use Symbiote\GridFieldExtensions\GridFieldOrderableRows;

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
 * @method HasManyList<MenuItem> Items()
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
        'Items' => MenuItem::class . '.Menu',
    ];

    private static array $owns = [
        'Items',
    ];

    private static array $cascade_deletes = [
        'Items',
    ];

    private static array $cascade_duplicates = [
        'Items',
    ];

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
        'Items.Count',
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

    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.db_Title', 'Name');
        $labels['UKey'] = _t(__CLASS__ . '.db_UKey', 'Unique key (UKey)');
        $labels['Items'] = _t(__CLASS__ . '.has_many_Items', 'Menu items');
        $labels['Items.Count'] = _t(__CLASS__ . '.ITEMS_COUNT', 'Top level items');
        return $labels;
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields): void {
            $fields->removeByName(['Items']);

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

            $config = GridFieldConfig_RecordEditor::create(50);
            $config->addComponent(GridFieldOrderableRows::create('Sort'));
            $fields->addFieldToTab('Root.Main', GridField::create(
                'Items',
                $this->fieldLabel('Items'),
                $this->Items(),
                $config
            ));
        });

        return parent::getCMSFields();
    }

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
     * Render this menu. When a template name is given, it is looked up via
     * the configured template prefixes first; the default template of this
     * class is always the fallback.
     */
    public function renderMenu(?string $template = null): DBHTMLText
    {
        return $this->renderWith($this->getMenuTemplates($template));
    }

    /**
     * Candidate templates, most specific first.
     *
     * @return string[]
     */
    public function getMenuTemplates(?string $template = null): array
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

        $defaults = SSViewer::get_templates_by_class(static::class, '', DataObject::class);
        $templates = array_merge($templates, $defaults);

        $this->extend('updateMenuTemplates', $templates, $template);

        // Candidates may be strings or arrays (e.g. ['type' => 'Includes', ...]).
        $unique = [];
        foreach ($templates as $candidate) {
            $unique[is_array($candidate) ? serialize($candidate) : $candidate] = $candidate;
        }
        return array_values($unique);
    }

    public function forTemplate(): string
    {
        return (string) $this->renderMenu()->getValue();
    }

    public function canView($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        if ($result !== null) {
            return $result;
        }
        // Menus are public navigation, editors see drafts through the admin.
        return true;
    }

    public function canEdit($member = null): bool
    {
        return $this->checkManagePermission(__FUNCTION__, $member);
    }

    public function canDelete($member = null): bool
    {
        return $this->checkManagePermission(__FUNCTION__, $member);
    }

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

    private function checkManagePermission(string $method, Member|int|null $member): bool
    {
        $result = $this->extendedCan($method, $member);
        if ($result !== null) {
            return $result;
        }
        return static::canManage($member);
    }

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

<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Models;

use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Image;
use SilverStripe\CMS\Controllers\ContentController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Director;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldConfig_RecordEditor;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\TextField;
use SilverStripe\LinkField\Form\LinkField;
use SilverStripe\LinkField\Models\Link;
use SilverStripe\LinkField\Models\SiteTreeLink;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\HasManyList;
use SilverStripe\Versioned\Versioned;
use Symbiote\GridFieldExtensions\GridFieldOrderableRows;

/**
 * A single entry of a navigation {@link Menu}.
 *
 * Top level items belong to a menu (MenuID), nested items belong to their
 * parent item (ParentID). Items are sortable on every level.
 *
 * The link target is stored in a {@link Link} of silverstripe/linkfield, so
 * every link type (page, URL, file, email, phone, custom types) is supported.
 *
 * @property string $Title
 * @property string $AltTitle
 * @property string $ExtraCssClass
 * @property int $Sort
 * @property int $MenuID
 * @property int $ParentID
 * @property int $LinkID
 * @property int $ImageID
 * @method Menu Menu()
 * @method MenuItem Parent()
 * @method Link Link()
 * @method Image Image()
 * @method HasManyList<MenuItem> Children()
 * @mixin Versioned
 *
 * @package Clesson\Silverstripe\Menues
 * @subpackage Models
 */
class MenuItem extends DataObject
{
    private static string $table_name = 'ClessonMenues_MenuItem';

    private static string $singular_name = 'Menu item';

    private static string $plural_name = 'Menu items';

    private static array $db = [
        'Title' => 'Varchar(255)',
        'AltTitle' => 'Varchar(255)',
        'ExtraCssClass' => 'Varchar(255)',
        'Sort' => 'Int',
    ];

    private static array $has_one = [
        'Menu' => Menu::class,
        'Parent' => MenuItem::class,
        'Link' => Link::class,
        'Image' => Image::class,
    ];

    private static array $has_many = [
        'Children' => MenuItem::class . '.Parent',
    ];

    private static array $owns = [
        'Children',
        'Link',
        'Image',
    ];

    private static array $cascade_deletes = [
        'Children',
        'Link',
    ];

    private static array $cascade_duplicates = [
        'Children',
        'Link',
    ];

    private static array $extensions = [
        Versioned::class,
    ];

    private static string $default_sort = 'Sort ASC';

    private static array $summary_fields = [
        'Image.CMSThumbnail',
        'Title',
        'LinkSummary',
        'Children.Count',
    ];

    private static array $casting = [
        'URL' => 'Varchar',
        'LinkingMode' => 'Varchar',
        'LinkSummary' => 'Varchar',
        'ExtraClasses' => 'Varchar',
    ];

    /**
     * Folder for images uploaded through the CMS.
     */
    private static string $upload_folder = 'Menus';

    /**
     * Allowed file extensions for the image upload.
     */
    private static array $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * Per instance cache for the current/section state.
     */
    private ?bool $isCurrentCache = null;

    private ?bool $isSectionCache = null;

    private ?int $levelCache = null;

    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.db_Title', 'Title');
        $labels['AltTitle'] = _t(__CLASS__ . '.db_AltTitle', 'Alt title');
        $labels['ExtraCssClass'] = _t(__CLASS__ . '.db_ExtraCssClass', 'Extra CSS class');
        $labels['Link'] = _t(__CLASS__ . '.has_one_Link', 'Link');
        $labels['Image'] = _t(__CLASS__ . '.has_one_Image', 'Image');
        $labels['Children'] = _t(__CLASS__ . '.has_many_Children', 'Sub items');
        $labels['Image.CMSThumbnail'] = $labels['Image'];
        $labels['LinkSummary'] = $labels['Link'];
        $labels['Children.Count'] = _t(__CLASS__ . '.CHILDREN_COUNT', 'Sub items');
        return $labels;
    }

    public function getCMSFields(): FieldList
    {
        $this->beforeUpdateCMSFields(function (FieldList $fields): void {
            $fields->removeByName([
                'Sort', 'MenuID', 'ParentID', 'Menu', 'Parent',
                'Link', 'LinkID', 'Image', 'ImageID', 'Children',
            ]);

            /** @var TextField|null $altTitle */
            $altTitle = $fields->dataFieldByName('AltTitle');
            $altTitle?->setDescription(_t(
                __CLASS__ . '.ALT_TITLE_DESCRIPTION',
                'Rendered as title attribute of the link (shown as tooltip).'
            ));

            /** @var TextField|null $cssClass */
            $cssClass = $fields->dataFieldByName('ExtraCssClass');
            $cssClass?->setDescription(_t(
                __CLASS__ . '.EXTRA_CSS_CLASS_DESCRIPTION',
                'Optional, one or more CSS classes separated by spaces.'
            ));

            $fields->insertAfter('AltTitle', LinkField::create('Link', $this->fieldLabel('Link')));

            $upload = UploadField::create('Image', $this->fieldLabel('Image'))
                ->setFolderName((string) static::config()->get('upload_folder'))
                ->setAllowedExtensions((array) static::config()->get('allowed_image_extensions'))
                ->setAllowedMaxFileNumber(1);
            $fields->insertAfter('Link', $upload);

            if (!$this->isInDB()) {
                $fields->addFieldToTab('Root.Main', LiteralField::create(
                    'ChildrenNotice',
                    '<p class="alert alert-info">'
                    . _t(__CLASS__ . '.SAVE_FIRST', 'Save this item first to add sub items.')
                    . '</p>'
                ));
                return;
            }

            $config = GridFieldConfig_RecordEditor::create(50);
            $config->addComponent(GridFieldOrderableRows::create('Sort'));
            $fields->addFieldToTab('Root.Main', GridField::create(
                'Children',
                $this->fieldLabel('Children'),
                $this->Children(),
                $config
            ));
        });

        return parent::getCMSFields();
    }

    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (trim((string) $this->Title) === '') {
            $result->addFieldError('Title', _t(__CLASS__ . '.TITLE_REQUIRED', 'Please enter a title.'));
        }

        if ($this->ParentID && $this->isInDB() && $this->isAncestorOrSelf((int) $this->ParentID)) {
            $result->addFieldError('ParentID', _t(
                __CLASS__ . '.PARENT_LOOP',
                'A menu item cannot be nested inside itself.'
            ));
        }

        return $result;
    }

    protected function onBeforeWrite(): void
    {
        // A nested item belongs to its parent only, never to a menu directly.
        if ($this->ParentID) {
            $this->MenuID = 0;
        }
        if (!$this->Sort) {
            $siblings = MenuItem::get()->filter($this->ParentID
                ? ['ParentID' => $this->ParentID]
                : ['MenuID' => $this->MenuID, 'ParentID' => 0]);
            $this->Sort = (int) $siblings->max('Sort') + 1;
        }
        $this->ExtraCssClass = trim((string) preg_replace('/\s+/', ' ', (string) $this->ExtraCssClass));
        parent::onBeforeWrite();
    }

    /**
     * The menu this item belongs to, regardless of its depth.
     */
    public function getRootMenu(): ?Menu
    {
        $item = $this;
        $guard = 0;
        while ($item && $item->ParentID && $guard++ < 100) {
            $item = $item->Parent();
        }
        $menu = $item?->MenuID ? $item->Menu() : null;
        return $menu && $menu->exists() ? $menu : null;
    }

    /**
     * Depth of this item, top level items have level 1.
     */
    public function getLevel(): int
    {
        if ($this->levelCache === null) {
            $level = 1;
            $item = $this;
            while ($item->ParentID && $level < 100) {
                $item = $item->Parent();
                $level++;
            }
            $this->levelCache = $level;
        }
        return $this->levelCache;
    }

    /**
     * The link if one is set and points somewhere.
     */
    public function getLinkObject(): ?Link
    {
        if (!$this->LinkID) {
            return null;
        }
        $link = $this->Link();
        return $link && $link->exists() ? $link : null;
    }

    /**
     * URL of the link, empty string if there is no link.
     */
    public function getURL(): string
    {
        return (string) $this->getLinkObject()?->getURL();
    }

    /**
     * Whether the link should be opened in a new window.
     */
    public function getOpenInNew(): bool
    {
        return (bool) $this->getLinkObject()?->OpenInNew;
    }

    public function getHasChildren(): bool
    {
        return $this->Children()->exists();
    }

    /**
     * The page this item links to, if it is a page link.
     */
    public function getLinkedPage(): ?SiteTree
    {
        $link = $this->getLinkObject();
        if (!$link instanceof SiteTreeLink || !$link->PageID) {
            return null;
        }
        $page = $link->Page();
        return $page && $page->exists() ? $page : null;
    }

    /**
     * True if this item links to the page currently being viewed.
     */
    public function isCurrent(): bool
    {
        if ($this->isCurrentCache === null) {
            $current = static::currentPage();
            $page = $this->getLinkedPage();
            $this->isCurrentCache = $current && $page && (int) $current->ID === (int) $page->ID;
        }
        return $this->isCurrentCache;
    }

    /**
     * True if this item or any nested item links to the current page or one
     * of its ancestors.
     */
    public function isSection(): bool
    {
        if ($this->isSectionCache === null) {
            $this->isSectionCache = $this->computeIsSection();
        }
        return $this->isSectionCache;
    }

    /**
     * "current", "section" or "link" – same semantics as SiteTree::LinkingMode().
     */
    public function getLinkingMode(): string
    {
        if ($this->isCurrent()) {
            return 'current';
        }
        return $this->isSection() ? 'section' : 'link';
    }

    /**
     * Short description of the link target for the CMS GridField.
     */
    public function getLinkSummary(): string
    {
        $link = $this->getLinkObject();
        if (!$link) {
            return '';
        }
        $description = $link->getDescription();
        return $description !== '' ? $description : $link->getURL();
    }

    /**
     * Extra CSS classes, split into single, safe class names.
     */
    public function getExtraClasses(): string
    {
        $classes = preg_split('/\s+/', (string) $this->ExtraCssClass, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $classes = array_filter($classes, fn (string $class): bool => (bool) preg_match('/^-?[_a-zA-Z][_a-zA-Z0-9-]*$/', $class));
        return implode(' ', $classes);
    }

    public function canView($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? true;
    }

    public function canEdit($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? Menu::canManage($member);
    }

    public function canDelete($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? Menu::canManage($member);
    }

    public function canCreate($member = null, $context = []): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member, $context);
        return $result ?? Menu::canManage($member);
    }

    /**
     * The page currently being rendered, if any.
     */
    protected static function currentPage(): ?SiteTree
    {
        $current = Director::get_current_page();
        if ($current instanceof ContentController) {
            $current = $current->data();
        }
        return $current instanceof SiteTree && $current->exists() ? $current : null;
    }

    private function computeIsSection(): bool
    {
        if ($this->isCurrent()) {
            return true;
        }

        $current = static::currentPage();
        $page = $this->getLinkedPage();
        if ($current && $page) {
            $ancestor = $current;
            $guard = 0;
            while ($ancestor && $ancestor->exists() && $guard++ < 100) {
                if ((int) $ancestor->ID === (int) $page->ID) {
                    return true;
                }
                $ancestor = $ancestor->ParentID ? $ancestor->Parent() : null;
            }
        }

        if (!$current) {
            return false;
        }
        foreach ($this->Children() as $child) {
            if ($child->isSection()) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the given item ID is this item or one of its descendants
     * (which would create a loop if used as parent).
     */
    private function isAncestorOrSelf(int $parentID): bool
    {
        $item = MenuItem::get()->byID($parentID);
        $guard = 0;
        while ($item && $guard++ < 100) {
            if ((int) $item->ID === (int) $this->ID) {
                return true;
            }
            $item = $item->ParentID ? MenuItem::get()->byID($item->ParentID) : null;
        }
        return false;
    }
}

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
use SilverStripe\Forms\TextField;
use SilverStripe\LinkField\Form\LinkField;
use SilverStripe\LinkField\Models\Link;
use SilverStripe\LinkField\Models\SiteTreeLink;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\Hierarchy\Hierarchy;
use SilverStripe\Versioned\Versioned;

/**
 * A single entry of a navigation {@link Menu}.
 *
 * Every item belongs to a menu (MenuID). Nesting is provided by the
 * {@link Hierarchy} extension (ParentID, Children()), top level items have
 * ParentID 0. Items are sortable on every level and can be moved between
 * levels in the CMS tree (GridFieldNestedForm).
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
 * @mixin Versioned
 * @mixin Hierarchy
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
        // "Parent" is added by the Hierarchy extension
        'Link' => Link::class,
        'Image' => Image::class,
    ];

    private static array $owns = [
        'Link',
        'Image',
    ];

    // Nested items are deleted in onBeforeDelete(), see there.
    private static array $cascade_deletes = [
        'Link',
    ];

    private static array $cascade_duplicates = [
        'Link',
    ];

    private static array $extensions = [
        Hierarchy::class,
        Versioned::class,
    ];

    private static string $default_sort = 'Sort ASC';

    private static array $summary_fields = [
        'ImageThumbnail',
        'Title',
        'LinkSummary',
        'Children.Count',
    ];

    private static array $casting = [
        'URL' => 'Varchar',
        'LinkingMode' => 'Varchar',
        'LinkSummary' => 'Varchar',
        'ExtraClasses' => 'Varchar',
        'ImageThumbnail' => 'HTMLFragment',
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

    /**
     * Translated labels for the fields, the relations and the summary columns.
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.TITLE', 'Title');
        $labels['AltTitle'] = _t(__CLASS__ . '.ALT_TITLE', 'Alt title');
        $labels['ExtraCssClass'] = _t(__CLASS__ . '.EXTRA_CSS_CLASS', 'Extra CSS class');
        $labels['Link'] = _t(__CLASS__ . '.LINK', 'Link');
        $labels['Image'] = _t(__CLASS__ . '.IMAGE', 'Image');
        $labels['Children'] = _t(__CLASS__ . '.CHILDREN', 'Sub items');
        $labels['ImageThumbnail'] = $labels['Image'];
        $labels['LinkSummary'] = $labels['Link'];
        $labels['Children.Count'] = _t(__CLASS__ . '.CHILDREN_COUNT', 'Sub items');
        return $labels;
    }

    /**
     * Edit form of a single item, sorting and nesting are done in the tree of the menu.
     */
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

            // The visible text is the item's Title, so the link text of the link modal is not needed.
            $fields->insertAfter(
                'AltTitle',
                LinkField::create('Link', $this->fieldLabel('Link'))->setExcludeLinkTextField(true)
            );

            $upload = UploadField::create('Image', $this->fieldLabel('Image'))
                ->setFolderName((string) static::config()->get('upload_folder'))
                ->setAllowedExtensions((array) static::config()->get('allowed_image_extensions'))
                ->setAllowedMaxFileNumber(1);
            $fields->insertAfter('Link', $upload);
        });

        return parent::getCMSFields();
    }

    /**
     * Requires a title and a menu, given directly or through the parent item.
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (trim((string) $this->Title) === '') {
            $result->addFieldError('Title', _t(__CLASS__ . '.TITLE_REQUIRED', 'Please enter a title.'));
        }

        // Loops (an item nested inside itself) are rejected by Hierarchy::updateValidate().
        if (!$this->MenuID && !$this->ParentID) {
            $result->addError(_t(__CLASS__ . '.MENU_REQUIRED', 'A menu item must belong to a menu.'));
        }

        return $result;
    }

    /**
     * Inherits the menu of the parent item, appends new items at the end and normalises the CSS classes.
     */
    protected function onBeforeWrite(): void
    {
        // Nested items always belong to the menu of their parent.
        if ($this->ParentID) {
            $parent = MenuItem::get()->byID($this->ParentID);
            if ($parent) {
                $this->MenuID = (int) $parent->MenuID;
            }
        }
        if (!$this->Sort) {
            $siblings = MenuItem::get()->filter([
                'MenuID' => (int) $this->MenuID,
                'ParentID' => (int) $this->ParentID,
            ]);
            $this->Sort = (int) $siblings->max('Sort') + 1;
        }
        $this->ExtraCssClass = trim((string) preg_replace('/\s+/', ' ', (string) $this->ExtraCssClass));
        parent::onBeforeWrite();
    }

    /**
     * Migration from 1.0.0: nested items had no MenuID. Inherit it from the
     * parent item, level by level, in the draft and the live table.
     */
    public function requireDefaultRecords(): void
    {
        parent::requireDefaultRecords();

        $baseTable = static::getSchema()->tableName(static::class);
        $updated = 0;
        foreach ([$baseTable, $baseTable . '_Live'] as $table) {
            if (!DB::get_schema()->hasTable($table)) {
                continue;
            }
            for ($level = 0; $level < 100; $level++) {
                // Fetch first, MySQL cannot update a table using a subquery on itself.
                $pairs = DB::query(
                    "SELECT \"child\".\"ID\", \"parent\".\"MenuID\""
                    . " FROM \"$table\" AS \"child\""
                    . " INNER JOIN \"$table\" AS \"parent\" ON \"parent\".\"ID\" = \"child\".\"ParentID\""
                    . " WHERE \"child\".\"ParentID\" > 0 AND \"child\".\"MenuID\" = 0 AND \"parent\".\"MenuID\" > 0"
                )->map();
                if (!$pairs) {
                    break;
                }
                foreach ($pairs as $id => $menuID) {
                    DB::prepared_query(
                        "UPDATE \"$table\" SET \"MenuID\" = ? WHERE \"ID\" = ?",
                        [(int) $menuID, (int) $id]
                    );
                    $updated++;
                }
            }
        }
        if ($updated) {
            DB::alteration_message("Assigned the menu to $updated nested menu item(s)", 'changed');
        }
    }

    /**
     * Keep the MenuID of nested items in sync when an item is moved to
     * another menu.
     */
    protected function onAfterWrite(): void
    {
        parent::onAfterWrite();
        if ($this->isChanged('MenuID', DataObject::CHANGE_VALUE)) {
            foreach ($this->stageChildren(true) as $child) {
                if ((int) $child->MenuID !== (int) $this->MenuID) {
                    $child->MenuID = $this->MenuID;
                    $child->write();
                }
            }
        }
    }

    /**
     * Deleting an item deletes its nested items in the same stage, so no
     * orphans are left behind (this also covers archiving with Versioned).
     */
    protected function onBeforeDelete(): void
    {
        parent::onBeforeDelete();
        if ($this->ID) {
            foreach ($this->stageChildren(true) as $child) {
                $child->delete();
            }
        }
    }

    /**
     * The menu this item belongs to, regardless of its depth.
     */
    public function getRootMenu(): ?Menu
    {
        $menu = $this->MenuID ? $this->Menu() : null;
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

    /**
     * Whether the item has visible nested items, e.g. to render a dropdown.
     */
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
        $page = $this->getLinkedPage();
        if ($page) {
            return (string) ($page->MenuTitle ?: $page->Title);
        }
        $description = $link->getDescription();
        return $description !== '' ? $description : $link->getURL();
    }

    /**
     * Small preview for the CMS GridField, empty if there is no image.
     */
    public function getImageThumbnail(): ?string
    {
        $image = $this->ImageID ? $this->Image() : null;
        if (!$image || !$image->exists()) {
            return null;
        }
        $thumbnail = $image->CMSThumbnail();
        return $thumbnail ? (string) $thumbnail->forTemplate() : null;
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

    /**
     * Menu items are public navigation: everyone may view them unless an extension decides otherwise.
     */
    public function canView($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? true;
    }

    /**
     * Members who may manage menus may edit items, extensions can change this.
     */
    public function canEdit($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? Menu::canManage($member);
    }

    /**
     * Members who may manage menus may delete items, extensions can change this.
     */
    public function canDelete($member = null): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member);
        return $result ?? Menu::canManage($member);
    }

    /**
     * Members who may manage menus may create items, extensions can change this.
     */
    public function canCreate($member = null, $context = []): bool
    {
        $result = $this->extendedCan(__FUNCTION__, $member, $context);
        return $result ?? Menu::canManage($member);
    }

    /**
     * The page currently being rendered, if any.
     */
    public static function currentPage(): ?SiteTree
    {
        $current = Director::get_current_page();
        if ($current instanceof ContentController) {
            $current = $current->data();
        }
        return $current instanceof SiteTree && $current->exists() ? $current : null;
    }

    /**
     * Determines the section state from the linked page, its sub pages and the nested items.
     */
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
}

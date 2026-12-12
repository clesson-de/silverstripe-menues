<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Tests;

use Clesson\Silverstripe\Menues\Models\Menu;
use Clesson\Silverstripe\Menues\Models\MenuItem;
use Clesson\Silverstripe\Menues\View\MenuTemplateProvider;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Director;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\LinkField\Form\LinkField;
use SilverStripe\LinkField\Models\SiteTreeLink;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Model\ArrayData;
use SilverStripe\Versioned\Versioned;
use SilverStripe\TemplateEngine\SSTemplateEngine;
use SilverStripe\View\ViewLayerData;

class MenuTest extends SapphireTest
{
    protected static $fixture_file = 'MenuTest.yml';

    protected function setUp(): void
    {
        parent::setUp();
        MenuTemplateProvider::reset();
        Versioned::set_stage(Versioned::DRAFT);
    }

    public function testUKeyIsGeneratedFromTitle(): void
    {
        $menu = Menu::create(['Title' => 'Footer Menü']);
        $menu->write();
        $this->assertSame('footer-menue', $menu->UKey);

        $second = Menu::create(['Title' => 'Footer Menü']);
        $second->write();
        $this->assertSame('footer-menue-2', $second->UKey);
    }

    public function testUKeyMustBeUnique(): void
    {
        $this->expectException(ValidationException::class);
        Menu::create(['Title' => 'Other', 'UKey' => 'main-menu'])->write();
    }

    public function testUKeyMustBeValid(): void
    {
        $this->expectException(ValidationException::class);
        Menu::create(['Title' => 'Other', 'UKey' => 'not valid!'])->write();
    }

    public function testMenuTitleIsRequired(): void
    {
        $this->expectException(ValidationException::class);
        Menu::create(['UKey' => 'no-title'])->write();
    }

    public function testItemTitleIsRequired(): void
    {
        $this->expectException(ValidationException::class);
        MenuItem::create(['MenuID' => $this->idFromFixture(Menu::class, 'main')])->write();
    }

    public function testDuplicateGetsNewUKey(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $copy = $menu->duplicate();
        $this->assertNotSame($menu->UKey, $copy->UKey);
        $this->assertCount(2, $copy->Items());
    }

    public function testHierarchy(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $this->assertSame(['About us', 'Services'], $menu->Items()->column('Title'));

        $deep = $this->objFromFixture(MenuItem::class, 'deep');
        $this->assertSame(3, $deep->getLevel());
        $this->assertSame($menu->ID, $deep->getRootMenu()?->ID);
        $this->assertSame(0, (int) $deep->MenuID);
    }

    public function testNewItemsAreAppended(): void
    {
        $services = $this->objFromFixture(MenuItem::class, 'services');
        $item = MenuItem::create(['Title' => 'New', 'ParentID' => $services->ID]);
        $item->write();
        $this->assertSame(2, (int) $item->Sort);
    }

    public function testParentLoopIsRejected(): void
    {
        $services = $this->objFromFixture(MenuItem::class, 'services');
        $services->ParentID = $this->idFromFixture(MenuItem::class, 'deep');
        $this->expectException(ValidationException::class);
        $services->write();
    }

    public function testCssClassesAreSanitised(): void
    {
        $item = MenuItem::create(['ExtraCssClass' => 'good  "><script> also-good']);
        $this->assertSame('good also-good', $item->getExtraClasses());
    }

    public function testDeleteCascadesToNestedItems(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $menu->doArchive();
        $this->assertSame(0, MenuItem::get()->count());
    }

    public function testDefaultRendering(): void
    {
        $html = MenuTemplateProvider::renderMenu('main-menu');

        $this->assertStringContainsString('<nav class="menu menu--main-menu"', $html);
        $this->assertStringContainsString('href="https://example.com/about"', $html);
        $this->assertStringContainsString('title="Learn more about us"', $html);
        $this->assertStringContainsString('is-about highlight', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('Docs &amp; Help', $html);
        $this->assertStringContainsString('menu__item--level-3', $html);
        // "Services" has no link and is rendered as label
        $this->assertMatchesRegularExpression('#<span class="menu__label"[^>]*>\s*<span class="menu__title">Services</span>#', $html);
    }

    public function testCustomTemplate(): void
    {
        $html = MenuTemplateProvider::renderMenu('main-menu', 'FlatMenu');
        $this->assertStringContainsString('flat-menu--main-menu', $html);
        $this->assertStringNotContainsString('Docs &amp; Help', $html);
    }

    public function testUnknownTemplateFallsBackToDefault(): void
    {
        $html = MenuTemplateProvider::renderMenu('main-menu', 'DoesNotExist');
        $this->assertStringContainsString('<nav class="menu menu--main-menu"', $html);
    }

    public function testTemplateNameCannotTraverse(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $templates = $menu->getMenuTemplates('../../secret');
        $this->assertStringNotContainsString('..', implode(',', array_filter($templates, 'is_string')));
    }

    public function testUnknownMenuRendersNothing(): void
    {
        $this->assertSame('', MenuTemplateProvider::renderMenu('nope'));
    }

    public function testTemplateGlobal(): void
    {
        $html = (string) SSTemplateEngine::create()->renderString(
            "[\$NavigationMenu('main-menu', 'FlatMenu')]"
            . "<% with \$NavigationMenuData('main-menu') %>{\$Title}<% end_with %>",
            ViewLayerData::create(ArrayData::create([]))
        );
        $this->assertStringContainsString('flat-menu--main-menu', $html);
        $this->assertStringContainsString('Main menu', $html);
    }

    public function testDraftIsNotLiveUntilPublished(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');

        Versioned::set_stage(Versioned::LIVE);
        MenuTemplateProvider::reset();
        $this->assertSame('', MenuTemplateProvider::renderMenu('main-menu'));

        Versioned::set_stage(Versioned::DRAFT);
        $menu->publishRecursive();

        Versioned::set_stage(Versioned::LIVE);
        MenuTemplateProvider::reset();
        $html = MenuTemplateProvider::renderMenu('main-menu');
        $this->assertStringContainsString('href="https://example.com/about"', $html);
        $this->assertStringContainsString('Deep item', $html);
    }

    public function testLinkingModeForPages(): void
    {
        $parent = SiteTree::create(['Title' => 'Parent', 'URLSegment' => 'parent']);
        $parent->write();
        $child = SiteTree::create(['Title' => 'Child', 'URLSegment' => 'child', 'ParentID' => $parent->ID]);
        $child->write();

        $parentLink = SiteTreeLink::create(['PageID' => $parent->ID]);
        $parentLink->write();
        $childLink = SiteTreeLink::create(['PageID' => $child->ID]);
        $childLink->write();

        $services = $this->objFromFixture(MenuItem::class, 'services');
        $parentItem = MenuItem::create(['Title' => 'Parent', 'LinkID' => $parentLink->ID, 'MenuID' => $services->MenuID]);
        $parentItem->write();
        $deep = $this->objFromFixture(MenuItem::class, 'deep');
        $deep->LinkID = $childLink->ID;
        $deep->write();

        Director::set_current_page($child);
        try {
            $this->assertSame('section', MenuItem::get()->byID($parentItem->ID)->getLinkingMode());
            $this->assertSame('current', MenuItem::get()->byID($deep->ID)->getLinkingMode());
            // "Services" contains the current page further down
            $this->assertSame('section', MenuItem::get()->byID($services->ID)->getLinkingMode());
            $about = $this->objFromFixture(MenuItem::class, 'about');
            $this->assertSame('link', $about->getLinkingMode());

            $html = MenuTemplateProvider::renderMenu('main-menu');
            $this->assertStringContainsString('aria-current="page"', $html);
        } finally {
            Director::set_current_page(null);
        }
    }

    public function testCMSFields(): void
    {
        $this->logInWithPermission('ADMIN');

        $menuFields = $this->objFromFixture(Menu::class, 'main')->getCMSFields();
        $this->assertInstanceOf(GridField::class, $menuFields->dataFieldByName('Items'));

        $itemFields = $this->objFromFixture(MenuItem::class, 'services')->getCMSFields();
        $this->assertInstanceOf(LinkField::class, $itemFields->dataFieldByName('Link'));
        $this->assertNotNull($itemFields->dataFieldByName('Image'));
        $this->assertInstanceOf(GridField::class, $itemFields->dataFieldByName('Children'));
        $this->assertNull($itemFields->dataFieldByName('ParentID'));
        $this->assertNull($itemFields->dataFieldByName('MenuID'));

        $newFields = MenuItem::create()->getCMSFields();
        $this->assertNull($newFields->dataFieldByName('Children'));
    }

    public function testPermissions(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $this->logOut();
        // Unpublished drafts are hidden from visitors (Versioned) ...
        $this->assertFalse($menu->canView());
        // ... published menus are public.
        $menu->publishRecursive();
        $liveMenu = Versioned::get_by_stage(Menu::class, Versioned::LIVE)->byID($menu->ID);
        $this->assertTrue($liveMenu->canView());
        $this->assertFalse($menu->canEdit());
        $this->logInWithPermission('CMS_ACCESS_Clesson\\Silverstripe\\Menues\\Admins\\MenuAdmin');
        $this->assertTrue($menu->canEdit());
        $this->assertTrue(MenuItem::singleton()->canCreate());
    }
}

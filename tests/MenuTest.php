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
use SilverStripe\ORM\DB;
use Symbiote\GridFieldExtensions\GridFieldNestedForm;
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
        if (class_exists('TractorCow\\Fluent\\State\\FluentState') && !str_contains(get_class(DB::get_conn()), 'MySQL')) {
            $this->markTestSkipped('Fluent duplicates localisations with MySQL-only SQL');
        }
        $menu = $this->objFromFixture(Menu::class, 'main');
        $copy = $menu->duplicate();
        $this->assertNotSame($menu->UKey, $copy->UKey);
        $this->assertSame(['About us', 'Services'], $copy->Items()->column('Title'));
        $this->assertSame(4, $copy->AllItems()->count());

        // The tree is copied, not linked to the original items.
        $services = $copy->Items()->find('Title', 'Services');
        $docs = $services->stageChildren()->first();
        $this->assertSame('Docs & Help', $docs->Title);
        $this->assertSame($copy->ID, (int) $docs->MenuID);
        $this->assertSame('Deep item', $docs->stageChildren()->first()->Title);
        $this->assertNotSame(
            $this->idFromFixture(MenuItem::class, 'docs'),
            $docs->ID
        );
        // Links are duplicated, too
        $this->assertNotSame((int) $this->objFromFixture(MenuItem::class, 'docs')->LinkID, (int) $docs->LinkID);
        $this->assertSame('https://example.com/docs', $docs->getURL());
        // The original is untouched
        $this->assertSame(4, $menu->AllItems()->count());
    }

    public function testHierarchy(): void
    {
        $menu = $this->objFromFixture(Menu::class, 'main');
        $this->assertSame(['About us', 'Services'], $menu->Items()->column('Title'));

        $deep = $this->objFromFixture(MenuItem::class, 'deep');
        $this->assertSame(3, $deep->getLevel());
        $this->assertSame($menu->ID, $deep->getRootMenu()?->ID);
        $this->assertSame($menu->ID, (int) $deep->MenuID);
        $this->assertSame(4, $menu->AllItems()->count());
    }

    public function testMoveToTopLevelKeepsMenu(): void
    {
        $docs = $this->objFromFixture(MenuItem::class, 'docs');
        $docs->ParentID = 0;
        $docs->write();

        $menu = $this->objFromFixture(Menu::class, 'main');
        $this->assertContains('Docs & Help', $menu->Items()->column('Title'));
        $this->assertSame($menu->ID, (int) MenuItem::get()->byID($docs->ID)->MenuID);
    }

    public function testMoveToOtherMenuMovesSubItems(): void
    {
        $other = Menu::create(['Title' => 'Other']);
        $other->write();

        $services = $this->objFromFixture(MenuItem::class, 'services');
        $services->MenuID = $other->ID;
        $services->write();

        foreach (['services', 'docs', 'deep'] as $key) {
            $this->assertSame($other->ID, (int) MenuItem::get()->byID($this->idFromFixture(MenuItem::class, $key))->MenuID);
        }
    }

    public function testDeleteItemDeletesSubItems(): void
    {
        $this->objFromFixture(MenuItem::class, 'services')->delete();
        $this->assertSame(['About us'], MenuItem::get()->column('Title'));
    }

    public function testMigrationFromVersion1(): void
    {
        // 1.0.0 stored nested items without MenuID
        DB::query('UPDATE "ClessonMenues_MenuItem" SET "MenuID" = 0 WHERE "ParentID" > 0');
        $this->assertSame(2, MenuItem::get()->filter('MenuID', 0)->count());

        MenuItem::singleton()->requireDefaultRecords();

        $this->assertSame(0, MenuItem::get()->filter('MenuID', 0)->count());
        $this->assertSame(4, $this->objFromFixture(Menu::class, 'main')->AllItems()->count());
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
        $menu->publishRecursive();
        $this->assertSame(4, Versioned::get_by_stage(MenuItem::class, Versioned::LIVE)->count());

        $menu->doArchive();
        $this->assertSame(0, MenuItem::get()->count());
        $this->assertSame(0, Versioned::get_by_stage(MenuItem::class, Versioned::LIVE)->count());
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
        $grid = $menuFields->dataFieldByName('Items');
        $this->assertInstanceOf(GridField::class, $grid);
        $this->assertNotNull($grid->getConfig()->getComponentByType(GridFieldNestedForm::class));
        $this->assertSame(['About us', 'Services'], $grid->getList()->column('Title'));

        $itemFields = $this->objFromFixture(MenuItem::class, 'services')->getCMSFields();
        $link = $itemFields->dataFieldByName('Link');
        $this->assertInstanceOf(LinkField::class, $link);
        $this->assertTrue($link->getExcludeLinkTextField());
        $this->assertNotNull($itemFields->dataFieldByName('Image'));
        // Sub items are managed in the tree of the menu
        $this->assertNull($itemFields->dataFieldByName('Children'));
        $this->assertNull($itemFields->dataFieldByName('ParentID'));
        $this->assertNull($itemFields->dataFieldByName('MenuID'));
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

    public function testBreadcrumbsFollowTheMenu(): void
    {
        // SiteTree: Company > Team > Jobs, Other (not in the menu)
        $company = SiteTree::create(['Title' => 'Company', 'URLSegment' => 'company']);
        $company->write();
        $team = SiteTree::create(['Title' => 'Team', 'MenuTitle' => 'Our team', 'URLSegment' => 'team', 'ParentID' => $company->ID]);
        $team->write();
        $jobs = SiteTree::create(['Title' => 'Jobs', 'URLSegment' => 'jobs', 'ParentID' => $team->ID]);
        $jobs->write();
        $other = SiteTree::create(['Title' => 'Other', 'URLSegment' => 'other']);
        $other->write();

        // Menu: Services (no link) > Docs & Help > Deep item -> links to "Team".
        // The menu deliberately differs from the SiteTree (Company is not in it).
        $teamLink = SiteTreeLink::create(['PageID' => $team->ID]);
        $teamLink->write();
        $deep = $this->objFromFixture(MenuItem::class, 'deep');
        $deep->LinkID = $teamLink->ID;
        $deep->write();

        $titles = fn (Menu $menu): array => $menu->Breadcrumbs()->column('Title');

        try {
            Director::set_current_page($team);
            $menu = Menu::get()->byID($this->idFromFixture(Menu::class, 'main'));
            $this->assertSame(['Services', 'Docs & Help', 'Deep item'], $titles($menu));
            $this->assertTrue($menu->Breadcrumbs()->last()->IsCurrent);
            $this->assertFalse($menu->Breadcrumbs()->first()->IsCurrent);

            $html = MenuTemplateProvider::renderBreadcrumbs('main-menu');
            $this->assertStringContainsString('<nav class="breadcrumbs breadcrumbs--main-menu"', $html);
            $this->assertStringContainsString('<span class="breadcrumbs__label">Services</span>', $html);
            $this->assertStringContainsString('href="https://example.com/docs"', $html);
            $this->assertMatchesRegularExpression('#aria-current="page">Deep item</span>#', $html);

            // Sub page not in the menu: path to the closest linked parent page + the page itself
            Director::set_current_page($jobs);
            MenuTemplateProvider::reset();
            $menu = Menu::get()->byID($menu->ID);
            $this->assertSame(['Services', 'Docs & Help', 'Deep item', 'Jobs'], $titles($menu));
            $this->assertTrue($menu->Breadcrumbs()->last()->IsCurrent);
            $this->assertSame($jobs->Link(), $menu->Breadcrumbs()->last()->URL);

            Menu::config()->set('breadcrumbs_append_current_page', false);
            $menu = Menu::get()->byID($menu->ID);
            $this->assertSame(['Services', 'Docs & Help', 'Deep item'], $titles($menu));

            // Page not covered by the menu at all
            Director::set_current_page($other);
            MenuTemplateProvider::reset();
            $this->assertSame('', MenuTemplateProvider::renderBreadcrumbs('main-menu'));
            $this->assertSame('', MenuTemplateProvider::renderBreadcrumbs('unknown-menu'));
        } finally {
            Director::set_current_page(null);
        }
    }

    public function testBreadcrumbsTemplateGlobal(): void
    {
        $page = SiteTree::create(['Title' => 'About', 'URLSegment' => 'about-page']);
        $page->write();
        $link = SiteTreeLink::create(['PageID' => $page->ID]);
        $link->write();
        $about = $this->objFromFixture(MenuItem::class, 'about');
        $about->LinkID = $link->ID;
        $about->write();

        try {
            Director::set_current_page($page);
            $html = (string) SSTemplateEngine::create()->renderString(
                "\$NavigationMenuBreadcrumbs('main-menu')",
                ViewLayerData::create(ArrayData::create([]))
            );
            $this->assertStringContainsString('aria-current="page">About us</span>', $html);
        } finally {
            Director::set_current_page(null);
        }
    }
}

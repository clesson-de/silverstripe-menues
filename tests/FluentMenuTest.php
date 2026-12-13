<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Menues\Tests;

use Clesson\Silverstripe\Menues\Models\Menu;
use Clesson\Silverstripe\Menues\Models\MenuItem;
use Clesson\Silverstripe\Menues\View\MenuTemplateProvider;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\LinkField\Models\ExternalLink;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\Extension\FluentVersionedExtension;
use TractorCow\Fluent\Model\Locale;
use TractorCow\Fluent\State\FluentState;

/**
 * Only runs when tractorcow/silverstripe-fluent is installed.
 */
class FluentMenuTest extends SapphireTest
{
    protected $usesDatabase = true;

    private int $menuID = 0;

    private int $parentID = 0;

    private int $childID = 0;

    protected function setUp(): void
    {
        parent::setUp();
        if (!class_exists(FluentState::class)) {
            $this->markTestSkipped('tractorcow/silverstripe-fluent is not installed');
        }

        Locale::create(['Locale' => 'de_DE', 'Title' => 'Deutsch', 'URLSegment' => 'de', 'IsGlobalDefault' => true])->write();
        Locale::create(['Locale' => 'en_US', 'Title' => 'English', 'URLSegment' => 'en'])->write();
        Locale::clearCached();
        MenuTemplateProvider::reset();

        $this->inLocale('de_DE', function (): void {
            Versioned::set_stage(Versioned::DRAFT);
            $link = ExternalLink::create(['ExternalUrl' => 'https://example.com/team']);
            $link->write();

            $menu = Menu::create(['Title' => 'Hauptmenü', 'UKey' => 'main']);
            $menu->write();
            $parent = MenuItem::create(['Title' => 'Über uns', 'AltTitle' => 'Alles über uns', 'MenuID' => $menu->ID]);
            $parent->write();
            $child = MenuItem::create(['Title' => 'Team', 'ParentID' => $parent->ID, 'LinkID' => $link->ID]);
            $child->write();
            $menu->publishRecursive();

            $this->menuID = $menu->ID;
            $this->parentID = $parent->ID;
            $this->childID = $child->ID;
        });
    }

    public function testExtensionsAreApplied(): void
    {
        $this->assertTrue(Menu::has_extension(FluentVersionedExtension::class));
        $this->assertTrue(MenuItem::has_extension(FluentVersionedExtension::class));
    }

    public function testTreeIsSharedAndTextsAreTranslated(): void
    {
        // Translate both items into English and publish them there
        $this->inLocale('en_US', function (): void {
            Versioned::set_stage(Versioned::DRAFT);
            foreach ([$this->parentID => 'About us', $this->childID => 'Our team'] as $id => $title) {
                $item = MenuItem::get()->byID($id);
                $item->Title = $title;
                $item->AltTitle = '';
                $item->write();
                $item->publishSingle();
            }
        });

        $de = $this->renderLive('de_DE');
        $en = $this->renderLive('en_US');

        $this->assertStringContainsString('Über uns', $de);
        $this->assertStringContainsString('title="Alles über uns"', $de);
        $this->assertStringContainsString('About us', $en);
        $this->assertStringContainsString('Our team', $en);
        $this->assertStringNotContainsString('Über uns', $en);

        // Same structure and link target in both locales
        $this->assertStringContainsString('href="https://example.com/team"', $de);
        $this->assertStringContainsString('href="https://example.com/team"', $en);
        $this->assertStringContainsString('menu__item--level-2', $en);
    }

    public function testUntranslatedItemsAreHiddenWithoutFallback(): void
    {
        // en_US has no fallback configured, nothing is localised in English yet:
        // the menu exists, but has no visible items, so nothing is rendered.
        $this->assertSame('', trim($this->renderLive('en_US')));
        $this->assertNotNull($this->inLocale('en_US', fn () => Menu::getByUKey('main')));
    }

    private function renderLive(string $locale): string
    {
        return $this->inLocale($locale, function (): string {
            // Fluent applies frontend_publish_required only on the frontend
            FluentState::singleton()->setIsFrontend(true);
            Versioned::set_stage(Versioned::LIVE);
            MenuTemplateProvider::reset();
            $html = MenuTemplateProvider::renderMenu('main');
            Versioned::set_stage(Versioned::DRAFT);
            return $html;
        });
    }

    private function inLocale(string $locale, callable $callback): mixed
    {
        return FluentState::singleton()->withState(function (FluentState $state) use ($locale, $callback) {
            $state->setLocale($locale);
            return $callback();
        });
    }
}

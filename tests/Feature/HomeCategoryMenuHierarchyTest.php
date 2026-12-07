<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Childcategory;
use App\Models\Subcategory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The home page slider-side category menu renders three levels:
 * category -> subcategory -> childcategory.
 *
 * The data lives in the subcategories/childcategories tables. This test
 * inserts one of each inside a transaction, renders the home route, and
 * checks the nested mega-menu markup plus that the hero container no longer
 * clips the flyout with overflow-y:auto.
 */
class HomeCategoryMenuHierarchyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_home_category_menu_renders_subcategories_and_childcategories(): void
    {
        $category = Category::query()->where('status', 1)->orderBy('id')->first();

        $this->assertNotNull($category, 'No active category to attach the test hierarchy to.');

        $suffix = substr((string) microtime(true), -6);
        $subName = 'ZC Test Subcategory '.$suffix;
        $childName = 'ZC Test Childcategory '.$suffix;

        $sub = Subcategory::create([
            'subcategoryName' => $subName,
            'slug' => 'zc-test-subcategory-'.$suffix,
            'category_id' => $category->id,
            'status' => 1,
        ]);

        Childcategory::create([
            'childcategoryName' => $childName,
            'slug' => 'zc-test-childcategory-'.$suffix,
            'subcategory_id' => $sub->id,
            'status' => 1,
        ]);

        // AppServiceProvider shares $menucategories once at app boot. In a real
        // request that boot happens per request; in this test the app booted
        // before the rows above were inserted, so refresh the shared tree with
        // the same relations the menu partial reads.
        view()->share('menucategories', Category::where('status', 1)
            ->with('subcategories.childcategories')
            ->get());

        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('categories__mega-menu-wrap', $html, 'The mega menu wrapper is missing.');
        $this->assertStringContainsString('cate__mega-menu-list', $html, 'The childcategory list is missing.');
        $this->assertStringContainsString($subName, $html, 'The subcategory name is missing from the home menu.');
        $this->assertStringContainsString($childName, $html, 'The childcategory name is missing from the home menu.');
        $this->assertStringNotContainsString('overflow-y: auto', $html, 'The hero category container still clips the flyout.');

        fwrite(STDOUT, PHP_EOL.'HOME_CATEGORY_MENU_OK'.PHP_EOL);
    }
}

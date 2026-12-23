<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * /sitemap.xml built from the database (no crawling), cached for one hour.
 */
class SitemapController extends Controller
{
    public function __invoke()
    {
        $xml = Cache::remember('sitemap.xml', 3600, fn () => $this->build());

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function build(): string
    {
        $urls = [];
        $add = function (string $loc, $lastmod = null, string $freq = 'weekly', string $priority = '0.5') use (&$urls) {
            $urls[] = [$loc, $lastmod ? $lastmod->toAtomString() : null, $freq, $priority];
        };

        $add(route('home'), null, 'daily', '1.0');
        foreach (['computers.index', 'accessories.index', 'categories.all', 'brands.all', 'todays-deal',
                  'best-selling', 'featured-products', 'blog', 'terms', 'privacypolicy', 'returnpolicy', 'supportpolicy'] as $name) {
            if (Route::has($name)) {
                $add(route($name), null, 'daily', '0.6');
            }
        }

        Category::query()->select(['id', 'slug', 'updated_at'])->whereNotNull('slug')->where('slug', '!=', '')
            ->orderBy('id')->each(fn ($c) => $add(route('products.category', $c->slug), $c->updated_at, 'daily', '0.7'));

        Brand::query()->select(['id', 'slug', 'updated_at'])->whereNotNull('slug')->where('slug', '!=', '')
            ->orderBy('id')->each(fn ($b) => $add(route('products.brand', $b->slug), $b->updated_at, 'weekly', '0.6'));

        Product::query()->isApprovedPublished()->select(['id', 'slug', 'updated_at'])
            ->whereNotNull('slug')->where('slug', '!=', '')
            ->orderBy('id')->each(fn ($p) => $add(route('product', $p->slug), $p->updated_at, 'weekly', '0.8'));

        Blog::query()->where('status', 1)->select(['id', 'slug', 'updated_at'])->whereNotNull('slug')
            ->orderBy('id')->each(fn ($b) => $add(route('blog.details', $b->slug), $b->updated_at, 'monthly', '0.4'));

        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$loc, $lastmod, $freq, $priority]) {
            $out .= '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
                . ($lastmod ? '<lastmod>' . $lastmod . '</lastmod>' : '')
                . '<changefreq>' . $freq . '</changefreq><priority>' . $priority . '</priority></url>' . "\n";
        }

        return $out . '</urlset>' . "\n";
    }
}

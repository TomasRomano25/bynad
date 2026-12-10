<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Response;

/**
 * Sitemap y robots generados desde la base, para que Google encuentre las
 * paginas publicas y no pierda tiempo con las de la app, que estan detras del
 * login y no tiene sentido rastrear.
 */
class SitemapController extends Controller
{
    /** Rutas de la app: utiles para la gente, inutiles para un buscador. */
    private const PRIVATE_PATHS = [
        '/dashboard', '/accounts', '/credit-cards', '/fixed-expenses',
        '/variable-expenses', '/incomes', '/jobs', '/assets', '/supermarket',
        '/goals', '/reports', '/profile', '/admin', '/mcp',
    ];

    public function sitemap(): Response
    {
        $urls = [
            ['loc' => route('landing'), 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => route('plans'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => route('blog'), 'changefreq' => 'weekly', 'priority' => '0.7'],
            ['loc' => route('register'), 'changefreq' => 'monthly', 'priority' => '0.6'],
        ];

        foreach (Post::published()->latest('published_at')->get() as $post) {
            $urls[] = [
                'loc' => route('blog.post', $post->slug),
                'lastmod' => ($post->updated_at ?? $post->published_at)?->toAtomString(),
                'changefreq' => 'monthly',
                'priority' => '0.8',
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url>'."\n".'    <loc>'.e($url['loc']).'</loc>'."\n";

            if (! empty($url['lastmod'])) {
                $xml .= '    <lastmod>'.$url['lastmod'].'</lastmod>'."\n";
            }

            $xml .= '    <changefreq>'.$url['changefreq'].'</changefreq>'."\n"
                .'    <priority>'.$url['priority'].'</priority>'."\n"
                .'  </url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $lines = ['User-agent: *'];

        foreach (self::PRIVATE_PATHS as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.route('sitemap');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

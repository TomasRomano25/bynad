<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Inertia\Inertia;

class LandingController extends Controller
{
    /**
     * Titulo y descripcion por pagina.
     *
     * Van como prop para que el HTML que devuelve el servidor ya los traiga:
     * Google ejecuta JavaScript, pero lo hace en una segunda pasada y no
     * conviene depender de eso para algo tan basico.
     */
    private function seo(string $title, string $description, array $extra = []): array
    {
        return array_merge([
            'title' => $title,
            'description' => $description,
        ], $extra);
    }

    public function index()
    {
        $posts = Post::published()->with('user')->latest('published_at')->take(3)->get();

        return Inertia::render('Landing/Index', [
            'posts' => $posts,
            'seo' => $this->seo(
                'Bynad - Finanzas familiares en pesos y dolares',
                'Lleva las cuentas de tu casa en un solo lugar: gastos, ingresos, tarjetas y ahorros en pesos y dolares. Compartilo con tu pareja, ponete objetivos y mira en que se te va la plata. Gratis para empezar.'
            ),
        ]);
    }

    public function blog()
    {
        $posts = Post::published()->with('user')->latest('published_at')->paginate(9);

        return Inertia::render('Landing/Blog', [
            'posts' => $posts,
            'seo' => $this->seo(
                'Notas sobre plata y finanzas de casa - Bynad',
                'Notas sobre como ordenar la plata de tu casa: ahorro en dolares, presupuestos, tarjetas y gastos en la Argentina.'
            ),
        ]);
    }

    public function post(Post $post)
    {
        if (!$post->published_at || $post->published_at->isFuture()) {
            abort(404);
        }

        return Inertia::render('Landing/Post', [
            'post' => $post->load('user'),
            'seo' => $this->seo(
                $post->title.' - Bynad',
                $post->excerpt ?: $post->title,
                ['type' => 'article', 'published_at' => $post->published_at?->toAtomString()]
            ),
        ]);
    }
}

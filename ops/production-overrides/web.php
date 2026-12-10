<?php

use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inovector\Mixpost\Http\Base\Controllers\Auth\AuthenticatedController;
use Inovector\Mixpost\Http\Base\Controllers\Main\HomeController;
use Inovector\Mixpost\Http\Base\Middleware\Authenticate;
use Inovector\Mixpost\Http\Base\Middleware\Bootstrap;
use Inovector\Mixpost\Http\Base\Middleware\HandleInertiaRequests;
use Inovector\Mixpost\Http\Base\Middleware\Localization;
use Inovector\Mixpost\Util;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

if (Util::corePath()) {
    Route::get('/', fn () => config('app.name') === 'X Social'
        ? redirect()->route('mixpost.login')
        : view('home'));
} elseif (config('app.name') === 'X Social') {
    // The root shows the X Social landing (the sign-in page) to signed-out
    // visitors instead of redirecting them to /login. Signed-in users go
    // through Mixpost's own Authenticate middleware to their workspace, as
    // mixpost.home did. This replaces the package's GET / route, so keep its
    // name for Laravel redirects and the browser's Ziggy route table.
    Route::get('/', static function (Request $request) {
        if (! Auth::check()) {
            return app(AuthenticatedController::class)->create();
        }

        return (new Pipeline(app()))
            ->send($request)
            ->through([Authenticate::class])
            ->then(static fn () => app(HomeController::class)());
    })->middleware(['web', Bootstrap::class, Localization::class, HandleInertiaRequests::class])
        ->name('mixpost.home');

    // Search Console sitemap: the signed-out landing at / is the only public page.
    // The URL it lists matches the landing's canonical tag (app.blade.php).
    Route::get('sitemap.xml', static fn () => response(
        '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        .'<url><loc>'.e(rtrim((string) config('app.url'), '/').'/').'</loc></url>'
        .'</urlset>'."\n",
        200,
        ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']
    ))->name('peachy.xsocial.sitemap');

    // Only redirect legacy browser links which still have a named destination.
    // The registered callback and API routes keep their own, more specific paths.
    Route::get('mixpost/{legacyPath?}', static function (Request $request) {
        $path = substr($request->getPathInfo(), strlen('/mixpost')) ?: '/';
        $target = rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');

        try {
            $name = Route::getRoutes()->match(Request::create($target, 'GET'))->getName();
        } catch (NotFoundHttpException | MethodNotAllowedHttpException) {
            abort(404);
        }

        abort_unless(str_starts_with((string) $name, 'mixpost.'), 404);

        $query = (string) $request->server->get('QUERY_STRING');

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 302, [
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    })->where('legacyPath', '.*')->name('peachy.xsocial.legacy-browser');
}

<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inovector\Mixpost\Util;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

if (Util::corePath()) {
    Route::get('/', fn () => config('app.name') === 'X Social'
        ? redirect()->route('mixpost.login')
        : view('home'));
} elseif (config('app.name') === 'X Social') {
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

<?php

namespace App\Http\Middleware;

use App\Installer\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The door of the installer.
 *
 * Once the store is installed the address answers 404 to everyone, including
 * the person who installed it, except in the browser session that finished
 * the job, which gets the closing screen once.
 */
class InstallerGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::available()) {
            return $next($request);
        }

        $finishedHere = $request->hasSession()
            && $request->session()->has(Installer::SESSION.'.finished_at');

        if ($finishedHere) {
            return $next($request);
        }

        return response()->view('install.locked', [
            'lockPath' => 'storage/app/installed.lock',
        ], 404);
    }
}

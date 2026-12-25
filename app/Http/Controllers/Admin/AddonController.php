<?php

namespace App\Http\Controllers\Admin;

use App\Addons\AddonInstaller;
use App\Addons\Exceptions\AddonAlreadyInstalledException;
use App\Addons\Exceptions\AddonException;
use App\Addons\Exceptions\AddonNotFoundException;
use App\Addons\Exceptions\InvalidManifestException;
use App\Addons\Exceptions\UnsafeArchiveException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * The addons screen: what is installed, what is running, and the upload box.
 *
 * The controller does no unpacking itself. It hands the file to AddonInstaller
 * and turns a refusal into a sentence on the page, so the panel and the command
 * line cannot drift apart.
 */
class AddonController extends Controller
{
    public function __construct(private readonly AddonInstaller $installer) {}

    public function index(): View
    {
        Gate::authorize('manage-addons');

        // A folder copied in by a deploy is not in the table yet. Opening the
        // screen registers it, so the owner sees what is actually installed
        // instead of an empty page.
        $this->installer->discover();

        return view('admin.addons.index', [
            'addons' => $this->installer->list(),
            'archiveLimitMb' => round(((int) config('addons.limits.archive_bytes', 20 * 1024 * 1024)) / 1048576, 1),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-addons');

        $limitKb = intdiv((int) config('addons.limits.archive_bytes', 20 * 1024 * 1024), 1024);

        $request->validate([
            'archive' => ['required', 'file', 'max:'.$limitKb],
        ]);

        $path = $request->file('archive')?->getRealPath();

        if (! is_string($path)) {
            return back()->withErrors(['archive' => __('admin.addons.upload_failed')]);
        }

        try {
            $addon = $this->installer->install($path);
        } catch (AddonException $e) {
            return back()->withErrors(['archive' => $this->reason($e)]);
        }

        return redirect()->route('admin.addons.index')
            ->with('status', __('admin.addons.installed', ['name' => $addon->name]));
    }

    /**
     * Turn a refusal into a sentence the reader can act on.
     *
     * The class decides the message, never its text: the installer's own words
     * are for the log, and a translated sentence beats a good English one.
     */
    private function reason(AddonException $e): string
    {
        return match (true) {
            $e instanceof UnsafeArchiveException => __('admin.addons.unsafe_archive'),
            $e instanceof InvalidManifestException => __('admin.addons.invalid_manifest'),
            $e instanceof AddonAlreadyInstalledException => __('admin.addons.already_installed'),
            $e instanceof AddonNotFoundException => __('admin.addons.not_found'),
            default => $this->unexpected($e),
        };
    }

    /**
     * Something the panel has no sentence for: keep the detail in the log and
     * give the reader the one line that is true either way.
     */
    private function unexpected(AddonException $e): string
    {
        Log::warning('addon action failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

        return __('admin.addons.upload_failed');
    }

    public function enable(string $slug): RedirectResponse
    {
        Gate::authorize('manage-addons');

        try {
            $addon = $this->installer->enable($slug);
        } catch (AddonException $e) {
            return back()->withErrors(['addon' => $this->reason($e)]);
        }

        return back()->with('status', __('admin.addons.enabled', ['name' => $addon->name]));
    }

    public function disable(string $slug): RedirectResponse
    {
        Gate::authorize('manage-addons');

        try {
            $addon = $this->installer->disable($slug);
        } catch (AddonException $e) {
            return back()->withErrors(['addon' => $this->reason($e)]);
        }

        return back()->with('status', __('admin.addons.disabled', ['name' => $addon->name]));
    }

    public function destroy(string $slug): RedirectResponse
    {
        Gate::authorize('manage-addons');

        try {
            $addon = $this->installer->find($slug);
            $this->installer->remove($slug);
        } catch (AddonException $e) {
            return back()->withErrors(['addon' => $this->reason($e)]);
        }

        return redirect()->route('admin.addons.index')
            ->with('status', __('admin.addons.removed', ['name' => $addon->name]));
    }
}

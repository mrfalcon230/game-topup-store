<?php

namespace App\Http\Controllers\Admin;

use App\Addons\AddonInstaller;
use App\Addons\Exceptions\AddonException;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The addons screen: a zip goes in, the shop lists what it carries, and each
 * addon is switched on or off from here.
 *
 * An addon arrives switched off. Installing one is a decision; running it is a
 * second one.
 */
class AddonController extends Controller
{
    public function index(AddonInstaller $installer): View
    {
        return view('admin.addons.index', [
            'addons' => $installer->list(),
            'path' => $installer->addonsPath(),
        ]);
    }

    public function store(Request $request, AddonInstaller $installer): RedirectResponse
    {
        $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', 'max:20480'],
        ]);

        try {
            $addon = $installer->install($request->file('archive')->getRealPath());
        } catch (AddonException $e) {
            // The message says what is wrong with the archive; a generic
            // "something went wrong" would leave the uploader guessing.
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.addons.index')
            ->with('status', __('admin.addons.installed', ['name' => $addon->name]));
    }

    public function toggle(string $slug, AddonInstaller $installer): RedirectResponse
    {
        try {
            $addon = $installer->find($slug);

            if ($addon->enabled) {
                $installer->disable($slug);

                return back()->with('status', __('admin.addons.disabled', ['name' => $addon->name]));
            }

            $installer->enable($slug);

            return back()->with('status', __('admin.addons.enabled', ['name' => $addon->name]));
        } catch (AddonException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(string $slug, AddonInstaller $installer): RedirectResponse
    {
        try {
            $installer->remove($slug);
        } catch (AddonException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.addons.index')->with('status', __('admin.addons.removed'));
    }
}

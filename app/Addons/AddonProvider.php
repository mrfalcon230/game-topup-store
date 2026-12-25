<?php

namespace App\Addons;

/**
 * The one class every addon has to ship.
 *
 * It is constructed only while the addon is enabled, and it is the only place
 * an addon is allowed to hang code on a hook. A provider that throws is
 * treated as a broken addon: the store keeps serving, the failure is counted,
 * and after three of them the addon turns itself off.
 */
abstract class AddonProvider
{
    /**
     * Register the addon's listeners.
     *
     * The registry already knows which addon is registering, so a listener is
     * attributed (and unloaded) with the addon without naming it here.
     */
    abstract public function register(HookRegistry $hooks): void;
}

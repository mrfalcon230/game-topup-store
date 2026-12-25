<?php

use App\Addons\AddonsServiceProvider;
use App\Providers\ApiKeyServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\CatalogServiceProvider;
use App\Providers\InstallerServiceProvider;

return [
    ApiKeyServiceProvider::class,
    AuditServiceProvider::class,
    AppServiceProvider::class,
    CatalogServiceProvider::class,
    InstallerServiceProvider::class,
    AddonsServiceProvider::class,
];

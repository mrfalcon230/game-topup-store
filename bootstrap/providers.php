<?php

use App\Providers\ApiKeyServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\CatalogServiceProvider;

return [
    ApiKeyServiceProvider::class,
    AuditServiceProvider::class,
    AppServiceProvider::class,
    CatalogServiceProvider::class,
];

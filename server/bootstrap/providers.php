<?php

declare(strict_types=1);

use App\Core\CoreServiceProvider;
use App\Http\Api\ApiServiceProvider;
use App\Modules\Account\AccountServiceProvider;
use App\Modules\Checks\ChecksServiceProvider;
use App\Modules\Export\ExportServiceProvider;
use App\Modules\Ingest\IngestServiceProvider;
use App\Modules\Issues\IssuesServiceProvider;
use App\Modules\Live\LiveServiceProvider;
use App\Modules\Mail\MailServiceProvider;
use App\Modules\Problems\ProblemsServiceProvider;
use App\Modules\SelfCheck\SelfCheckServiceProvider;
use App\Modules\Setup\SetupServiceProvider;
use App\Modules\System\SystemServiceProvider;
use App\Modules\Updates\UpdatesServiceProvider;
use App\Providers\AppServiceProvider;

return [
    CoreServiceProvider::class,
    AppServiceProvider::class,
    SystemServiceProvider::class,
    UpdatesServiceProvider::class,
    AccountServiceProvider::class,
    SetupServiceProvider::class,
    SelfCheckServiceProvider::class,
    MailServiceProvider::class,
    IngestServiceProvider::class,
    ProblemsServiceProvider::class,
    ChecksServiceProvider::class,
    IssuesServiceProvider::class,
    ExportServiceProvider::class,
    LiveServiceProvider::class,
    ApiServiceProvider::class,
];

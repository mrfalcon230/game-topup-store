<?php

namespace App\Http\Controllers\Install;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Installer\DatabaseProbe;
use App\Installer\EnvFile;
use App\Installer\Installer;
use App\Installer\Requirements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The seven screens.
 *
 * Each one refuses to render unless the step before it finished, and the
 * check is done against the real state (the .env file, the database, the lock)
 * rather than against the browser session alone, a session that says "done"
 * on a host where nothing was written is not done.
 */
class InstallController extends Controller
{
    public function requirements(): View
    {
        $report = Requirements::run();

        return view('install.requirements', [
            'report' => $report,
            'step' => 'requirements',
            'keyPersisted' => Installer::keyWasPersisted(),
            'locked' => Installer::isLocked(),
            'reenabled' => Installer::reenabled(),
        ]);
    }

    public function database(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('database')) {
            return $redirect;
        }

        $saved = (array) $request->session()->get(Installer::SESSION.'.db', []);

        return view('install.database', [
            'step' => 'database',
            'form' => array_merge([
                'driver' => 'mysql',
                'host' => 'localhost',
                'port' => '3306',
                'database' => '',
                'username' => '',
            ], $saved),
            'result' => null,
            'defaultSqlitePath' => database_path('database.sqlite'),
        ]);
    }

    /**
     * The "اختبر الاتصال" button: the same check the save does, without
     * moving on.
     */
    public function databaseTest(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('database')) {
            return $redirect;
        }

        $input = $this->databaseInput($request);
        $result = DatabaseProbe::test($input);

        return view('install.database', [
            'step' => 'database',
            'form' => $input,
            'result' => $result,
            'defaultSqlitePath' => database_path('database.sqlite'),
        ]);
    }

    public function databaseSave(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('database')) {
            return $redirect;
        }

        $input = $this->databaseInput($request);

        $errors = $this->databaseErrors($input);

        if ($errors !== []) {
            return view('install.database', [
                'step' => 'database',
                'form' => $input,
                'result' => ['ok' => false, 'message' => implode(' ', $errors)],
                'defaultSqlitePath' => database_path('database.sqlite'),
            ]);
        }

        $result = DatabaseProbe::test($input);

        if (! $result['ok']) {
            return view('install.database', [
                'step' => 'database',
                'form' => $input,
                'result' => $result,
                'defaultSqlitePath' => database_path('database.sqlite'),
            ]);
        }

        try {
            $written = Installer::writeEnv($input, $request);
        } catch (\Throwable $e) {
            return view('install.database', [
                'step' => 'database',
                'form' => $input,
                'result' => ['ok' => false, 'message' => $e->getMessage()],
                'defaultSqlitePath' => database_path('database.sqlite'),
            ]);
        }

        // The password stays out of the session on purpose: from here on the
        // file on disk is the only place it lives.
        $request->session()->put(Installer::SESSION.'.db', [
            'driver' => $input['driver'],
            'host' => $input['host'] ?? '',
            'port' => $input['port'] ?? '',
            'database' => $input['database'],
            'username' => $input['username'] ?? '',
        ]);
        $request->session()->put(Installer::SESSION.'.env_written', true);
        $request->session()->put(Installer::SESSION.'.env_key_state', $written['key']);
        $request->session()->put(Installer::SESSION.'.env_written_at', now()->toDateTimeString());
        $request->session()->put(Installer::SESSION.'.probe_version', $result['version'] ?? '');
        $request->session()->put(Installer::SESSION.'.env_mode', $written['env'] ?? 'local');
        $request->session()->put(Installer::SESSION.'.production_reasons', $written['production_reasons'] ?? []);

        return redirect()->route('install.env');
    }

    public function env(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('env')) {
            return $redirect;
        }

        $values = EnvFile::project()->values();

        $shown = [];

        foreach ([
            'APP_ENV', 'APP_DEBUG', 'APP_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT',
            'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'SESSION_DRIVER', 'CACHE_STORE',
            'QUEUE_CONNECTION', 'FILESYSTEM_DISK', 'SESSION_SECURE_COOKIE', 'APP_KEY',
        ] as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key];

            if (in_array($key, ['DB_PASSWORD', 'APP_KEY'], true) && $value !== '') {
                $value = $key === 'APP_KEY'
                    ? Str::limit($value, 14, '…')
                    : str_repeat('•', 8);
            }

            $shown[$key] = $value;
        }

        return view('install.env', [
            'step' => 'env',
            'envPath' => EnvFile::project()->path(),
            'shown' => $shown,
            'keyState' => (string) $request->session()->get(Installer::SESSION.'.env_key_state', ''),
            'writtenAt' => (string) $request->session()->get(Installer::SESSION.'.env_written_at', ''),
            'db' => (array) $request->session()->get(Installer::SESSION.'.db', []),
            'mode' => (string) $request->session()->get(Installer::SESSION.'.env_mode', 'local'),
            'productionReasons' => (array) $request->session()->get(Installer::SESSION.'.production_reasons', []),
        ]);
    }

    public function migrate(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('migrate')) {
            return $redirect;
        }

        return view('install.migrate', [
            'step' => 'migrate',
            'db' => (array) $request->session()->get(Installer::SESSION.'.db', []),
            'result' => null,
        ]);
    }

    public function migrateRun(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('migrate')) {
            return $redirect;
        }

        $result = Installer::migrateAndSeed();

        if ($result['ok']) {
            $request->session()->put(Installer::SESSION.'.migrated', true);
        }

        return view('install.migrate', [
            'step' => 'migrate',
            'db' => (array) $request->session()->get(Installer::SESSION.'.db', []),
            'result' => $result,
        ]);
    }

    public function admin(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('admin')) {
            return $redirect;
        }

        return view('install.admin', [
            'step' => 'admin',
            'form' => (array) $request->session()->get(Installer::SESSION.'.admin', []),
            'problems' => [],
            'message' => null,
        ]);
    }

    public function adminSave(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('admin')) {
            return $redirect;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string'],
        ], [
            'name.required' => 'اكتب اسم الأدمن.',
            'name.min' => 'الاسم قصير أوي.',
            'email.required' => 'اكتب إيميل الأدمن, ده اللي هتدخل بيه.',
            'email.email' => 'الإيميل مش مكتوب صح. مثال: owner@store.com',
            'password.required' => 'اكتب باسورد.',
        ]);

        $problems = Installer::passwordProblems($data['password'], $data['name'], $data['email']);

        if ($problems !== []) {
            return view('install.admin', [
                'step' => 'admin',
                'form' => ['name' => $data['name'], 'email' => $data['email']],
                'problems' => $problems,
                'message' => null,
            ]);
        }

        try {
            $created = Installer::createAdmin($data['name'], $data['email'], $data['password']);
        } catch (\Throwable $e) {
            report($e);

            return view('install.admin', [
                'step' => 'admin',
                'form' => ['name' => $data['name'], 'email' => $data['email']],
                'problems' => [],
                'message' => 'مش قادر أعمل الحساب: '.$e->getMessage(),
            ]);
        }

        if (! $created['ok']) {
            return view('install.admin', [
                'step' => 'admin',
                'form' => ['name' => $data['name'], 'email' => $data['email']],
                'problems' => [],
                'message' => $created['message'],
            ]);
        }

        $request->session()->put(Installer::SESSION.'.admin', [
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        return redirect()->route('install.store');
    }

    public function store(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('store')) {
            return $redirect;
        }

        $db = (array) $request->session()->get(Installer::SESSION.'.db', []);

        return view('install.store', [
            'step' => 'store',
            'form' => array_merge([
                'store_name' => 'توب أب',
                'currency' => 'EGP',
                'support_email' => '',
            ], (array) $request->session()->get(Installer::SESSION.'.store', [])),
            'currencies' => Currency::cases(),
            'products' => $this->productCount(),
            'message' => null,
            'db' => $db,
        ]);
    }

    public function storeSave(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guard('store')) {
            return $redirect;
        }

        $codes = array_map(fn (Currency $c): string => $c->value, Currency::cases());

        $data = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:60'],
            'currency' => ['required', 'string', 'in:'.implode(',', $codes)],
            'support_email' => ['nullable', 'email', 'max:120'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'store_name.required' => 'اكتب اسم المتجر.',
            'store_name.min' => 'اسم المتجر قصير أوي.',
            'currency.in' => 'اختار عملة من القائمة.',
            'support_email.email' => 'إيميل الدعم مش مكتوب صح.',
            'logo.image' => 'الملف ده مش صورة.',
            'logo.mimes' => 'اللوجو لازم PNG أو JPG أو WebP.',
            'logo.max' => 'اللوجو أكبر من ٢ ميجا. صغّره وجرب تاني.',
        ]);

        $logo = null;

        if ($request->hasFile('logo') && $request->file('logo')->isValid()) {
            $file = $request->file('logo');
            $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
            $name = 'logo-'.Str::lower(Str::random(10)).'.'.$extension;

            if (! is_dir(public_path('uploads'))) {
                @mkdir(public_path('uploads'), 0775, true);
            }

            $file->move(public_path('uploads'), $name);
            $logo = 'uploads/'.$name;
        }

        try {
            Installer::saveSettings([
                'store_name' => $data['store_name'],
                'currency' => $data['currency'],
                'support_email' => $data['support_email'] ?? '',
                'logo' => $logo,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return view('install.store', [
                'step' => 'store',
                'form' => ['store_name' => $data['store_name'], 'currency' => $data['currency'], 'support_email' => $data['support_email'] ?? ''],
                'currencies' => Currency::cases(),
                'products' => $this->productCount(),
                'message' => 'مش قادر أحفظ الإعدادات: '.$e->getMessage(),
                'db' => (array) $request->session()->get(Installer::SESSION.'.db', []),
            ]);
        }

        $request->session()->put(Installer::SESSION.'.store', [
            'store_name' => $data['store_name'],
            'currency' => $data['currency'],
            'support_email' => $data['support_email'] ?? '',
        ]);

        // Step seven: the door closes behind you. If this fails the page says
        // so instead of pretending the store is installed.
        $summary = Installer::summary();
        $summary['admin_email'] = (string) $request->session()->get(Installer::SESSION.'.admin.email', '');
        $summary['store_name'] = $data['store_name'];
        $summary['url'] = Installer::detectUrl($request);

        try {
            Installer::lock($summary);
        } catch (\Throwable $e) {
            report($e);

            return view('install.store', [
                'step' => 'store',
                'form' => ['store_name' => $data['store_name'], 'currency' => $data['currency'], 'support_email' => $data['support_email'] ?? ''],
                'currencies' => Currency::cases(),
                'products' => $this->productCount(),
                'message' => $e->getMessage(),
                'db' => (array) $request->session()->get(Installer::SESSION.'.db', []),
            ]);
        }

        Installer::clearCaches();

        $request->session()->put(Installer::SESSION.'.finished_at', now()->toDateTimeString());
        $request->session()->put(Installer::SESSION.'.summary', $summary);

        return redirect()->route('install.done');
    }

    public function done(Request $request): View|RedirectResponse
    {
        $summary = (array) $request->session()->get(Installer::SESSION.'.summary', []);

        if ($summary === []) {
            return redirect()->route('install.requirements');
        }

        return view('install.done', [
            'step' => 'done',
            'summary' => $summary,
            'lockPath' => 'storage/app/installed.lock',
            'mode' => (string) $request->session()->get(Installer::SESSION.'.env_mode', 'local'),
            'productionReasons' => (array) $request->session()->get(Installer::SESSION.'.production_reasons', []),
        ]);
    }

    /**
     * Refuse a step whose ground is not there yet.
     */
    private function guard(string $step): ?RedirectResponse
    {
        $order = array_keys(Installer::STEPS);
        $position = array_search($step, $order, true);

        if ($position === false) {
            return null;
        }

        if ($position >= 1) {
            $report = Requirements::run();

            if ($report['blockers'] > 0) {
                return redirect()->route('install.requirements')
                    ->with('install_error', 'فيه '.$report['blockers'].' مشكلة في المتطلبات لازم تتحل الأول.');
            }
        }

        $session = session(Installer::SESSION, []);

        $needs = [
            'database' => [],
            'env' => ['db'],
            'migrate' => ['db', 'env_written'],
            'admin' => ['db', 'env_written', 'migrated'],
            'store' => ['db', 'env_written', 'migrated', 'admin'],
            'done' => ['finished_at'],
        ];

        foreach ($needs[$step] ?? [] as $key) {
            if (empty($session[$key])) {
                return redirect()->route('install.'.$this->previousStep($step))
                    ->with('install_error', 'الخطوة اللي قبل دي لسه ما خلصتش.');
            }
        }

        // "Done" also has to be true on disk, not only in the session.
        if ($step === 'done' && ! Installer::isLocked()) {
            return redirect()->route('install.store');
        }

        return null;
    }

    private function previousStep(string $step): string
    {
        return match ($step) {
            'env' => 'database',
            'migrate' => 'env',
            'admin' => 'migrate',
            'store' => 'admin',
            'done' => 'store',
            default => 'requirements',
        };
    }

    /**
     * @return array<string, string>
     */
    private function databaseInput(Request $request): array
    {
        $driver = (string) $request->input('driver', 'mysql');

        $input = [
            'driver' => in_array($driver, ['mysql', 'pgsql', 'sqlite'], true) ? $driver : 'mysql',
            'database' => trim((string) $request->input('database', '')),
            'password' => (string) $request->input('password', ''),
        ];

        if ($input['driver'] === 'sqlite') {
            if ($input['database'] === '') {
                $input['database'] = database_path('database.sqlite');
            }

            return $input;
        }

        $input['host'] = trim((string) $request->input('host', 'localhost'));
        $input['port'] = trim((string) $request->input('port', $input['driver'] === 'mysql' ? '3306' : '5432'));
        $input['username'] = trim((string) $request->input('username', ''));

        return $input;
    }

    /**
     * @param  array<string, string>  $input
     * @return list<string>
     */
    private function databaseErrors(array $input): array
    {
        $errors = [];

        if ($input['database'] === '') {
            $errors[] = $input['driver'] === 'sqlite'
                ? 'اكتب مسار ملف SQLite.'
                : 'اكتب اسم الداتابيز.';
        }

        if ($input['driver'] !== 'sqlite') {
            if (($input['host'] ?? '') === '') {
                $errors[] = 'اكتب هوست الداتابيز (غالبًا localhost).';
            }

            $port = (int) ($input['port'] ?? 0);

            if ($port < 1 || $port > 65535) {
                $errors[] = 'البورت لازم رقم بين 1 و 65535.';
            }

            if (($input['username'] ?? '') === '') {
                $errors[] = 'اكتب اسم مستخدم الداتابيز.';
            }
        }

        return $errors;
    }

    private function productCount(): int
    {
        try {
            Installer::applyEnvDatabase();

            return \App\Models\Product::query()->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}

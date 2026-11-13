<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'locale' => app()->getLocale(),
            'translations' => fn (): array => $this->translations(app()->getLocale()),
        ];
    }

    /**
     * Плоский словарь переводов текущей локали: `['common.welcome' => 'Добро пожаловать']`.
     *
     * Отсутствующие в текущей локали ключи подставляются из fallback-локали
     * (TZ_DEVELOPER.md 10.2, TZ_AI 1.3). Значения из lang/{locale}/*.php.
     *
     * @return array<string, string>
     */
    protected function translations(string $locale): array
    {
        return [
            ...$this->loadTranslations((string) config('app.fallback_locale', 'en')),
            ...$this->loadTranslations($locale),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function loadTranslations(string $locale): array
    {
        $path = lang_path($locale);

        if (! is_dir($path)) {
            return [];
        }

        $translations = [];

        foreach (File::files($path) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $lines = require $file->getPathname();

            if (! is_array($lines)) {
                continue;
            }

            foreach (Arr::dot($lines) as $key => $value) {
                if (is_string($value)) {
                    $translations[$file->getFilenameWithoutExtension().'.'.$key] = $value;
                }
            }
        }

        return $translations;
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * The styles and scripts of every page, joined into public/build so a first visit asks for few files. Bootstrap keeps only
 * the styles whose names appear in the code. After a change run `php artisan cmms:assets`; AssetBundleTest reminds you.
 */
final class AssetBundle
{
    private const SCRIPTS = [
        'lib/bootstrap/dist/js/bootstrap.bundle.min.js', 'js/image-resize.js', 'js/submit-once.js', 'js/form-dialog.js',
        'js/push.js', 'js/live.js', 'js/navpane.js', 'js/combo-select.js', 'js/preload.js',
    ];

    private const STYLES = [
        'app.css' => 'lib/bootstrap/dist/css/bootstrap.min.css',
        'app.rtl.css' => 'lib/bootstrap/dist/css/bootstrap.rtl.min.css',
    ];

    /** Names that Bootstrap's script gives to menus, messages and folding parts while they open and close. */
    private const SET_BY_BOOTSTRAP = ['active', 'collapsed', 'collapsing', 'disabled', 'dropend', 'dropstart', 'dropup', 'fade', 'hide', 'hiding', 'show', 'showing'];

    public static function url(string $name): string
    {
        if (app()->isLocal() && self::isOutdated($name)) {
            self::write();
        }

        return Asset::url('build/'.$name);
    }

    public static function write(): void
    {
        File::ensureDirectoryExists(public_path('build'));
        foreach (self::build() as $name => $contents) {
            File::replace(public_path('build/'.$name), $contents);
        }
    }

    /** @return array<string, string> file name => contents */
    public static function build(): array
    {
        [$names, $beginnings] = self::namesInCode();
        $files = ['app.js' => implode(";\n", array_map(self::read(...), self::SCRIPTS))];
        foreach (self::STYLES as $name => $bootstrap) {
            $files[$name] = self::keepUsed(self::read($bootstrap), $names, $beginnings)."\n".self::read('css/site.css');
        }

        return $files;
    }

    private static function isOutdated(string $name): bool
    {
        $sources = str_ends_with($name, '.js') ? self::SCRIPTS : ['css/site.css', self::STYLES[$name]];

        return max(array_map(fn (string $path) => filemtime(public_path($path)), $sources)) > (int) @filemtime(public_path('build/'.$name));
    }

    private static function read(string $path): string
    {
        return trim(preg_replace('~/[/*]# sourceMappingURL=\S+( \*/)?~', '', str_replace("\r\n", "\n", File::get(public_path($path)))));
    }

    /** @return array{array<string, true>, list<string>} every word of the code, and the beginnings of names put together like 'alert-'.$type */
    private static function namesInCode(): array
    {
        $code = File::get(base_path('vendor/laravel/framework/src/Illuminate/Pagination/resources/views/bootstrap-5.blade.php'));
        foreach (File::allFiles([resource_path('views'), app_path(), public_path('js')]) as $file) {
            $code .= "\n".$file->getContents();
        }
        preg_match_all('/[a-z][\w-]*/i', $code, $words);
        preg_match_all('/[a-z]+(?:-[a-z]+)*-(?=[\'"`{$])/', $code, $beginnings);

        return [array_fill_keys([...$words[0], ...self::SET_BY_BOOTSTRAP], true), array_values(array_unique($beginnings[0]))];
    }

    /**
     * @param  array<string, true>  $names
     * @param  list<string>  $beginnings
     */
    private static function keepUsed(string $css, array $names, array $beginnings): string
    {
        $isUsed = function (string $selector) use ($names, $beginnings): bool {
            preg_match_all('/\.([a-z][\w-]*)/i', preg_replace('/:not\([^)]*\)/', '', $selector), $classes);

            return array_all($classes[1], fn (string $class) => isset($names[$class]) || array_any($beginnings, fn (string $start) => str_starts_with($class, $start)));
        };

        return preg_replace_callback('/([^{}]+)(\{(?:[^{}]++|(?2))*+\})/', function (array $rule) use ($names, $beginnings, $isUsed): string {
            [$whole, $selectors, $body] = $rule;
            if (str_starts_with($selectors, '@media')) {
                $inside = self::keepUsed(substr($body, 1, -1), $names, $beginnings);

                return $inside === '' ? '' : $selectors.'{'.$inside.'}';
            }
            if (str_starts_with($selectors, '@')) {
                return $whole;
            }
            $kept = array_filter(preg_split('/,(?![^(]*\))/', $selectors), $isUsed);

            return $kept === [] ? '' : implode(',', $kept).$body;
        }, $css);
    }
}

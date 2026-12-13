<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A class used without its import resolves inside the current namespace and fails only when that
 * line runs, so every `Name::` and `new Name` in app/ is checked here.
 */
class ClassReferencesTest extends TestCase
{
    public function test_every_class_used_in_app_is_imported_or_in_the_same_namespace(): void
    {
        $app = dirname(__DIR__, 2) . '/app';
        $missing = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = file_get_contents($file);
            if (!preg_match('/^namespace\s+([^;]+);/m', $source, $namespace)) {
                continue;
            }
            $imports = $this->imports($source);
            $tokens = array_values(array_filter(
                \PhpToken::tokenize($source),
                fn ($token) => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])
            ));

            foreach ($tokens as $i => $token) {
                $previous = $tokens[$i - 1] ?? null;
                $isStatic = isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_DOUBLE_COLON);
                $isNew = $previous && $previous->is([T_NEW, T_INSTANCEOF]);
                $name = strtolower($token->text);

                if (!$token->is(T_STRING) || (!$isStatic && !$isNew) || in_array($name, ['self', 'parent'])
                    || isset($imports[$name]) || ($previous && $previous->is([T_OBJECT_OPERATOR, T_DOUBLE_COLON]))) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($namespace[1] . '\\' . $token->text, strlen('App\\')));
                if (!is_file("$app/$relative.php")) {
                    $missing[] = substr($file->getPathname(), strlen($app) + 1) . ':' . $token->line . ' ' . $token->text;
                }
            }
        }

        sort($missing);
        $this->assertSame([], $missing);
    }

    /** Mobile API and demo code that names models this project never shipped. Not admin pages. */
    private const KNOWN_MISSING = [
        'app/Http/Controllers/Api/V2/GeneralSettingController.php',
        'app/Http/Controllers/Api/V2/HomeCategoryController.php',
        'app/Http/Controllers/Api/V2/PurchaseHistoryDetailController.php',
        'app/Http/Controllers/DemoController.php',
    ];

    public function test_every_app_class_imported_in_app_exists(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/app", \FilesystemIterator::SKIP_DOTS)) as $file) {
            $source = file_get_contents($file);
            preg_match_all('/^use\s+App\\\\([A-Za-z0-9_\\\\]+)/m', $source, $uses);
            foreach ($uses[1] as $class) {
                $short = preg_quote(basename(str_replace('\\', '/', $class)), '/');
                if (!preg_match('/\bnew\s+' . $short . '\b|\b' . $short . '::/', $source)) {
                    continue; // an unused import never loads anything
                }
                $path = str_replace('\\', '/', rtrim($class, '\\'));
                $target = "$root/app/$path.php";
                $declares = is_file($target) && preg_match(
                    '/^\s*(?:abstract\s+|final\s+)?(?:class|interface|trait)\s+' . basename($path) . '\b/m',
                    file_get_contents($target)
                );
                $relative = substr($file->getPathname(), strlen($root) + 1);
                if (!$declares && !is_dir("$root/app/$path") && !in_array($relative, self::KNOWN_MISSING, true)) {
                    $missing[] = $relative . ' App\\' . $class;
                }
            }
        }

        sort($missing);
        $this->assertSame([], $missing);
    }

    /** @return array<string, true> lower-cased short names made available by `use` */
    private function imports(string $source): array
    {
        $imports = [];
        preg_match_all('/^use\s+([^;{(]+?)(?:\s+as\s+(\w+))?\s*;/m', $source, $single, PREG_SET_ORDER);
        foreach ($single as $use) {
            $parts = explode('\\', $use[1]);
            $imports[strtolower($use[2] ?? end($parts))] = true;
        }
        preg_match_all('/^use\s+[^;{]+\\\\\{([^}]+)\}/m', $source, $groups, PREG_SET_ORDER);
        foreach ($groups as $group) {
            foreach (explode(',', $group[1]) as $name) {
                $imports[strtolower(trim(preg_replace('/.*\s+as\s+/', '', $name)))] = true;
            }
        }

        return $imports;
    }
}

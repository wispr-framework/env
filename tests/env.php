<?php

declare(strict_types=1);

/**
 * The env cache: `env:cache` after an edit must carry the new value, not write the
 * old cache back. Standalone — no autoloader, no network; Dotenv is stubbed below
 * because a package's own tests run in a checkout with nothing installed.
 */

namespace Dotenv {
    final class Dotenv
    {
        private function __construct(private readonly string $root)
        {
        }

        public static function createUnsafeImmutable(string $root): self
        {
            return new self($root);
        }

        public function safeLoad(): void
        {
            $file = rtrim($this->root, '/') . '/.env';

            if (!is_file($file)) {
                return;
            }

            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);

                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }

                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = trim(trim($value), "\"'");

                if ($key === '') {
                    continue;
                }

                $_ENV[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
    }
}

namespace {
    require __DIR__ . '/../src/Env.php';

    use Wispr\Env\Env;

    $pass = 0;
    $fail = 0;

    function check(string $label, bool $ok, string $detail = ''): void
    {
        global $pass, $fail;

        if ($ok) {
            $pass++;
            echo "  ok   $label\n";

            return;
        }

        $fail++;
        echo "  FAIL $label" . ($detail === '' ? '' : " ($detail)") . "\n";
    }

    $root = sys_get_temp_dir() . '/wispr-env-' . bin2hex(random_bytes(5));
    mkdir($root, 0o775, true);

    register_shutdown_function(static function () use ($root): void {
        @unlink($root . '/var/cache/env.php');
        @rmdir($root . '/var/cache');
        @rmdir($root . '/var');
        @unlink($root . '/.env');
        @rmdir($root);
    });

    $writeEnv = static function (string $content) use ($root): void {
        file_put_contents($root . '/.env', $content);
    };

    /** @return array<string, string> */
    $cache = static function () use ($root): array {
        $path = Env::cachePath($root);

        return is_file($path) ? (array) require $path : [];
    };

    echo "first cache\n";
    $writeEnv("APP_ENV=dev\nMAIL_FROM=a@example.com\n");
    $count = Env::cache($root);
    $values = $cache();
    check('env:cache writes the declared keys', $count === 2 && ($values['MAIL_FROM'] ?? null) === 'a@example.com');
    check('the cache file holds the values', Env::isCached($root) && ($values['APP_ENV'] ?? null) === 'dev');
    check('the process sees them too', getenv('MAIL_FROM') === 'a@example.com');

    echo "\nediting .env and caching again\n";
    $writeEnv("APP_ENV=prod\nMAIL_FROM=b@example.com\nNEW_KEY=1\n");
    Env::cache($root);
    $values = $cache();
    check('a changed value lands in the cache', ($values['MAIL_FROM'] ?? null) === 'b@example.com', $values['MAIL_FROM'] ?? 'absent');
    check('a new key lands in the cache', ($values['NEW_KEY'] ?? null) === '1');
    check('the process sees the new value', getenv('MAIL_FROM') === 'b@example.com');

    echo "\na key removed from .env\n";
    $writeEnv("NEW_KEY=2\n");
    Env::cache($root);
    $values = $cache();
    check('it leaves the cache', !array_key_exists('MAIL_FROM', $values));
    check('the remaining key is updated', ($values['NEW_KEY'] ?? null) === '2');
    check('the key count follows the file', count($values) === 1, (string) count($values));

    echo "\nclear\n";
    check('clear() removes the cache', Env::clear($root) === true && !Env::isCached($root));
    check('clear() on nothing answers false', Env::clear($root) === false);

    echo "\nload() still prefers an existing cache\n";
    $writeEnv("APP_ENV=dev\n");
    Env::cache($root);
    $writeEnv("APP_ENV=prod\n");
    Env::load($root);   // no refresh: the cache is the truth, the .env edit is ignored
    check('load() keeps the cached value until env:clear', getenv('APP_ENV') === 'dev');

    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

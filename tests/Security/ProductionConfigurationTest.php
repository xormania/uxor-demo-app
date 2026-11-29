<?php

// Ported from xormania/uxor 0.3.5 (fee660e9f9ef67b88a30fb850c8f6fd344d9b6b0), demo/tests/Security/ProductionConfigurationTest.php.
// Changes: the two committed secrets are the app's own, read from its .env.dev and .env.test; the two cases of
// the source's production image are not ported, since the app has no production image: it runs nowhere as a hosted
// instance, and bin/check-no-dev boots it after composer install --no-dev.

namespace App\Tests\Security;

use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\UX\Toolkit\UXToolkitBundle;

final class ProductionConfigurationTest extends TestCase
{
    #[DataProvider('unsafeProductionEnvironment')]
    public function testProductionRefusesAnAccidentalDeployment(bool $allowed, ?string $secret, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        self::withEnvironment($allowed, $secret, static function (): void {
            (new Kernel('prod', false))->boot();
        });
    }

    /** @return iterable<string, array{bool, string|null, string}> */
    public static function unsafeProductionEnvironment(): iterable
    {
        $strong = str_repeat('a', 64);

        yield 'no explicit opt-in' => [false, $strong, 'development-only'];
        yield 'no secret' => [true, null, 'unique APP_SECRET'];
        yield 'short secret' => [true, str_repeat('a', 31), 'unique APP_SECRET'];
        yield 'committed development secret' => [true, self::committedSecret('.env.dev'), 'unique APP_SECRET'];
        yield 'committed test secret' => [true, self::committedSecret('.env.test'), 'unique APP_SECRET'];
    }

    public function testAnExplicitProductionBootHasNoDevelopmentToolkitOrProfiler(): void
    {
        self::withEnvironment(true, str_repeat('production-secret-', 4), static function (): void {
            $kernel = new Kernel('prod', false);
            $kernel->boot();

            try {
                self::assertSame('prod', $kernel->getEnvironment());
                self::assertNotContains(UXToolkitBundle::class, array_map('get_class', $kernel->getBundles()));
                self::assertFalse(self::hasService($kernel->getContainer(), 'profiler'));
            } finally {
                $kernel->shutdown();
            }
        });
    }

    /** The APP_SECRET a committed environment file of the app holds. */
    private static function committedSecret(string $file): string
    {
        $values = (new Dotenv())->parse((string) file_get_contents(\dirname(__DIR__, 2).'/'.$file), $file);
        self::assertIsString($values['APP_SECRET'] ?? null, $file.' holds an APP_SECRET');
        self::assertNotSame('', $values['APP_SECRET'], $file.'\'s APP_SECRET is not empty');

        return $values['APP_SECRET'];
    }

    private static function hasService(ContainerInterface $container, string $id): bool
    {
        return $container->has($id);
    }

    private static function withEnvironment(bool $allowed, ?string $secret, \Closure $callback): void
    {
        $values = [
            'UXOR_DEMO_ALLOW_PRODUCTION' => $allowed ? '1' : '0',
            'APP_SECRET' => $secret,
        ];
        $previous = [];
        foreach ($values as $name => $value) {
            $previous[$name] = [
                'server' => array_key_exists($name, $_SERVER) ? $_SERVER[$name] : null,
                'server_exists' => array_key_exists($name, $_SERVER),
                'env' => array_key_exists($name, $_ENV) ? $_ENV[$name] : null,
                'env_exists' => array_key_exists($name, $_ENV),
                'process' => getenv($name),
            ];
            if (null === $value) {
                unset($_SERVER[$name], $_ENV[$name]);
                putenv($name);
            } else {
                $_SERVER[$name] = $_ENV[$name] = $value;
                putenv("{$name}={$value}");
            }
        }

        try {
            $callback();
        } finally {
            foreach ($previous as $name => $value) {
                if ($value['server_exists']) {
                    $_SERVER[$name] = $value['server'];
                } else {
                    unset($_SERVER[$name]);
                }
                if ($value['env_exists']) {
                    $_ENV[$name] = $value['env'];
                } else {
                    unset($_ENV[$name]);
                }
                false === $value['process'] ? putenv($name) : putenv("{$name}={$value['process']}");
            }
        }
    }
}

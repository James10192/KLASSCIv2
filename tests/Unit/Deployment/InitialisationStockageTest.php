<?php

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class InitialisationStockageTest extends TestCase
{
    public static function cas(): array
    {
        return [
            'nouvelle instance' => ['new', 0],
            'lien relatif conserve' => ['relative', 0],
            'lien absolu valide conserve' => ['absolute', 0],
            'lien casse refuse' => ['broken', 1],
            'autre instance refusee' => ['other', 1],
            'dossier reel conserve' => ['directory', 1],
            'stockage externe refuse' => ['external', 1],
        ];
    }

    #[DataProvider('cas')]
    public function test_initialisation_isolee(string $mode, int $code): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Comportement Unix/LWS.');
        }

        $temp = sys_get_temp_dir().'/klassci-init-'.bin2hex(random_bytes(8));
        $root = $temp.'/tenant';
        $target = $root.'/storage/app/public';
        $link = $root.'/public/storage';
        $other = $temp.'/autre';
        try {
            mkdir($root.'/bin/deploy', 0700, true);
            mkdir($root.'/public', 0700, true);
            mkdir($root.'/storage/app', 0700, true);
            mkdir($other, 0700, true);
            file_put_contents($other.'/sentinelle', 'intact');
            copy(dirname(__DIR__, 3).'/bin/deploy/init_storage.php', $root.'/bin/deploy/init_storage.php');

            if ($mode === 'external') {
                symlink($other, $target);
            } elseif ($mode !== 'new') {
                mkdir($target, 0700);
            }
            match ($mode) {
                'relative' => symlink('../storage/app/public', $link),
                'absolute' => symlink($target, $link),
                'broken' => symlink('../obsolete', $link),
                'other' => symlink($other, $link),
                'directory' => mkdir($link, 0700),
                default => null,
            };

            $avant = is_link($link) ? readlink($link) : null;
            $process = new Process([PHP_BINARY, $root.'/bin/deploy/init_storage.php']);
            $process->setTimeout(10);
            $process->run();
            self::assertSame($code, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            clearstatcache(true);
            self::assertSame(['sentinelle'], array_values(array_diff(scandir($other), ['.', '..'])));
            self::assertSame('intact', file_get_contents($other.'/sentinelle'));
            if ($code === 0) {
                self::assertSame($target, realpath($link));
                self::assertSame($avant ?? '../storage/app/public', readlink($link));
                self::assertFileExists($target.'/logos/esbtp-logo.svg');
            } else {
                self::assertSame($avant, is_link($link) ? readlink($link) : null);
                self::assertDirectoryDoesNotExist($target.'/logos');
                self::assertStringNotContainsString('INITIALISATION TERMINÉE', $process->getOutput());
                if ($mode === 'directory') {
                    self::assertTrue(is_dir($link) && !is_link($link));
                }
            }
        } finally {
            if (is_dir($temp)) {
                $items = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($temp, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($items as $item) {
                    if ($item->isLink() || !$item->isDir()) {
                        unlink($item->getPathname());
                    } else {
                        rmdir($item->getPathname());
                    }
                }
                rmdir($temp);
            }
        }
    }
}

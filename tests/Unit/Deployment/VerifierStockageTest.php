<?php

namespace Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class VerifierStockageTest extends TestCase
{
    public static function cas(): array
    {
        return [
            'relatif' => ['relative', 0, 'STORAGE_OK'],
            'absolu valide' => ['absolute', 0, 'STORAGE_LINK_NON_CANONICAL'],
            'absent' => ['missing', 1, 'STORAGE_LINK_MISSING_OR_NOT_SYMLINK'],
            'casse' => ['broken', 1, 'STORAGE_LINK_BROKEN'],
            'autre tenant' => ['other', 1, 'STORAGE_LINK_WRONG_TARGET'],
            'dossier reel' => ['directory', 1, 'STORAGE_LINK_MISSING_OR_NOT_SYMLINK'],
            'cible externe' => ['external', 1, 'STORAGE_TARGET_INVALID'],
            'racine avec espaces' => ['spaces', 0, 'STORAGE_OK'],
        ];
    }

    #[DataProvider('cas')]
    public function test_preflight_ne_modifie_rien(string $mode, int $code, string $message): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Préflight des liens symboliques Unix/LWS.');
        }

        $temp = sys_get_temp_dir().'/klassci-stockage-'.bin2hex(random_bytes(8));
        $root = $temp.($mode === 'spaces' ? '/tenant test' : '/tenant');
        $target = $root.'/storage/app/public';
        $link = $root.'/public/storage';
        $other = $temp.'/autre-tenant';
        try {
            mkdir($root.'/bin/deploy', 0700, true);
            mkdir($root.'/public', 0700, true);
            mkdir($root.'/storage/app', 0700, true);
            mkdir($other, 0700, true);
            copy(dirname(__DIR__, 3).'/bin/deploy/verifier-stockage.php', $root.'/bin/deploy/verifier-stockage.php');

            if ($mode === 'external') {
                self::assertTrue(symlink($other, $target));
            } else {
                mkdir($target, 0700);
            }

            match ($mode) {
                'absolute' => symlink($target, $link),
                'broken' => symlink('../obsolete', $link),
                'other' => symlink($other, $link),
                'directory' => mkdir($link, 0700),
                'missing' => null,
                default => symlink('../storage/app/public', $link),
            };

            $before = [is_link($link), is_link($link) ? readlink($link) : null, file_exists($link)];
            $process = new Process([PHP_BINARY, $root.'/bin/deploy/verifier-stockage.php']);
            $process->setTimeout(10);
            $process->run();
            self::assertSame($code, $process->getExitCode(), $process->getErrorOutput());
            self::assertStringContainsString($message, $process->getOutput().$process->getErrorOutput());
            clearstatcache(true);
            self::assertSame($before, [is_link($link), is_link($link) ? readlink($link) : null, file_exists($link)]);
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

<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The root .htaccess sends plain http to https. In .htaccess context a
 * folder that turns on its own RewriteEngine replaces the parent's rules,
 * so every such folder must say RewriteOptions InheritBefore (issue 973).
 */
class HtaccessHttpsTest extends Unit
{
    private const string WWWROOT = __DIR__ . '/../../wwwroot';

    public function testTheRootRedirectsPlainHttpToHttps(): void
    {
        $root = (string) file_get_contents(self::WWWROOT . '/.htaccess');

        $this->assertMatchesRegularExpression('/RewriteCond\s+%\{HTTPS\}\s+!=on/i', $root);
        $this->assertMatchesRegularExpression('#RewriteRule\s+\^\s+https://%\{HTTP_HOST\}%\{REQUEST_URI\}\s+\[R=301,L\]#', $root);
    }

    public function testEveryFolderThatRewritesKeepsTheRootRedirect(): void
    {
        $checked = 0;
        foreach ($this->folderHtaccessFiles() as $path) {
            $text = (string) file_get_contents($path);
            if (preg_match('/^\s*RewriteEngine\s+on\b/mi', $text) !== 1) {
                continue;
            }
            $checked++;
            $this->assertMatchesRegularExpression(
                '/^\s*RewriteOptions\s+InheritBefore\b/mi',
                $text,
                substr($path, strlen(self::WWWROOT)) . ' turns on RewriteEngine without RewriteOptions InheritBefore',
            );
        }

        $this->assertGreaterThan(0, $checked);
    }

    /**
     * @return list<string> every .htaccess under wwwroot except the root's own
     */
    private function folderHtaccessFiles(): array
    {
        $found = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::WWWROOT, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getFilename() !== '.htaccess' || $file->getPath() === self::WWWROOT) {
                continue;
            }
            $found[] = $file->getPathname();
        }

        return $found;
    }
}

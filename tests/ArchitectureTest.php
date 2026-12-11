<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ArchitectureTest extends TestCase
{
    public function test_the_domain_depends_on_no_other_layer(): void
    {
        $this->assertLayerAvoids(
            'Domain',
            ['App\\Service', 'App\\Http', 'App\\Repository', 'Slim', 'Psr'],
        );
    }

    public function test_the_service_layer_does_not_depend_on_the_web_layer(): void
    {
        $this->assertLayerAvoids('Service', ['App\\Http', 'Slim', 'Psr']);
    }

    /**
     * @param string[] $forbiddenNamespaces
     */
    private function assertLayerAvoids(string $layer, array $forbiddenNamespaces): void
    {
        $directory = dirname(__DIR__) . '/src/' . $layer;
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        $this->assertNotEmpty($files, "No PHP files found in src/{$layer}");

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertNotFalse($source);

            foreach ($forbiddenNamespaces as $namespace) {
                $this->assertStringNotContainsString(
                    $namespace,
                    $source,
                    sprintf('src/%s must not depend on %s (found in %s)', $layer, $namespace, basename($file)),
                );
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\App;

use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\Testing\Kernel\InstalledPackagesRoot;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * A kernel with the runtime bundle and no module. `$config` adds or overrides extension configuration, by extension
 * name; `$services` are the application's own services (id => [class, factory or null, tags]); `$withoutBundles`
 * leaves bundles out of the kernel.
 */
final class RuntimeKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, array<string, mixed>>             $config
     * @param array<string, array{class-string, array{class-string, string}|null, list<string>}> $services
     * @param list<class-string>                                                                 $withoutBundles
     */
    public function __construct(private readonly array $config = [], private readonly array $services = [], private readonly array $withoutBundles = [])
    {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        foreach ([new FrameworkBundle(), new DoctrineBundle(), new EcotoneSymfonyBundle(), new ArchIMRuntimeBundle()] as $bundle) {
            if (!\in_array($bundle::class, $this->withoutBundles, true)) {
                yield $bundle;
            }
        }
    }

    public function getProjectDir(): string
    {
        return InstalledPackagesRoot::in(\dirname(__DIR__, 4) . '/vendor', $this->root());
    }

    public function getCacheDir(): string
    {
        return $this->root() . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->root() . '/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $config = array_replace_recursive([
            'framework' => ['test' => true, 'secret' => 'test', 'http_method_override' => false],
            'doctrine' => ['dbal' => ['url' => 'pgsql://archim:archim@localhost:55432/archim_test', 'server_version' => '18']],
            'ecotone' => ['loadSrcNamespaces' => false, 'failFast' => false],
            'archim_runtime' => ['service_name' => 'runtime', 'amqp_dsn' => 'amqp://archim:archim@localhost:55672'],
        ], $this->config);
        if (isset($this->config['doctrine'])) {
            $config['doctrine'] = $this->config['doctrine'];
        }
        $loaded = ['doctrine' => DoctrineBundle::class, 'ecotone' => EcotoneSymfonyBundle::class];
        foreach ($loaded as $extension => $bundle) {
            if (\in_array($bundle, $this->withoutBundles, true)) {
                unset($config[$extension]);
            }
        }
        foreach ($config as $extension => $values) {
            $container->extension($extension, $values);
        }
        $services = $container->services();
        foreach ($this->services as $id => [$class, $factory, $tags]) {
            $service = $services->set($id, $class);
            if ($factory !== null) {
                $service->factory($factory);
            }
            foreach ($tags as $tag) {
                $service->tag($tag);
            }
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void {}

    /**
     * One directory per run and configuration: kernels configured differently do not share a container, and a run
     * never boots a container compiled from the code of an earlier one. The run's directory is removed when it ends.
     */
    private function root(): string
    {
        static $run = null;
        if ($run === null) {
            $run = sys_get_temp_dir() . '/archim-runtime-symfony-bundle/' . getmypid() . '-' . bin2hex(random_bytes(4));
            register_shutdown_function(static function () use ($run): void {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($run, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach (is_dir($run) ? $files : [] as $file) {
                    $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
                is_dir($run) && rmdir($run);
            });
        }

        return $run . '/' . hash('xxh128', serialize([$this->config, $this->services, $this->withoutBundles]));
    }
}

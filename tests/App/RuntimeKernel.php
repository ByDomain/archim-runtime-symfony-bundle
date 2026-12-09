<?php

declare(strict_types=1);

namespace ArchIM\RuntimeSymfonyBundle\App;

use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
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
 * leaves bundles out of the kernel; `/labels/v1/` is the prefix of an API, configured with a trailing slash. Its routes are the runtime's, and `/labels/v1/failures/{failure}` (a route of an API)
 * and `/app/failures/{failure}` (one of the application) failing as `FailingController` is told. Its `logger` is a
 * `RecordingLogger`.
 */
final class RuntimeKernel extends Kernel
{
    use MicroKernelTrait;

    /** Every kernel compiles its own container, so that the coverage of a bundle's wiring is each test's own. */
    private readonly string $instance;

    /**
     * @param array<string, array<string, mixed>>             $config
     * @param array<string, array{class-string, array{class-string, string}|null, list<string>}> $services
     * @param list<class-string>                                                                 $withoutBundles
     */
    public function __construct(private readonly array $config = [], private readonly array $services = [], private readonly array $withoutBundles = [])
    {
        parent::__construct('test', false);
        $this->instance = bin2hex(random_bytes(8));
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
            'archim_runtime' => ['service_name' => 'runtime', 'amqp_dsn' => 'amqp://archim:archim@localhost:55672', 'api_prefixes' => ['/labels/v1/']],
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
        $services->set(FailingController::class)->tag('controller.service_arguments');
        $services->set('logger', RecordingLogger::class)->public();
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

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@ArchIMRuntimeBundle/config/routes.php');
        $routes->add('labels_failure', '/labels/v1/failures/{failure}')->controller(FailingController::class)->methods(['GET'])->defaults(HttpApi::DEFAULTS);
        $routes->add('app_failure', '/app/failures/{failure}')->controller(FailingController::class);
    }

    /**
     * One directory per run and kernel: no kernel boots a container compiled for another configuration or from the code
     * of an earlier run, and the coverage of the bundles' wiring is attributed to every test that boots a kernel, as
     * mutation testing needs. The run's directory is removed when it ends.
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

        return $run . '/' . $this->instance;
    }
}

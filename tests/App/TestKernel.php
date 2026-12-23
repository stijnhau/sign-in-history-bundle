<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\SignInHistoryBundle\Service\LinkedAccounts;
use Stijnhau\SignInHistoryBundle\Service\SignInHistory;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Stijnhau\SignInHistoryBundle\StijnhauSignInHistoryBundle;
use Stijnhau\SignInHistoryBundle\Tests\App\Entity\SignInRecord;
use Stijnhau\SignInHistoryBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Environment;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new DoctrineBundle();
        yield new StijnhauSignInHistoryBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_sign_in_history_bundle_tests/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_sign_in_history_bundle_tests/log';
    }

    public function page(Environment $twig): Response
    {
        return new Response($twig->createTemplate('<html><head>{{ sign_in_device_check() }}</head></html>')->render());
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'messenger' => ['buses' => ['messenger.bus.default' => null]],
        ]);
        $container->extension('security', [
            'password_hashers' => [User::class => 'plaintext'],
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'name']]],
            'firewalls' => ['main' => [
                'provider' => 'users',
                'json_login' => ['check_path' => '/login'],
                'switch_user' => ['role' => 'ROLE_ADMIN'],
            ]],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => '%env(default:sqlite:TEST_DATABASE_URL)%'],
            'orm' => [
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore',
                'mappings' => ['TestApp' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Entity',
                    'prefix' => 'Stijnhau\SignInHistoryBundle\Tests\App\Entity',
                ]],
            ],
        ]);
        $container->parameters()->set('sqlite', 'sqlite:///:memory:');
        $container->extension('stijnhau_sign_in_history', [
            'user_class' => User::class,
            'record_class' => SignInRecord::class,
        ]);
        $services = $container->services();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
        // The bundle's services are private and unused here, so they'd be removed.
        foreach ([SignInRecorder::class, SignInHistory::class, LinkedAccounts::class] as $service) {
            $services->alias('test.'.$service, $service)->public();
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@StijnhauSignInHistoryBundle/config/routes.php')->prefix('/security');
        $routes->add('login', '/login')->controller([self::class, 'page']);
        $routes->add('page', '/page')->controller([self::class, 'page']);
    }
}

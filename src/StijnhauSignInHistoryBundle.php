<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle;

use Stijnhau\SignInHistoryBundle\Controller\DeviceCheckController;
use Stijnhau\SignInHistoryBundle\EventListener\SignInListener;
use Stijnhau\SignInHistoryBundle\Messenger\PurgeSignInRecords;
use Stijnhau\SignInHistoryBundle\Messenger\PurgeSignInRecordsHandler;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;
use Stijnhau\SignInHistoryBundle\Service\DeviceCheck;
use Stijnhau\SignInHistoryBundle\Service\LinkedAccounts;
use Stijnhau\SignInHistoryBundle\Service\SignInHistory;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Stijnhau\SignInHistoryBundle\Twig\DeviceCheckExtension;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_sign_in_history:
 *     user_class: App\Entity\User            # implements SignInUserInterface
 *     record_class: App\Entity\SignInRecord  # extends AbstractSignInRecord
 *     retention: 90 days                     # how long records are kept
 *     dedupe_window: 24 hours                # the same IP address and device again: no new record
 *     csrf_token_id: device_check
 *     canvas_text: 'Sign-in 🎲 42'           # drawn to tell devices apart; changing it changes every fingerprint
 */
final class StijnhauSignInHistoryBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_sign_in_history';

    public function configure(DefinitionConfigurator $definition): void
    {
        $isPeriod = static function (string $value): bool {
            try {
                $now = new \DateTimeImmutable();

                return $now->modify('-'.$value) < $now;
            } catch (\DateMalformedStringException) {
                return false;
            }
        };

        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('record_class')->isRequired()->cannotBeEmpty()->end()
                ->stringNode('retention')->defaultValue('90 days')
                    ->validate()->ifFalse($isPeriod)->thenInvalid('%s is not a period such as "90 days".')->end()
                ->end()
                ->stringNode('dedupe_window')->defaultValue('24 hours')
                    ->validate()->ifFalse($isPeriod)->thenInvalid('%s is not a period such as "24 hours".')->end()
                ->end()
                ->scalarNode('csrf_token_id')->defaultValue('device_check')->cannotBeEmpty()->end()
                ->scalarNode('canvas_text')->defaultValue('Sign-in 🎲 42')->cannotBeEmpty()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[SignInUserInterface::class] = $config['user_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauSignInHistoryBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\SignInHistoryBundle\Model',
                ],
            ],
        ]]);

        if (interface_exists(AssetMapperInterface::class)) {
            $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => [__DIR__.'/../assets' => '@stijnhau/sign-in-history-bundle']]]);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (class_exists($config['record_class']) && !is_subclass_of($config['record_class'], AbstractSignInRecord::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_sign_in_history.record_class (%s) must extend %s.', $config['record_class'], AbstractSignInRecord::class));
        }

        $services = $container->services()->defaults()->private();

        $services->set(SignInRecorder::class)
            ->args([service('doctrine.orm.entity_manager'), service('clock'), $config['record_class'], $config['dedupe_window']]);
        $services->set(SignInHistory::class)
            ->args([service('doctrine.orm.entity_manager'), service('clock'), $config['record_class'], $config['retention']]);
        $services->set(LinkedAccounts::class)
            ->args([service('doctrine.orm.entity_manager'), $config['record_class'], $config['user_class']]);

        $services->set(SignInListener::class)
            ->args([service(SignInRecorder::class)])
            ->tag('kernel.event_listener', ['event' => LoginSuccessEvent::class]);

        $services->set(DeviceCheck::class)
            ->args([service('security.helper')]);
        // Not autoconfigured: that would put it on an app's routing.controllers import.
        $services->set(DeviceCheckController::class)
            ->args([service(DeviceCheck::class), service(SignInRecorder::class), service('security.csrf.token_manager'), $config['csrf_token_id']])
            ->tag('controller.service_arguments');

        if (class_exists(Environment::class)) {
            $services->set(DeviceCheckExtension::class)
                ->args([service(DeviceCheck::class), service('router'), service('security.csrf.token_manager'), $config['csrf_token_id'], $config['canvas_text']])
                ->tag('twig.extension');
        }
        if (interface_exists(MessageBusInterface::class)) {
            $services->set(PurgeSignInRecordsHandler::class)
                ->args([service(SignInHistory::class)])
                ->tag('messenger.message_handler', ['handles' => PurgeSignInRecords::class]);
        }
    }
}

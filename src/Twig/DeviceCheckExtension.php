<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Twig;

use Stijnhau\SignInHistoryBundle\Controller\DeviceCheckController;
use Stijnhau\SignInHistoryBundle\Service\DeviceCheck;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class DeviceCheckExtension extends AbstractExtension
{
    public function __construct(
        private readonly DeviceCheck $deviceCheck,
        private readonly UrlGeneratorInterface $urls,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly string $csrfTokenId,
        private readonly string $canvasText,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('sign_in_device_check', $this->tag(...), ['is_safe' => ['html']])];
    }

    /** The <meta> tag assets/device_check.js works from; '' when there is no device to check. */
    public function tag(): string
    {
        $user = $this->deviceCheck->user();
        if (null === $user || $this->deviceCheck->isImpersonated()) {
            return '';
        }

        return \sprintf(
            '<meta name="device-check" content="%s" data-token="%s" data-user="%s" data-text="%s">',
            ...array_map(static fn (string $value): string => htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), [
                $this->urls->generate(DeviceCheckController::ROUTE),
                $this->csrfTokens->getToken($this->csrfTokenId)->getValue(),
                (string) $user->getId(),
                $this->canvasText,
            ]),
        );
    }
}

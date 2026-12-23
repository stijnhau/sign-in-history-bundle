<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Service;

use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/** @internal */
final readonly class DeviceCheck
{
    public function __construct(
        private Security $security,
    ) {
    }

    /** Whoever is signed in on this device; null when nobody is, or while the two-factor code is still to come. */
    public function user(): ?SignInUserInterface
    {
        $token = $this->security->getToken();
        $user = $token?->getUser();

        return $user instanceof SignInUserInterface && !$token instanceof TwoFactorTokenInterface ? $user : null;
    }

    /**
     * An admin impersonating a user is on the admin's own device: recording
     * it would link the admin to every user they help.
     */
    public function isImpersonated(): bool
    {
        return $this->security->getToken() instanceof SwitchUserToken;
    }
}

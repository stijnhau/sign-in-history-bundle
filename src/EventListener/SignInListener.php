<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\EventListener;

use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Records every successful login, whichever authenticator it came through. With
 * scheb/2fa-bundle that is once the code is in: whoever only knows the password
 * isn't signed in, and may not be the account's owner.
 */
final readonly class SignInListener
{
    public function __construct(
        private SignInRecorder $recorder,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof SignInUserInterface && null !== $user->getId() && !$event->getAuthenticatedToken() instanceof TwoFactorTokenInterface) {
            $this->recorder->recordLogin($user, $event->getRequest());
        }
    }
}

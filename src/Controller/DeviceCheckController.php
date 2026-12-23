<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Controller;

use Stijnhau\SignInHistoryBundle\Service\DeviceCheck;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Receives the fingerprint assets/device_check.js sends once per browser
 * session: POST {"fingerprint": "<SHA-256>"}, with the CSRF token in X-CSRF-Token.
 */
final readonly class DeviceCheckController
{
    public const string ROUTE = 'stijnhau_sign_in_history_device_check';

    public function __construct(
        private DeviceCheck $deviceCheck,
        private SignInRecorder $recorder,
        private CsrfTokenManagerInterface $csrfTokens,
        private string $csrfTokenId,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $user = $this->deviceCheck->user() ?? throw new AccessDeniedException('Not signed in.');
        if (!$this->csrfTokens->isTokenValid(new CsrfToken($this->csrfTokenId, (string) $request->headers->get('X-CSRF-Token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        try {
            $fingerprint = $request->toArray()['fingerprint'] ?? null;
        } catch (JsonException $e) {
            throw new BadRequestHttpException('Expected a JSON object.', $e);
        }
        if (!\is_string($fingerprint) || !preg_match('/^[0-9a-f]{64}$/Di', $fingerprint)) {
            throw new UnprocessableEntityHttpException('The fingerprint must be a SHA-256 hash.');
        }

        if (!$this->deviceCheck->isImpersonated()) {
            $this->recorder->recordDeviceCheck($user, $request, $fingerprint);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}

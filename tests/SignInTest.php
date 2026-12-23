<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests;

use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Stijnhau\SignInHistoryBundle\EventListener\SignInListener;
use Stijnhau\SignInHistoryBundle\Service\SignInHistory;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Stijnhau\SignInHistoryBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class SignInTest extends WebTestCase
{
    use DatabaseSetup;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // The in-memory database lives as long as the kernel.
        $this->client->disableReboot();
        $this->createDatabase();
    }

    public function testALoginIsRecordedAndAFailedOneIsNot(): void
    {
        $alice = $this->user('alice');

        $this->login('alice', 'wrong');
        self::assertSame([], $this->records($alice));

        $this->login('alice', 'secret');
        self::assertResponseIsSuccessful();
        $records = $this->records($alice);
        self::assertCount(1, $records);
        self::assertSame('login', $records[0]->getSource());
        self::assertSame('192.0.2.1', $records[0]->getIpAddress());
        self::assertSame('Firefox/130', $records[0]->getUserAgent());
        self::assertNull($records[0]->getFingerprint());
    }

    public function testALoginStillWaitingForItsTwoFactorCodeIsNotRecorded(): void
    {
        $alice = $this->user('alice');
        $listener = new SignInListener(self::getContainer()->get('test.'.SignInRecorder::class));

        $listener(new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('alice', static fn (): User => $alice)),
            $this->createStub(TwoFactorTokenInterface::class),
            Request::create('/', server: ['REMOTE_ADDR' => '192.0.2.1']),
            null,
            'main',
        ));

        self::assertSame([], $this->records($alice));
    }

    public function testTheDeviceCheck(): void
    {
        $alice = $this->user('alice');
        $this->client->loginUser($alice);
        $tag = $this->client->request('GET', '/page')->filter('meta[name="device-check"]');
        self::assertSame('/security/device-check', $tag->attr('content'));
        self::assertSame((string) $alice->getId(), $tag->attr('data-user'));
        self::assertSame('Sign-in 🎲 42', $tag->attr('data-text'));
        $token = (string) $tag->attr('data-token');

        $this->post('{"fingerprint": "'.str_repeat('a', 64).'"}', 'forged');
        self::assertResponseStatusCodeSame(403);
        $this->post('nonsense', $token);
        self::assertResponseStatusCodeSame(400);
        foreach (['{}', '{"fingerprint": 1}', '{"fingerprint": "abc"}', '{"fingerprint": "'.str_repeat('a', 64).'\n"}'] as $body) {
            $this->post($body, $token);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame([], $this->records($alice));

        $this->post('{"fingerprint": "'.str_repeat('a', 64).'"}', $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(str_repeat('a', 64), $this->records($alice)[0]->getFingerprint());
    }

    public function testGuestsHaveNoDeviceCheck(): void
    {
        self::assertCount(0, $this->client->request('GET', '/page')->filter('meta'));

        $this->post('{"fingerprint": "'.str_repeat('a', 64).'"}', '');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAnImpersonatingAdminsDeviceIsNotTheUsers(): void
    {
        $alice = $this->user('alice');
        $this->client->loginUser($this->user('admin', 'ROLE_ADMIN'));
        $token = (string) $this->client->request('GET', '/page')->filter('meta')->attr('data-token');

        $this->client->request('GET', '/page?_switch_user=alice');
        self::assertCount(0, $this->client->followRedirect()->filter('meta'));

        // A page that was already open still sends its check.
        $this->post('{"fingerprint": "'.str_repeat('a', 64).'"}', $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->records($alice));
    }

    private function login(string $name, string $password): void
    {
        $this->client->jsonRequest('POST', '/login', ['username' => $name, 'password' => $password], ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_USER_AGENT' => 'Firefox/130']);
    }

    private function post(string $body, string $token): void
    {
        $this->client->request('POST', '/security/device-check', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: $body);
    }

    private function records(User $user): array
    {
        return self::getContainer()->get('test.'.SignInHistory::class)->recentFor($user);
    }
}

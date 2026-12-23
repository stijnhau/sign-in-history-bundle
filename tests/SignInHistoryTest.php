<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests;

use Stijnhau\SignInHistoryBundle\Messenger\PurgeSignInRecords;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;
use Stijnhau\SignInHistoryBundle\Model\AccountPair;
use Stijnhau\SignInHistoryBundle\Service\LinkedAccounts;
use Stijnhau\SignInHistoryBundle\Service\SignInHistory;
use Stijnhau\SignInHistoryBundle\Service\SignInRecorder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;

final class SignInHistoryTest extends KernelTestCase
{
    use DatabaseSetup;

    private SignInRecorder $recorder;
    private SignInHistory $history;
    private LinkedAccounts $accounts;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->createDatabase();
        $this->recorder = self::getContainer()->get('test.'.SignInRecorder::class);
        $this->history = self::getContainer()->get('test.'.SignInHistory::class);
        $this->accounts = self::getContainer()->get('test.'.LinkedAccounts::class);
        $this->clock = self::getContainer()->get('clock');
    }

    public function testTheSameAddressAndDeviceIsOneRecordADay(): void
    {
        $user = $this->user('alice');
        $this->recorder->recordLogin($user, $this->from('192.0.2.1'));
        $this->recorder->recordLogin($user, $this->from('192.0.2.1'));
        $this->recorder->recordDeviceCheck($user, $this->from('192.0.2.1'), str_repeat('a', 64));
        $this->recorder->recordDeviceCheck($user, $this->from('192.0.2.1'), str_repeat('A', 64));
        $this->clock->modify('+1 hour');
        $this->recorder->recordDeviceCheck($user, $this->from('192.0.2.2'), str_repeat('a', 64));

        $records = $this->history->recentFor($user);
        self::assertSame(
            [['192.0.2.2', 'device_check'], ['192.0.2.1', 'device_check'], ['192.0.2.1', 'login']],
            array_map(static fn (AbstractSignInRecord $record): array => [$record->getIpAddress(), $record->getSource()], $records),
        );
        self::assertSame(str_repeat('a', 64), $records[0]->getFingerprint());
        self::assertSame('Firefox/130', $records[0]->getUserAgent());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 13:00:00'), $records[0]->getCreatedAt());
        self::assertCount(1, $this->history->recentFor($user, 1));

        $this->clock->modify('+1 day');
        $this->recorder->recordLogin($user, $this->from('192.0.2.1'));
        self::assertCount(4, $this->history->recentFor($user, null));
    }

    public function testAnOverlongOrBrokenUserAgentIsStored(): void
    {
        $user = $this->user('alice');
        $this->recorder->recordLogin($user, $this->from('192.0.2.1', "\xFF".str_repeat('é', 600)));

        self::assertSame(512, mb_strlen((string) $this->history->recentFor($user)[0]->getUserAgent(), 'UTF-8'));
    }

    public function testExpiredRecordsArePurged(): void
    {
        $user = $this->user('alice');
        $this->recorder->recordLogin($user, $this->from('192.0.2.1'));
        $bus = self::getContainer()->get('messenger.default_bus');

        $this->clock->modify('+89 days');
        $bus->dispatch(new PurgeSignInRecords());
        self::assertCount(1, $this->history->recentFor($user));

        $this->clock->modify('+2 days');
        $bus->dispatch(new PurgeSignInRecords());
        self::assertSame([], $this->history->recentFor($user));
    }

    public function testForgettingAUser(): void
    {
        [$alice, $bob] = [$this->user('alice'), $this->user('bob')];
        $this->recorder->recordLogin($alice, $this->from('192.0.2.1'));
        $this->recorder->recordLogin($bob, $this->from('192.0.2.1'));

        self::assertSame(1, $this->history->forget($alice));
        self::assertSame([], $this->history->recentFor($alice));
        self::assertCount(1, $this->history->recentFor($bob));
    }

    public function testLinkedAccounts(): void
    {
        [$alice, $device, $network, $stranger] = [$this->user('alice'), $this->user('device'), $this->user('network'), $this->user('stranger')];
        $this->recorder->recordDeviceCheck($alice, $this->from('192.0.2.1'), str_repeat('a', 64));
        $this->recorder->recordLogin($alice, $this->from('192.0.2.2'));
        $this->recorder->recordDeviceCheck($device, $this->from('192.0.2.9'), str_repeat('a', 64));
        $this->recorder->recordLogin($stranger, $this->from('192.0.2.8'));
        $this->clock->modify('+1 hour');
        $this->recorder->recordLogin($network, $this->from('192.0.2.2'));
        $this->recorder->recordLogin($network, $this->from('192.0.2.1'));
        $this->recorder->recordLogin($this->user('third'), $this->from('192.0.2.1'));

        $links = $this->accounts->of($alice);
        self::assertSame(['device', 'network', 'third'], $this->sorted(array_map(static fn ($link): string => $link->user->name, $links)));

        self::assertSame($device, $links[0]->user, 'A shared device says more than a shared address.');
        self::assertSame(1, $links[0]->sharedDevices);
        self::assertSame([], $links[0]->sharedIps);
        self::assertSame(0, $links[0]->accountsOnBusiestIp);

        $link = array_values(array_filter($links, static fn ($link): bool => $link->user === $network))[0];
        self::assertSame(0, $link->sharedDevices);
        self::assertSame(['192.0.2.1', '192.0.2.2'], $link->sharedIps);
        self::assertSame(3, $link->accountsOnBusiestIp);
        self::assertEquals(new \DateTimeImmutable('2026-01-01 13:00:00'), $link->lastSeen);

        self::assertSame([], $this->accounts->of($stranger));
        self::assertCount(1, $this->accounts->of($alice, 1));
    }

    public function testPairs(): void
    {
        self::assertSame([], $this->accounts->pairs());

        [$alice, $bob, $carol] = [$this->user('alice'), $this->user('bob'), $this->user('carol')];
        $this->recorder->recordDeviceCheck($alice, $this->from('192.0.2.1'), str_repeat('a', 64));
        $this->recorder->recordDeviceCheck($bob, $this->from('192.0.2.2'), str_repeat('a', 64));
        $this->recorder->recordLogin($carol, $this->from('192.0.2.1'));
        $this->recorder->recordLogin($this->user('stranger'), $this->from('192.0.2.7'));

        $describe = static fn (AccountPair $pair): array => [$pair->a->name, $pair->b->name, $pair->sharedIps, $pair->sharedDevices, $pair->score];
        self::assertSame([['alice', 'bob', 0, 1, 0], ['alice', 'carol', 1, 0, 0]], array_map($describe, $this->accounts->pairs()));

        $score = \sprintf('SELECT %d AS user_a, %d AS user_b, 500 AS score', $alice->getId(), $carol->getId());
        self::assertSame([['alice', 'carol', 1, 0, 500], ['alice', 'bob', 0, 1, 0]], array_map($describe, $this->accounts->pairs(scoreSql: $score)));
        self::assertSame([['alice', 'carol', 1, 0, 500]], array_map($describe, $this->accounts->pairs(1, $score)));
    }

    private function from(string $ip, string $userAgent = 'Firefox/130'): Request
    {
        return Request::create('/', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $userAgent]);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }
}

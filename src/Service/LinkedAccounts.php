<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;
use Stijnhau\SignInHistoryBundle\Model\AccountPair;
use Stijnhau\SignInHistoryBundle\Model\LinkedAccount;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;

/**
 * Which accounts share an IP address or device, for people to look into. It
 * proves nothing: a shared IP address is as likely a household, a school or a
 * mobile network as one person with two accounts.
 */
final readonly class LinkedAccounts
{
    /**
     * @param class-string<AbstractSignInRecord> $recordClass
     * @param class-string<SignInUserInterface>  $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $recordClass,
        private string $userClass,
    ) {
    }

    /**
     * Every other account that signed in from one of $user's IP addresses or devices.
     *
     * @return list<LinkedAccount> most shared devices first, then the latest seen
     */
    public function of(SignInUserInterface $user, int $limit = 100): array
    {
        $connection = $this->entityManager->getConnection();
        ['table' => $table, 'user' => $userColumn, 'createdAt' => $createdAtType] = $this->schema();
        $myIps = "SELECT m.ip_address FROM $table m WHERE m.$userColumn = :user";
        $myDevices = "SELECT m.fingerprint FROM $table m WHERE m.$userColumn = :user AND m.fingerprint IS NOT NULL";

        $links = $connection->fetchAllAssociative(
            "SELECT o.$userColumn AS user_id,
                    COUNT(DISTINCT CASE WHEN o.fingerprint IN ($myDevices) THEN o.fingerprint END) AS shared_devices,
                    MAX(o.created_at) AS last_seen
             FROM $table o
             WHERE o.$userColumn <> :user AND (o.ip_address IN ($myIps) OR o.fingerprint IN ($myDevices))
             GROUP BY o.$userColumn
             ORDER BY shared_devices DESC, last_seen DESC
             LIMIT ".$limit,
            ['user' => $user->getId()],
        );
        if ([] === $links) {
            return [];
        }

        $ids = array_column($links, 'user_id');
        $ips = [];
        foreach ($connection->fetchAllAssociative(
            "SELECT DISTINCT o.$userColumn AS user_id, o.ip_address FROM $table o
             WHERE o.$userColumn IN (:ids) AND o.ip_address IN ($myIps)
             ORDER BY o.ip_address",
            ['ids' => $ids, 'user' => $user->getId()],
            ['ids' => ArrayParameterType::STRING],
        ) as $row) {
            $ips[$row['user_id']][] = $row['ip_address'];
        }
        $accountsPerIp = $connection->fetchAllKeyValue(
            "SELECT o.ip_address, COUNT(DISTINCT o.$userColumn) FROM $table o WHERE o.ip_address IN ($myIps) GROUP BY o.ip_address",
            ['user' => $user->getId()],
        );

        $users = $this->users($ids);
        $result = [];
        foreach ($links as $link) {
            $id = $link['user_id'];
            if (!isset($users[$id])) {
                continue;
            }
            $sharedIps = $ips[$id] ?? [];
            $result[] = new LinkedAccount(
                $users[$id],
                $sharedIps,
                (int) $link['shared_devices'],
                [] === $sharedIps ? 0 : max(array_map(static fn (string $ip): int => (int) $accountsPerIp[$ip], $sharedIps)),
                $connection->convertToPHPValue($link['last_seen'], $createdAtType),
            );
        }

        return $result;
    }

    /**
     * All pairs of accounts that share an IP address or device.
     *
     * $scoreSql lets the app rank pairs by something of its own, such as the
     * money that moved between them: a SELECT with the columns user_a, user_b
     * (user_a the lower id) and score, one row per pair. The highest score then
     * comes first, before $limit cuts the list off. It becomes part of the
     * query, so never put user input in it.
     *
     * @return list<AccountPair> highest score first, then most shared devices, then most shared IP addresses
     */
    public function pairs(int $limit = 100, ?string $scoreSql = null): array
    {
        ['table' => $table, 'user' => $userColumn] = $this->schema();
        $score = null !== $scoreSql ? 'COALESCE(s.score, 0)' : '0';
        $join = null !== $scoreSql ? "LEFT JOIN ($scoreSql) s ON s.user_a = p.user_a AND s.user_b = p.user_b" : '';

        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT p.user_a, p.user_b, p.shared_ips, p.shared_devices, $score AS pair_score
             FROM (
                 SELECT a.$userColumn AS user_a, b.$userColumn AS user_b,
                        COUNT(DISTINCT CASE WHEN a.ip_address = b.ip_address THEN a.ip_address END) AS shared_ips,
                        COUNT(DISTINCT CASE WHEN a.fingerprint = b.fingerprint THEN a.fingerprint END) AS shared_devices
                 FROM $table a
                 JOIN $table b ON a.$userColumn < b.$userColumn AND (a.ip_address = b.ip_address OR a.fingerprint = b.fingerprint)
                 GROUP BY a.$userColumn, b.$userColumn
             ) p
             $join
             ORDER BY pair_score DESC, p.shared_devices DESC, p.shared_ips DESC, p.user_a, p.user_b
             LIMIT ".$limit,
        );

        $users = $this->users([...array_column($rows, 'user_a'), ...array_column($rows, 'user_b')]);
        $result = [];
        foreach ($rows as $row) {
            if (isset($users[$row['user_a']], $users[$row['user_b']])) {
                $result[] = new AccountPair($users[$row['user_a']], $users[$row['user_b']], (int) $row['shared_ips'], (int) $row['shared_devices'], (int) $row['pair_score']);
            }
        }

        return $result;
    }

    /**
     * @return array{table: string, user: string, createdAt: string}
     */
    private function schema(): array
    {
        $metadata = $this->entityManager->getClassMetadata($this->recordClass);
        $quoteStrategy = $this->entityManager->getConfiguration()->getQuoteStrategy();

        return [
            'table' => $quoteStrategy->getTableName($metadata, $this->entityManager->getConnection()->getDatabasePlatform()),
            'user' => $metadata->getSingleAssociationJoinColumnName('user'),
            'createdAt' => (string) $metadata->getTypeOfField('createdAt'),
        ];
    }

    /**
     * @param list<int|string> $ids
     *
     * @return array<int|string, SignInUserInterface> by id
     */
    private function users(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $users = [];
        $idField = $this->entityManager->getClassMetadata($this->userClass)->getSingleIdentifierFieldName();
        foreach ($this->entityManager->getRepository($this->userClass)->findBy([$idField => array_values(array_unique($ids))]) as $user) {
            $users[$user->getId()] = $user;
        }

        return $users;
    }
}

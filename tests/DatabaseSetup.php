<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\SignInHistoryBundle\Tests\App\Entity\User;

trait DatabaseSetup
{
    private EntityManagerInterface $em;

    private function createDatabase(): void
    {
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $schema = new SchemaTool($this->em);
        $schema->dropDatabase();
        $schema->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    private function user(string $name, string $role = 'ROLE_USER'): User
    {
        $user = new User($name, [$role]);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}

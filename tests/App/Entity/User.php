<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\SignInHistoryBundle\Model\SignInUserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: '`user`')]
class User implements SignInUserInterface, UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[ORM\Column(unique: true)] public string $name,
        #[ORM\Column] private array $roles = ['ROLE_USER'],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function getUserIdentifier(): string
    {
        return $this->name;
    }

    public function getPassword(): string
    {
        return 'secret';
    }
}

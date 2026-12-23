<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Where and on what device a user was signed in. The app maps a concrete
 * subclass (`stijnhau_sign_in_history.record_class`), with these indexes:
 *
 *     #[ORM\Entity]
 *     #[ORM\Index(columns: ['ip_address'])]
 *     #[ORM\Index(columns: ['fingerprint'])]
 *     #[ORM\Index(columns: ['created_at'])]
 *     class SignInRecord extends AbstractSignInRecord {}
 */
#[ORM\MappedSuperclass]
abstract class AbstractSignInRecord
{
    public const string SOURCE_LOGIN = 'login';
    public const string SOURCE_DEVICE_CHECK = 'device_check';

    private const int USER_AGENT_LENGTH = 512;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SignInUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected SignInUserInterface $user;

    /** One of the SOURCE_* constants. */
    #[ORM\Column(length: 20)]
    protected string $source;

    #[ORM\Column(name: 'ip_address', length: 45)]
    protected string $ipAddress;

    #[ORM\Column(name: 'user_agent', length: self::USER_AGENT_LENGTH, nullable: true)]
    protected ?string $userAgent;

    /**
     * SHA-256 of the browser's and device's traits, computed in the browser
     * (assets/device_check.js). Null on a login, which is recorded before
     * any page has had the chance to run that script.
     */
    #[ORM\Column(length: 64, nullable: true)]
    protected ?string $fingerprint;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $createdAt;

    final public function __construct(SignInUserInterface $user, string $source, string $ipAddress, ?string $userAgent = null, ?string $fingerprint = null, \DateTimeImmutable $createdAt = new \DateTimeImmutable())
    {
        $this->user = $user;
        $this->source = $source;
        $this->ipAddress = $ipAddress;
        // Scrubbed: the header can hold any bytes, and a database refuses invalid UTF-8.
        $this->userAgent = null !== $userAgent ? mb_substr(mb_scrub($userAgent, 'UTF-8'), 0, self::USER_AGENT_LENGTH, 'UTF-8') : null;
        $this->fingerprint = $fingerprint;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): SignInUserInterface
    {
        return $this->user;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getIpAddress(): string
    {
        return $this->ipAddress;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function getFingerprint(): ?string
    {
        return $this->fingerprint;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

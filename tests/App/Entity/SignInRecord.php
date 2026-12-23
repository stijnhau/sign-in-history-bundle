<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\SignInHistoryBundle\Model\AbstractSignInRecord;

#[ORM\Entity]
#[ORM\Index(columns: ['ip_address'])]
#[ORM\Index(columns: ['fingerprint'])]
#[ORM\Index(columns: ['created_at'])]
class SignInRecord extends AbstractSignInRecord
{
}

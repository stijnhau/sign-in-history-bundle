<?php

declare(strict_types=1);

namespace Stijnhau\SignInHistoryBundle\Model;

/** The app's user entity (`stijnhau_sign_in_history.user_class`). */
interface SignInUserInterface
{
    public function getId(): int|string|null;
}

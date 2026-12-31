<?php

namespace Hgabka\UserBundle\TwoFactor;

/**
 * A part of the application with its own two factor settings: the admin or the frontend.
 */
readonly class TwoFactorArea
{
    public const string ADMIN = 'admin';

    public const string FRONTEND = 'frontend';

    /**
     * @param string      $setupRoute the page where the user sets the second factor up
     * @param null|string $homeRoute  where to go from there; null: the root of the site
     * @param null|string $issuer     the name shown in the authenticator app; null: the host name
     */
    public function __construct(
        public string $name,
        public bool $enabled,
        public bool $required,
        public string $firewall,
        public string $setupRoute,
        public ?string $homeRoute = null,
        public ?string $issuer = null,
    ) {
    }
}

<?php

namespace Hgabka\UserBundle\TwoFactor;

readonly class TwoFactorAreas
{
    /**
     * @var array<string, TwoFactorArea>
     */
    private array $areas;

    /**
     * @param list<array{name: string, enabled: bool, required: bool, firewall: string, setup_route: string, home_route: null|string, issuer: null|string}> $areas
     */
    public function __construct(array $areas)
    {
        $byName = [];
        foreach ($areas as $area) {
            $byName[$area['name']] = new TwoFactorArea($area['name'], $area['enabled'], $area['required'], $area['firewall'], $area['setup_route'], $area['home_route'], $area['issuer']);
        }
        $this->areas = $byName;
    }

    public function get(string $name): ?TwoFactorArea
    {
        return $this->areas[$name] ?? null;
    }

    /**
     * The area behind a firewall; when both have the same one, the enabled one.
     */
    public function byFirewall(?string $firewall): ?TwoFactorArea
    {
        $found = null;
        foreach ($this->areas as $area) {
            if ($area->firewall === $firewall && (null === $found || (!$found->enabled && $area->enabled))) {
                $found = $area;
            }
        }

        return $found;
    }
}

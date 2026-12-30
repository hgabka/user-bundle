# hgabka/user-bundle

Az admin felhasználói Symfony projektekhez: az entity őse, a belépés és a konzol parancsok. A `hgabka/utils-bundle` 8.22-ből szervezték ki.

## Telepítés

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/hgabka/user-bundle.git", "no-api": true }
]
```

```bash
composer require hgabka/user-bundle
```

`config/bundles.php`: `Hgabka\UserBundle\HgabkaUserBundle::class => ['all' => true],`

```yaml
# config/packages/hgabka_user.yaml
hgabka_user:
    user_class: App\Entity\User      # alapértelmezés
```

Az értéket a `hgabka_utils.backend_user_class` is megkapja (ACL, node fa), ott nem kell megadni.

## Entity

```php
use Hgabka\UserBundle\Entity\AbstractUser;

#[ORM\Entity]
#[ORM\Table(name: 'backend_user')]
class User extends AbstractUser
{
}
```

Az ős mezői: `id`, `username`, `email`, `password`, `salt`, `enabled`, `roles`, `confirmationToken`.

## Belépés

```yaml
# config/packages/security.yaml
security:
    firewalls:
        admin:
            user_checker: Hgabka\UserBundle\Security\UserChecker   # letiltott felhasználó nem léphet be
```

A controller az `AbstractLoginController`-ből származhat (`admin_login`, `admin_logout` útvonalak); az űrlap az `AdminLoginForm`, az alap sablon `@HgabkaUser/Security/login.html.twig`.

Régi, SHA1 jelszavak átállásához a `Security\Sha1PasswordHasher` használható a `password_hashers` `migrate_from` listájában.

## Parancsok

| Parancs | Leírás |
|---|---|
| `hgabka:backend-user:create` | felhasználó létrehozása (`--super-admin`, `--inactive`) |
| `hgabka:backend-user:promote` / `demote` | szerep hozzáadása / elvétele (`--super`) |
| `hgabka:backend-user:change-password` | jelszócsere |
| `hgabka:backend-user:activate` / `deactivate` | engedélyezés, letiltás |

Kódból a `Model\UserManagerInterface` használható.

## Tesztek

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## 8.0.0

- Első kiadás: a felhasználókezelés a `hgabka/utils-bundle` 8.22-ből, változatlan működéssel. A `fos:user:*` parancsnevek megszűntek, a letiltott fiók hibaüzenete lefordítva jelenik meg.

## Licenc

MIT, lásd: [LICENSE](LICENSE).

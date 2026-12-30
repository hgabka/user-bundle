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

## Ideiglenes és elfelejtett jelszó

A funkciók attól kapcsolnak be, hogy a `User` megvalósítja a hozzájuk tartozó interfészt:

```php
class User extends AbstractUser implements PasswordLifecycleUserInterface, PasswordResetUserInterface
{
    use PasswordLifecycleTrait;   // ideiglenes jelszó, kötelező csere
    use PasswordResetTrait;       // elfelejtett jelszó
}
```

Az új oszlopokhoz migráció kell (`doctrine:migrations:diff`); a meglévő felhasználóktól nem kér cserét.

```yaml
# config/routes.yaml
hgabka_user_password_change:
    resource: '@HgabkaUserBundle/config/routes/password_change.php'   # /admin/password/change, az admin tűzfal mögött
hgabka_user_resetting:
    resource: '@HgabkaUserBundle/config/routes/resetting.php'         # /resetting, publikus
```

```yaml
# config/packages/hgabka_user.yaml (az alapértékek)
hgabka_user:
    admin:
        firewall: admin
        login_route: admin_login
        logout_route: admin_logout
        home_route: sonata_admin_dashboard
    password:
        min_length: 12              # legalább 8
        require_lowercase: false
        require_uppercase: false
        require_digit: false
        require_special: false
        special_characters: ~       # pl. '!?-_#'; üresen minden, ami nem betű, szám vagy szóköz ('%' helyett '%%')
    temporary_password:
        lifetime_days: 7            # 0: nem jár le
    reset:
        enabled: true
        lifetime_minutes: 60
        base_url: '%env(default::DEFAULT_URI)%'
        sender: ~                   # csak email-bundle nélkül
        requests_per_hour: 10       # egy IP címről
```

A `security.yaml`-ban a `/resetting` legyen publikus: `- { path: ^/resetting, role: PUBLIC_ACCESS }`.

**Jelszó-szabályok:** a felhasználó által választott jelszóra vonatkoznak (csere, visszaállítás); az oldalak magyarázó szövege és a hibaüzenetek ezekből állnak össze. Az ékezetes betűk is számítanak. Saját űrlapon a `Security\PasswordPolicy` szolgáltatás használható.

**`base_url`:** a levélben lévő link gépneve innen jön, nem a kérés `Host` fejlécéből (azt a látogató írja). Ha üres, éles módban nem megy levél, és hiba kerül a naplóba.

**Ideiglenes jelszó:** a `hgabka:backend-user:create` és `change-password` `--temporary` kapcsolójával, kódból a `Security\PasswordManager::setTemporary()` hívással adható. Belépés után a felhasználó csak a jelszócsere oldalt éri el; a lejárt ideiglenes jelszóval nem lehet belépni (az elfelejtett jelszó ilyenkor is működik).

**Elfelejtett jelszó:** a válasz mindig ugyanaz, a feldolgozás a válasz elküldése után történik; a token véletlen, csak a hash-e tárolódik, egyszer használható és lejár; egy felhasználó 5 percenként legfeljebb egy levelet kap, letiltott felhasználó semmit. Saját `login` sablonban a link: `path('hg_user_resetting_request')` (a controllerben `$this->resettingUrl()`).

**Levél:** `email-bundle` mellett szerkeszthető sablon („Jelszó-visszaállítás (admin)”, változók: `url`, `link`, `username`), nélküle egyszerű levél a `symfony/mailer`-rel. Saját kézbesítés: `Reset\ResetNotifierInterface`.

**Kinézet:** az oldalak a `@HgabkaUser/layout.html.twig`-et használják, felülírható a `templates/bundles/HgabkaUserBundle/layout.html.twig` fájllal (`hg_user_content` blokk; a gombok `btn-primary` osztályúak, a színt a projekt CSS-e adja). Minden szöveg fordításból jön (`hg_user.*`), a projektben felülírható.

**Napló:** `logger-bundle` mellett a jelszócsere és a visszaállítás kérése az akció-naplóba kerül, jelszó és token nélkül.

## Tesztek

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## 8.2.0

- Új: `password.special_characters`: megadható, mely karakterek számítanak speciálisnak.
- Javítás: a `symfony/validator` függőség; nélküle az eltérő jelszavak hibaüzenete nem jelent meg.
- Tesztek a jelszóoldalakra, a levélküldésre, a naplóra és a `--temporary` kapcsolóra.

## 8.1.0

- Új: ideiglenes jelszó lejárattal és kötelező cserével, elfelejtett jelszó (lásd fent). `--temporary` kapcsoló a `create` és `change-password` parancsokban.
- A `change-password` parancs törli a kötelező csere jelölését.

## 8.0.0

- Első kiadás: a felhasználókezelés a `hgabka/utils-bundle` 8.22-ből, változatlan működéssel. A `fos:user:*` parancsnevek megszűntek, a letiltott fiók hibaüzenete lefordítva jelenik meg.

## Licenc

MIT, lásd: [LICENSE](LICENSE).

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

## Fiókzárolás

Megadott számú hibás jelszó után a **fiók** (nem az IP-cím) egy időre zárolódik; a helyes jelszó sem léptet be addig.

```yaml
hgabka_user:
    login_lock:
        max_attempts: 5     # 0: nincs zárolás
        lock_minutes: 15
        classes:            # más értékek egy osztályra vagy interfészre; ami kimarad, az a fenti
            App\Entity\Candidate:
                max_attempts: 10
                lock_minutes: 30
```

- Bármilyen felhasználóra működik, bármelyik tűzfalon, nem csak az `AbstractUser` gyerekeire (pl. a frontend saját felhasználóira is). A `classes` első olyan bejegyzése érvényes, amelynek a felhasználó példánya.
- Azokra a felhasználókra hat, akik megvalósítják a `LoginLockUserInterface`-t (az `AbstractAdminUser` igen; más entity a `LoginLockTrait`-et veheti fel, és a `getId()`-nek meg kell lennie). Migráció kell. A feloldás gomb és a jelszó-visszaállítás általi feloldás csak a bundle admin felhasználóira vonatkozik; más felhasználónál a `LoginLock::unlock()` hívható.
- A zár magától lejár. Feloldja a sikeres jelszó-visszaállítás, egy új ideiglenes jelszó, vagy a felhasználó-admin listájának „Feloldás” gombja.
- A belépőoldalnak a hiba szövegét kell kiírnia (`{{ error.messageKey|trans(error.messageData, 'security') }}`); fix „hibás adatok” szöveg mellett a zárolás (és a lejárt ideiglenes jelszó) oka nem látszik.
- A zárolás kivételének `messageData`-jában `%locked%` van: ebből tudja a saját belépőoldal vagy AJAX-kezelő, hogy a kész szöveg a zárolásról szól.
- Csak a jelszavas belépés számít. A zárolás és a feloldás a `hgabka/logger-bundle` akció-naplójába kerül.
- Aki ismeri valaki felhasználónevét, szándékos rossz jelszavakkal zárolhatja; ha ez nem elfogadható, `max_attempts: 0` mellett a Symfony `login_throttling` beállítása (felhasználónév + IP) használható.

## Profil

A belépett felhasználó a saját adatait (név, e-mail cím) és jelszavát a `/admin/profile` oldalon módosíthatja; a felhasználónév, a szerepkörök és az állapot itt nem változtatható. Az e-mail cím cseréjéhez a jelenlegi jelszó is kell. Az útvonalat a projekt importálja:

```yaml
hgabka_user_profile:
    resource: '@HgabkaUserBundle/config/routes/profile.php'
```

A Sonata felhasználói legördülőjébe a bundle saját blokkot tesz (profil, kilépés). Ha a projektnek saját `user_block` sablonja van, abba ezt kell felvenni:

```twig
{{ include('@HgabkaUser/Admin/_user_menu_profile.html.twig') }}
```

## Felhasználó-admin

Ha a `SonataAdminBundle` be van kapcsolva, a bundle regisztrál egy felhasználó-admint (`/admin/users`). A projekt `User` entity-je a legegyszerűbben az `AbstractAdminUser`-t örökli:

```php
#[ORM\Entity]
#[ORM\Table(name: 'backend_user')]
class User extends AbstractAdminUser
{
}
```

```yaml
hgabka_user:
    user_admin:
        enabled: true              # false: a projektnek saját felhasználó-adminja van
        class: App\Admin\UserAdmin  # a bundle UserAdmin-jának gyereke, ha több mező kell
        group: hg_user.admin.group # az oldalsó menü csoportja
        assignable_roles: []       # üres: a role_hierarchy szerepei
        role_assignment: {}        # ki mit oszthat ki (lásd lent)
        hide_super_admins: true    # a superadminokat a listában csak superadmin látja
```

A listában a felhasználók egy gombbal aktiválhatók és letilthatók; ehhez ugyanaz kell, mint a szerkesztésükhöz, saját magát pedig senki nem tilthatja le.

A `hide_super_admins` a lista (és a szűrés) sorait rejti el: superadminnak az számít, akinek a szerepkörei a `ROLE_SUPER_ADMIN`-t a hierarchián keresztül elérik (pl. egy fölötte álló `ROLE_KING` is). A szerkesztésüket a jogosultsági szabályok e beállítástól függetlenül is tiltják.

### Ki milyen szerepkört oszthat ki

**Alapszabály (beállítás nélkül):** mindenki azt adhatja és veheti el, amivel maga is rendelkezik.

- A választható szerepek a `role_hierarchy` `ROLE_…` kulcsai (a technikaiak, mint a `ROLE_USER` és a `ROLE_SONATA` nélkül), vagy az `assignable_roles` listája.
- Egy csoportszerep (pl. `ROLE_TRANSLATOR_ADMIN`) akkor osztható ki, ha a mögötte lévő összes jog megvan annak, aki kiosztja, akkor is, ha magát a csoportszerepet nem kapta meg.
- A `ROLE_SUPER_ADMIN` fölötti szerepet (pl. `ROLE_KING: [ROLE_SUPER_ADMIN, …]`) csak az oszthatja ki, akinek megvan.

**Szigorúbb rend (`role_assignment`):** tételesen megadható, ki mit oszthat ki. Ha meg van adva, ez érvényes, és az `assignable_roles` nem számít.

```yaml
hgabka_user:
    user_admin:
        role_assignment:
            ROLE_ADMIN: [ROLE_ADMIN]
            ROLE_SUPER_ADMIN: [ROLE_ADMIN, ROLE_SUPER_ADMIN]
            ROLE_KING: [ROLE_SUPER_ADMIN, ROLE_KING]
```

| A belépett felhasználó | Kiosztható | Szerepválasztó |
|---|---|---|
| `ROLE_ADMIN` | `ROLE_ADMIN` | nincs, az új felhasználó `ROLE_ADMIN` lesz |
| `ROLE_SUPER_ADMIN` | `ROLE_ADMIN`, `ROLE_SUPER_ADMIN` | van |
| `ROLE_KING` | `ROLE_SUPER_ADMIN`, `ROLE_KING` | van |

- Mindig a belépett felhasználó legmagasabb szerepének sora érvényes (a fő adminisztrátornál a `ROLE_ADMIN` sora nem számít), a `role_hierarchy` alapján.
- Akinek egyik sor sem szól, az nem adhat szerepkört.
- Új felhasználónál, ha van választó, legalább egy szerepkört ki kell jelölni.
- Akinek csak egy szerep adható, annál szerkesztéskor a másik felhasználó szerepei nem változnak.

**Mindkét esetben**

- A kiosztó számára nem adható szerepek a felhasználón megmaradnak mentéskor.
- Nem szerkeszthető és nem törölhető az, akinek olyan szerepe van, amellyel a belépett felhasználó nem rendelkezik.
- Saját magának senki nem módosíthatja a szerepköreit, nem tilthatja le és nem törölheti magát, és az utolsó aktív fő adminisztrátor megmarad.
- A `hgabka:backend-user:*` parancsokra ezek a korlátok nem vonatkoznak.

A jogosultság Sonata szerepekkel adható: `ROLE_HGABKA_USER_ADMIN_USER_ALL` (a fő adminisztrátornak külön nem kell). A szerepkörök neve a `messages` doménben fordítható: `hg_user.role.ROLE_…`; fordítás nélkül a szerep neve látszik.

## Tesztek

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## 8.3.4

- Javítás: a „Jelszó generálása” gomb kattintásonként új jelszót ad (eddig az oldal betöltésekor készültet írta vissza).

## 8.3.3

- A felhasználói menüben a „Bejelentkezve” után a felhasználó neve áll, ha meg van adva.

## 8.3.2

- A felhasználó-admin listájából a felhasználó aktiválható és letiltható (szerkesztési joggal; saját magát és az utolsó fő adminisztrátort senki nem tilthatja le).
- A felhasználó-admin listájában a superadminokat csak superadmin látja. **Alapból bekapcsolva**; kikapcsolás: `user_admin.hide_super_admins: false`.

## 8.3.1

- A zárolás hibája jelzi magát (`%locked%` a `messageData`-ban).
- Kikapcsolt jelszó-visszaállításnál (`reset.enabled: false`) az e-mail sablontípus nem jelenik meg.

## 8.3.0

- Fiókzárolás hibás jelszavak után (`login_lock`, alapból 5 próbálkozás, 15 perc), feloldás az adminból.
- Profil oldal (`/admin/profile`) a saját adatok és jelszó módosítására, hivatkozás a felhasználói legördülőben. Az útvonalat importálni kell.
- A jelszócsere oldalról vissza lehet lépni az adminba, ha a csere nem kötelező.
- Javítás: a jelszócsere sikerüzenete nyers kulcsként jelent meg az adminban.
- Beállítható, ki milyen szerepkört oszthat ki (`user_admin.role_assignment`).
- Felhasználó-admin a Sonatában (lista, létrehozás, szerkesztés, törlés, ideiglenes jelszó generálással). Senki nem adhat olyan szerepkört, amellyel maga nem rendelkezik, és nem szerkeszthet nála több joggal bíró felhasználót; saját szerepköreit nem módosíthatja, magát nem tilthatja le és nem törölheti, az utolsó fő adminisztrátor megmarad.
- Új ősosztály: `AbstractAdminUser` (név, utolsó belépés, ideiglenes jelszó, elfelejtett jelszó). Átálláskor migráció kell.
- Javítás: a jelszó-trait mezői `protected`-ek, így ősosztályban is mappelődnek.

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

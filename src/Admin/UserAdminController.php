<?php

namespace Hgabka\UserBundle\Admin;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\Mapping\MappingException;
use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Lock\LoginLock;
use Hgabka\UserBundle\Security\PasswordManager;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
use InvalidArgumentException;
use LogicException;
use Random\RandomException;
use Sonata\AdminBundle\Controller\CRUDController;
use Sonata\AdminBundle\Exception\LockException;
use Sonata\AdminBundle\Exception\ModelManagerThrowable;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @extends CRUDController<AbstractUser>
 */
class UserAdminController extends CRUDController
{
    public const string TOKEN = 'hg_user_unlock';

    public const string TOGGLE_TOKEN = 'hg_user_toggle';

    public const string TWO_FACTOR_TOKEN = 'hg_user_reset_two_factor';

    private ?TwoFactorManager $twoFactorManager = null;

    private UserAdminGuard $guard;

    private PasswordManager $passwordManager;

    private LoginLock $lock;

    /** there is none without scheb/2fa-bundle */
    #[Required]
    public function setTwoFactorManager(?TwoFactorManager $manager = null): void
    {
        $this->twoFactorManager = $manager;
    }

    #[Required]
    public function setLoginLock(LoginLock $lock): void
    {
        $this->lock = $lock;
    }

    #[Required]
    public function setGuard(UserAdminGuard $guard): void
    {
        $this->guard = $guard;
    }

    #[Required]
    public function setPasswordManager(PasswordManager $passwordManager): void
    {
        $this->passwordManager = $passwordManager;
    }

    /**
     * A new temporary password for the button of the form.
     *
     * @throws InvalidArgumentException
     * @throws RandomException
     */
    public function generatePasswordAction(): Response
    {
        $this->admin->checkAccess('list');

        $response = new JsonResponse(['password' => $this->passwordManager->generate()]);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    /**
     * Activates or deactivates a user from the list.
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws LockException
     * @throws ModelManagerThrowable
     * @throws BadRequestException
     * @throws AccessDeniedException
     */
    public function toggleAction(Request $request): Response
    {
        $user = $this->admin->getSubject();
        $this->admin->checkAccess('edit', $user);

        if (!$this->isCsrfTokenValid(self::TOGGLE_TOKEN, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        // oneself and the last super admin stay as they are
        if (!$this->guard->canToggle($user)) {
            throw $this->createAccessDeniedException();
        }

        $enabled = $request->request->getBoolean('enabled');
        $user->setEnabled($enabled);
        $this->admin->update($user);
        $this->addFlash('sonata_flash_success', $this->trans($enabled ? 'hg_user.admin.flash.activated' : 'hg_user.admin.flash.deactivated', ['%username%' => $user->getUsername()], 'messages'));

        return new RedirectResponse($this->admin->generateUrl('list'));
    }

    /**
     * After a lost phone: the user logs in with the password and sets it up again.
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws BadRequestException
     * @throws AccessDeniedException
     */
    public function resetTwoFactorAction(Request $request): Response
    {
        $user = $this->admin->getSubject();
        $this->admin->checkAccess('edit', $user);

        if (!$this->isCsrfTokenValid(self::TWO_FACTOR_TOKEN, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if (null === $this->twoFactorManager || !$user instanceof TwoFactorUserInterface || $this->guard->isSelf($user)) {
            throw $this->createAccessDeniedException();
        }

        $this->twoFactorManager->disable($user, true);
        $this->addFlash('sonata_flash_success', $this->trans('hg_user.two_factor.reset_done', ['%username%' => $user->getUsername()], 'messages'));

        return new RedirectResponse($this->admin->generateUrl('list'));
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws BadRequestException
     * @throws AccessDeniedException
     * @throws Exception
     * @throws MappingException
     */
    public function unlockAction(Request $request): Response
    {
        $user = $this->admin->getSubject();
        // who may edit the user may unlock them
        $this->admin->checkAccess('edit', $user);

        if (!$this->isCsrfTokenValid(self::TOKEN, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->lock->unlock($user);
        $this->addFlash('sonata_flash_success', $this->trans('hg_user.admin.flash.unlocked', ['%username%' => $user->getUsername()], 'messages'));

        return new RedirectResponse($this->admin->generateUrl('list'));
    }
}

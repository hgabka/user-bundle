<?php

namespace Hgabka\UserBundle\Admin;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Lock\LoginLock;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * @extends CRUDController<AbstractUser>
 */
class UserAdminController extends CRUDController
{
    public const string TOKEN = 'hg_user_unlock';

    private LoginLock $lock;

    #[Required]
    public function setLoginLock(LoginLock $lock): void
    {
        $this->lock = $lock;
    }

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

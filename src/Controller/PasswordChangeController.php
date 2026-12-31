<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Entity\PasswordLifecycleUserInterface;
use Hgabka\UserBundle\Form\NewPasswordType;
use Hgabka\UserBundle\Security\PasswordManager;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class PasswordChangeController extends AbstractController
{
    use ChangesPasswordTrait;

    public function __construct(
        private readonly PasswordManager $passwordManager,
        private readonly TranslatorInterface $translator,
        private readonly string $homeRoute,
        private readonly string $logoutRoute,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws AccessDeniedException
     * @throws RuntimeException
     */
    public function change(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(NewPasswordType::class, null, ['current_password' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->changeOwnPassword($form, $user, $this->passwordManager, $this->translator)) {
            // translated here: the flash messages of Sonata are looked up in its own domain
            $this->addFlash('sonata_flash_success', $this->translator->trans('hg_user.password.changed'));

            return $this->redirectToRoute($this->homeRoute);
        }

        return $this->render('@HgabkaUser/Security/change_password.html.twig', [
            'form' => $form,
            'logout_route' => $this->logoutRoute,
            // there is no way back while the password has to be changed
            'back_route' => $user instanceof PasswordLifecycleUserInterface && $user->isPasswordChangeRequired() ? null : $this->homeRoute,
            'policy' => $this->passwordManager->getPolicy(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}

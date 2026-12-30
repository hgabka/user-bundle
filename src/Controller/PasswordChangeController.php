<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Form\NewPasswordType;
use Hgabka\UserBundle\Security\PasswordManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class PasswordChangeController extends AbstractController
{
    public function __construct(
        private readonly PasswordManager $passwordManager,
        private readonly TranslatorInterface $translator,
        private readonly string $homeRoute,
        private readonly string $logoutRoute,
    ) {
    }

    public function change(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(NewPasswordType::class, null, ['current_password' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plain = (string) $form->get('plain')->getData();

            if (!$this->passwordManager->isCurrentPassword($user, (string) $form->get('current')->getData())) {
                $form->get('current')->addError(new FormError($this->translator->trans('hg_user.password.wrong_current')));
            } elseif ([] !== $errors = $this->passwordManager->validate($user, $plain)) {
                foreach ($errors as $error) {
                    $form->get('plain')->get('first')->addError(new FormError($this->translator->trans($error, ['%length%' => $this->passwordManager->getPolicy()->getMinLength()])));
                }
            } else {
                $this->passwordManager->change($user, $plain);
                $this->addFlash('sonata_flash_success', 'hg_user.password.changed');

                return $this->redirectToRoute($this->homeRoute);
            }
        }

        return $this->render('@HgabkaUser/Security/change_password.html.twig', [
            'form' => $form,
            'logout_route' => $this->logoutRoute,
            'policy' => $this->passwordManager->getPolicy(),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}

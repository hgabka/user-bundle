<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Form\AdminLoginForm;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Contracts\Service\Attribute\Required;

abstract class AbstractLoginController extends AbstractController
{
    protected ?AuthenticationUtils $authenticationUtils = null;

    #[Required]
    public function setAuthenticationUtils(AuthenticationUtils $authenticationUtils): self
    {
        $this->authenticationUtils = $authenticationUtils;

        return $this;
    }

    public function loginAction(): Response
    {
        $form = $this->createForm(AdminLoginForm::class, [
            'email' => $this->authenticationUtils->getLastUsername(),
        ]);

        return $this->render('@HgabkaUser/Security/login.html.twig', [
            'last_username' => $this->authenticationUtils->getLastUsername(),
            'form' => $form->createView(),
            'error' => $this->authenticationUtils->getLastAuthenticationError(),
            'resetting_url' => $this->resettingUrl(),
        ]);
    }

    public function logoutAction(): void
    {
        // Left empty intentionally because this will be handled by Symfony.
    }

    /**
     * @return null|string the "forgotten password" page, if the application has imported its routes
     */
    protected function resettingUrl(): ?string
    {
        try {
            return $this->generateUrl('hg_user_resetting_request');
        } catch (RouteNotFoundException) {
            return null;
        }
    }
}

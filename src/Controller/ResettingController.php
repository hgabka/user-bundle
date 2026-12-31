<?php

namespace Hgabka\UserBundle\Controller;

use DateMalformedStringException;
use Hgabka\UserBundle\Form\NewPasswordType;
use Hgabka\UserBundle\Form\ResetRequestType;
use Hgabka\UserBundle\Reset\DeferredResetRequests;
use Hgabka\UserBundle\Reset\PasswordResetter;
use Hgabka\UserBundle\Security\PasswordManager;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Exception\LogicException;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

class ResettingController extends AbstractController
{
    public function __construct(
        private readonly PasswordResetter $resetter,
        private readonly DeferredResetRequests $requests,
        private readonly PasswordManager $passwordManager,
        private readonly RateLimiterFactory $limiter,
        private readonly TranslatorInterface $translator,
        private readonly bool $enabled,
        private readonly string $loginRoute,
    ) {
    }

    /**
     * @throws LogicException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     */
    public function request(Request $request): Response
    {
        $this->checkEnabled();

        $form = $this->createForm(ResetRequestType::class);
        $form->handleRequest($request);
        $sent = $form->isSubmitted() && $form->isValid();

        // the answer is the same whether the account exists or the visitor asks too often
        if ($sent && $this->limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            $this->requests->add(trim((string) $form->get('identifier')->getData()), $request->getLocale());
        }

        return $this->page('@HgabkaUser/Security/resetting_request.html.twig', [
            'form' => $form,
            'sent' => $sent,
            'lifetime_minutes' => $this->resetter->getLifetimeMinutes(),
            'login_route' => $this->loginRoute,
        ]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws \LogicException
     * @throws LogicException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws DateMalformedStringException
     * @throws NotFoundHttpException
     * @throws \RuntimeException
     */
    public function reset(Request $request, string $token): Response
    {
        $this->checkEnabled();

        $user = $this->resetter->findUser($token);
        if (null === $user) {
            return $this->page('@HgabkaUser/Security/reset.html.twig', ['form' => null, 'login_route' => $this->loginRoute]);
        }

        $form = $this->createForm(NewPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plain = (string) $form->get('plain')->getData();
            $errors = $this->passwordManager->validate($user, $plain);

            if ([] === $errors) {
                $this->passwordManager->change($user, $plain);
                $this->addFlash('success', $this->translator->trans('hg_user.password.changed'));

                return $this->redirectToRoute($this->loginRoute);
            }

            foreach ($errors as $error) {
                $form->get('plain')->get('first')->addError(new FormError($this->translator->trans($error, $this->passwordManager->getPolicy()->getTranslationParameters())));
            }
        }

        return $this->page('@HgabkaUser/Security/reset.html.twig', ['form' => $form, 'login_route' => $this->loginRoute, 'policy' => $this->passwordManager->getPolicy()], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    /**
     * @throws NotFoundHttpException
     */
    private function checkEnabled(): void
    {
        if (!$this->enabled || !$this->resetter->isSupported()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws InvalidArgumentException
     */
    private function page(string $template, array $parameters, int $status = Response::HTTP_OK): Response
    {
        $response = $this->render($template, $parameters, new Response(status: $status));
        // the token is in the address: keep it out of caches and referrers
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}

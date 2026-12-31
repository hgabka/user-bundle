<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Form\CurrentPasswordType;
use Hgabka\UserBundle\Form\TwoFactorEnableType;
use Hgabka\UserBundle\TwoFactor\TwoFactorArea;
use Hgabka\UserBundle\TwoFactor\TwoFactorAreas;
use Hgabka\UserBundle\TwoFactor\TwoFactorManager;
use Hgabka\UserBundle\TwoFactor\TwoFactorUserInterface;
use InvalidArgumentException;
use LogicException;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Exception\UnexpectedValueException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page of one's own second factor: set it up, new backup codes, remove it. The same for the admin and the
 * frontend, the route says which one ("_hg_area").
 */
class TwoFactorController extends AbstractController
{
    private const string SECRET_KEY = 'hg_user.two_factor.secret.';

    private const string CODES_KEY = 'hg_user.two_factor.codes.';

    public function __construct(
        private readonly TwoFactorManager $manager,
        private readonly TwoFactorAreas $areas,
        private readonly Security $security,
        private readonly FormFactoryInterface $forms,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws RandomException
     * @throws InvalidArgumentException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws SessionNotFoundException
     * @throws SuspiciousOperationException
     * @throws InvalidOptionsException
     * @throws LogicException
     */
    private function setUp(Request $request, TwoFactorArea $area, TwoFactorUserInterface $user): Response
    {
        $session = $request->getSession();
        $pending = $session->get(self::SECRET_KEY . $area->firewall);
        // the same secret until it is confirmed: a reload must not spoil the code already scanned
        if (!is_array($pending) || $pending['user'] !== $user->getUserIdentifier()) {
            $pending = ['user' => $user->getUserIdentifier(), 'secret' => $this->manager->generateSecret()];
            $session->set(self::SECRET_KEY . $area->firewall, $pending);
        }

        // the forced setup comes right after the login; from the menu it may be hours later, on an unattended screen
        $askPassword = !$area->required;
        $form = $this->forms->create(TwoFactorEnableType::class, null, ['ask_password' => $askPassword]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && (!$askPassword || $this->checkPassword($form, $user))) {
            if ($this->manager->isValidCode($pending['secret'], (string) $form->get('code')->getData())) {
                $session->remove(self::SECRET_KEY . $area->firewall);
                $session->set(self::CODES_KEY . $area->firewall, $this->manager->enable($user, $pending['secret']));

                return $this->redirectToRoute($area->setupRoute);
            }
            $form->get('code')->addError(new FormError($this->translator->trans('hg_user.two_factor.wrong_code')));
        }

        return $this->page($area, $form->isSubmitted(), [
            'enabled' => false,
            'form' => $form->createView(),
            'secret' => trim(chunk_split($pending['secret'], 4, ' ')),
            'qr_code' => $this->manager->getQrCode($user, $pending['secret'], null === $area->issuer || '' === $area->issuer ? $request->getHost() : $area->issuer),
        ]);
    }

    /**
     * @throws RandomException
     * @throws LogicException
     * @throws UnexpectedValueException
     * @throws NotFoundHttpException
     * @throws AccessDeniedException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     */
    public function manage(Request $request): Response
    {
        $area = $this->areas->get($request->attributes->getString('_hg_area'));
        if (null === $area || !$area->enabled || $this->security->getFirewallConfig($request)?->getName() !== $area->firewall) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof TwoFactorUserInterface) {
            throw $this->createNotFoundException();
        }

        return $user->isTwoFactorEnabled() ? $this->manageEnabled($request, $area, $user) : $this->setUp($request, $area, $user);
    }

    /**
     * @throws RandomException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws SessionNotFoundException
     * @throws InvalidOptionsException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     */
    private function manageEnabled(Request $request, TwoFactorArea $area, TwoFactorUserInterface $user): Response
    {
        $codesForm = $this->forms->createNamed('backup_codes', CurrentPasswordType::class);
        $disableForm = $this->forms->createNamed('disable_two_factor', CurrentPasswordType::class);
        $codesForm->handleRequest($request);
        $disableForm->handleRequest($request);

        if ($codesForm->isSubmitted() && $codesForm->isValid() && $this->checkPassword($codesForm, $user)) {
            $request->getSession()->set(self::CODES_KEY . $area->firewall, $this->manager->regenerateBackupCodes($user));

            return $this->redirectToRoute($area->setupRoute);
        }

        if ($disableForm->isSubmitted() && $disableForm->isValid() && $this->checkPassword($disableForm, $user)) {
            $this->manager->disable($user);
            $this->addFlash($this->flashType($area), $this->translator->trans('hg_user.two_factor.disabled'));

            return $this->redirectToRoute($area->setupRoute);
        }

        return $this->page($area, $codesForm->isSubmitted() || $disableForm->isSubmitted(), [
            'enabled' => true,
            // shown once
            'codes' => $request->getSession()->remove(self::CODES_KEY . $area->firewall),
            'remaining' => count($user->getBackupCodeHashes()),
            'codes_form' => $codesForm->createView(),
            'disable_form' => $disableForm->createView(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     */
    private function checkPassword(FormInterface $form, TwoFactorUserInterface $user): bool
    {
        if ($this->passwordHasher->isPasswordValid($user, (string) $form->get('current')->getData())) {
            return true;
        }
        $form->get('current')->addError(new FormError($this->translator->trans('hg_user.password.wrong_current')));

        return false;
    }

    private function flashType(TwoFactorArea $area): string
    {
        return TwoFactorArea::ADMIN === $area->name ? 'sonata_flash_success' : 'success';
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    private function page(TwoFactorArea $area, bool $failed, array $parameters): Response
    {
        $user = $this->getUser();
        // the forced setup has no way around it: a page without the menu of the admin
        $alone = $area->required && $user instanceof TwoFactorUserInterface && !$user->isTwoFactorEnabled();
        $template = match (true) {
            TwoFactorArea::ADMIN !== $area->name => '@HgabkaUser/Frontend/two_factor.html.twig',
            $alone => '@HgabkaUser/Security/two_factor_required.html.twig',
            default => '@HgabkaUser/Admin/two_factor.html.twig',
        };

        $response = new Response(status: $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        // secrets and backup codes are on the page
        $response->headers->addCacheControlDirective('no-store');

        return $this->render($template, $parameters + [
            'required' => $area->required,
            'firewall' => $area->firewall,
            'home_url' => null === $area->homeRoute ? '/' : $this->generateUrl($area->homeRoute),
        ], $response);
    }
}

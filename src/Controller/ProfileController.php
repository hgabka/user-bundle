<?php

namespace Hgabka\UserBundle\Controller;

use Hgabka\UserBundle\Entity\AbstractUser;
use Hgabka\UserBundle\Form\NewPasswordType;
use Hgabka\UserBundle\Form\ProfileType;
use Hgabka\UserBundle\Model\UserManagerInterface;
use Hgabka\UserBundle\Security\PasswordManager;
use InvalidArgumentException;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Exception\OutOfBoundsException;
use Symfony\Component\Form\Exception\RuntimeException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One's own account inside the admin: the data and the password, in two forms.
 */
class ProfileController extends AbstractController
{
    use ChangesPasswordTrait;

    public function __construct(
        private readonly PasswordManager $passwordManager,
        private readonly UserManagerInterface $userManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Symfony\Component\Form\Exception\LogicException
     * @throws AccessDeniedException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws \RuntimeException
     */
    public function edit(Request $request): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        $withName = method_exists($user, 'getName') && method_exists($user, 'setName');
        // not the entity itself: a refused form must leave the logged in user as it was
        $data = ['email' => $user->getEmail()] + ($withName ? ['name' => $user->getName()] : []);
        $profile = $this->createForm(ProfileType::class, $data, ['with_name' => $withName]);
        $password = $this->createForm(NewPasswordType::class, null, ['current_password' => true]);
        $profile->handleRequest($request);
        $password->handleRequest($request);

        if ($profile->isSubmitted() && $profile->isValid() && $this->saveProfile($profile, $user, $withName)) {
            return $this->done('hg_user.profile.saved');
        }
        if ($password->isSubmitted() && $password->isValid() && $this->changeOwnPassword($password, $user, $this->passwordManager, $this->translator)) {
            return $this->done('hg_user.password.changed');
        }

        $failed = $profile->isSubmitted() || $password->isSubmitted();

        return $this->render('@HgabkaUser/Admin/profile.html.twig', [
            'user' => $user,
            'profile_form' => $profile,
            'password_form' => $password,
            'policy' => $this->passwordManager->getPolicy(),
        ], new Response(status: $failed ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @throws InvalidArgumentException
     * @throws OutOfBoundsException
     * @throws RuntimeException
     * @throws \RuntimeException
     */
    private function saveProfile(FormInterface $form, AbstractUser $user, bool $withName): bool
    {
        $email = (string) $form->get('email')->getData();

        if ($email !== $user->getEmail()) {
            if (!$this->passwordManager->isCurrentPassword($user, (string) $form->get('current')->getData())) {
                $form->get('current')->addError(new FormError($this->translator->trans('hg_user.password.wrong_current')));

                return false;
            }
            $other = $this->userManager->findUserBy(['email' => $email]);
            if ($other instanceof AbstractUser && $other->getId() !== $user->getId()) {
                $form->get('email')->addError(new FormError($this->translator->trans('hg_user.admin.error.email_taken')));

                return false;
            }
            $user->setEmail($email);
        }

        if ($withName && method_exists($user, 'setName')) {
            $user->setName($form->get('name')->getData());
        }
        $this->userManager->updateUser($user);

        return true;
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    private function done(string $message): Response
    {
        // translated here: the flash messages of Sonata are looked up in its own domain
        $this->addFlash('sonata_flash_success', $this->translator->trans($message));

        return $this->redirectToRoute('hg_user_profile');
    }
}
